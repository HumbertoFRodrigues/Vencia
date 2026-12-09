<?php

namespace Tests\Feature\Fat;

use App\Livewire\Fat\Conciliacao;
use App\Livewire\Fat\Documentos;
use App\Livewire\Fat\Editor;
use App\Livewire\Fat\Painel;
use App\Livewire\Fat\ReciboNovo;
use App\Mail\FatDocumentoMail;
use App\Models\Configuracao;
use App\Models\Conta;
use App\Models\FatCliente;
use App\Models\FatDocumento;
use App\Models\User;
use App\Services\FatDocumentos;
use App\Support\ContaActual;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

/** Bank slips (borderô) on receipts, paid-against-unpaid, the on-screen preview and emailing a document. */
class ConciliacaoEEnvioTest extends TestCase
{
    use RefreshDatabase;

    private FatCliente $cliente;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->conta->forceFill(['tipo' => Conta::TIPO_FATURACAO])->save();
        ContaActual::definir($this->conta->fresh());
        $this->actingAs(User::factory()->create());
        $this->cliente = FatCliente::create(['nome' => 'Transportes Rovuma Lda', 'nuit' => '400000011']);
    }

    private function fatura(float $preco = 100, ?string $data = null, ?FatCliente $cliente = null): FatDocumento
    {
        $fat = app(FatDocumentos::class);

        return $fat->emitir($fat->guardarRascunho(null, [
            'tipo' => FatDocumento::FATURA, 'fat_cliente_id' => ($cliente ?? $this->cliente)->id,
            'data' => $data ?? Carbon::today()->toDateString(), 'moeda' => 'MZN',
        ], [['descricao' => 'Inspecção', 'quantidade' => 1, 'preco' => $preco, 'taxa_iva' => 16]]));
    }

    public function test_the_bank_slip_is_kept_with_the_receipt_and_served_only_to_its_conta(): void
    {
        $fatura = $this->fatura();

        Livewire::test(ReciboNovo::class)
            ->set('clienteId', (string) $this->cliente->id)
            ->set('valores.'.$fatura->id, '116')
            ->set('comprovativo', UploadedFile::fake()->create('talao-bci.pdf', 120, 'application/pdf'))
            ->call('emitir')->assertHasNoErrors()->assertRedirect();

        $recibo = FatDocumento::query()->where('tipo', FatDocumento::RECIBO)->sole();
        $this->assertTrue($recibo->temComprovativo());
        $this->assertSame('talao-bci.pdf', $recibo->comprovativo_nome);
        Storage::disk('local')->assertExists($recibo->comprovativo_path);
        $this->assertStringStartsWith('fat/'.$this->conta->id.'/comprovativos/', $recibo->comprovativo_path);

        $this->get(route('fat.documentos.bordero', $recibo))->assertOk();
        $this->get(route('fat.documentos.bordero', $fatura))->assertNotFound();

        // Another invoicing conta cannot reach it.
        $outra = $this->outraConta();
        $outra->forceFill(['tipo' => Conta::TIPO_FATURACAO])->save();
        $estranho = User::factory()->create();
        $estranho->contas()->sync([$outra->id => ['papel' => 'dono']]);
        $estranho->forceFill(['conta_actual_id' => $outra->id])->save();
        ContaActual::definir(null);
        $this->actingAs($estranho->fresh())->get(route('fat.documentos.bordero', $recibo))->assertNotFound();
    }

    public function test_a_slip_can_be_added_or_replaced_later_and_rejects_other_files(): void
    {
        $fatura = $this->fatura();
        $recibo = app(FatDocumentos::class)->emitirRecibo($this->cliente, ['data' => Carbon::today()->toDateString(), 'moeda' => 'MZN'], [$fatura->id => 50]);

        Livewire::test(Documentos::class, ['tipo' => FatDocumento::RECIBO])->call('setTab', 'sem_bordero')->assertSee('RC 1/')->assertSee('Sem borderô');

        Livewire::test(Editor::class, ['documento' => $recibo])
            ->set('novoComprovativo', UploadedFile::fake()->create('virus.exe', 10, 'application/x-msdownload'))
            ->assertHasErrors(['novoComprovativo']);
        $this->assertFalse($recibo->fresh()->temComprovativo());

        Livewire::test(Editor::class, ['documento' => $recibo])
            ->set('novoComprovativo', UploadedFile::fake()->image('talao.jpg'))->assertHasNoErrors();
        $primeiro = $recibo->fresh()->comprovativo_path;
        Storage::disk('local')->assertExists($primeiro);

        Livewire::test(Editor::class, ['documento' => $recibo->fresh()])
            ->set('novoComprovativo', UploadedFile::fake()->image('talao-certo.png'))->assertHasNoErrors();
        Storage::disk('local')->assertMissing($primeiro);
        $this->assertSame('talao-certo.png', $recibo->fresh()->comprovativo_nome);

        Livewire::test(Documentos::class, ['tipo' => FatDocumento::RECIBO])->call('setTab', 'sem_bordero')->assertDontSee('RC 1/');

        Livewire::test(Editor::class, ['documento' => $recibo->fresh()])->call('removerComprovativo');
        $this->assertFalse($recibo->fresh()->temComprovativo());
    }

    public function test_reconciliation_sorts_paid_partial_and_open_and_totals_them(): void
    {
        $paga = $this->fatura(100);        // 116
        $parcial = $this->fatura(200);     // 232
        $aberta = $this->fatura(300);      // 348
        $outro = FatCliente::create(['nome' => 'Navegação Zambeze']);
        $deOutro = $this->fatura(1000, null, $outro); // 1160
        $fat = app(FatDocumentos::class);
        $hoje = Carbon::today()->toDateString();
        $fat->emitirRecibo($this->cliente, ['data' => $hoje, 'moeda' => 'MZN'], [$paga->id => 116, $parcial->id => 100]);

        $pagina = Livewire::test(Conciliacao::class)
            ->assertViewHas('faturado', 1856.0)
            ->assertViewHas('recebido', 216.0)
            ->assertViewHas('emFalta', 1640.0)
            ->assertViewHas('contagens', ['todas' => 4, 'abertas' => 3, 'parciais' => 1, 'vencidas' => 0, 'pagas' => 1])
            ->assertViewHas('semBordero', 1);

        $pagina->call('setTab', 'pagas')->assertSee('FA '.$paga->numero.'/')->assertDontSee('FA '.$aberta->numero.'/');
        $pagina->call('setTab', 'parciais')->assertSee('FA '.$parcial->numero.'/')->assertDontSee('FA '.$paga->numero.'/');
        $pagina->call('setTab', 'todas')->set('cliente', (string) $outro->id)
            ->assertViewHas('faturado', 1160.0)->assertSee('FA '.$deOutro->numero.'/')->assertDontSee('FA '.$paga->numero.'/');

        // A cancelled receipt gives the debt back and stops counting.
        $fat->anular(FatDocumento::query()->where('tipo', FatDocumento::RECIBO)->sole(), 'Transferência devolvida');
        Livewire::test(Conciliacao::class)->assertViewHas('recebido', 0.0)->assertViewHas('emFalta', 1856.0);

        $this->get('/faturacao/conciliacao')->assertOk()->assertSee('Conciliação');
        $csv = Livewire::test(Conciliacao::class)->call('exportar');
        $csv->assertFileDownloaded();
    }

    public function test_other_years_and_months_are_left_out_of_the_period(): void
    {
        Carbon::setTestNow('2026-03-10');
        $this->fatura(100, '2026-01-15');
        $this->fatura(100, '2026-03-05');
        Carbon::setTestNow();

        Livewire::test(Conciliacao::class)->set('ano', '2026')->set('mes', '3')->assertViewHas('contagens', fn ($c) => $c['todas'] === 1)
            ->set('mes', '')->assertViewHas('contagens', fn ($c) => $c['todas'] === 2)
            ->set('ano', '2025')->assertViewHas('contagens', fn ($c) => $c['todas'] === 0);
    }

    public function test_the_preview_shows_a_draft_before_it_has_a_number(): void
    {
        Livewire::test(Editor::class, ['tipo' => FatDocumento::FATURA])
            ->set('clienteId', (string) $this->cliente->id)
            ->set('linhas.0.descricao', 'Inspecção de carga')->set('linhas.0.preco', '500')
            ->call('preVisualizar')->assertHasNoErrors()->assertSet('dialogoPrevia', true);

        $rascunho = FatDocumento::query()->sole();
        $this->assertTrue($rascunho->rascunho());

        $this->get(route('fat.documentos.previa', $rascunho))->assertOk()
            ->assertSee('Inspecção de carga')->assertSee('Transportes Rovuma Lda')->assertSee('RASCUNHO')->assertSee('580,00');

        // Nothing to preview while the form is incomplete.
        Livewire::test(Editor::class, ['tipo' => FatDocumento::FATURA])->call('preVisualizar')->assertHasErrors(['clienteId'])->assertSet('dialogoPrevia', false);
    }

    public function test_an_issued_document_is_emailed_to_the_client_with_its_pdf(): void
    {
        Mail::fake();
        config(['mail.default' => 'array']);
        Configuracao::query()->updateOrCreate(['chave' => 'empresa'], ['valor' => ['nome' => 'Inspecções Exemplo Lda', 'email' => 'geral@exemplo.co.mz']]);
        $fatura = $this->fatura();

        Livewire::test(Editor::class, ['documento' => $fatura])
            ->call('abrirEmail')
            ->assertSet('emailAssunto', 'Fatura N.º 1/'.$fatura->serie.' — Inspecções Exemplo Lda')
            ->set('emailPara', 'nao-e-email')->call('enviarEmail')->assertHasErrors(['emailPara'])
            ->set('emailPara', 'financeiro@rovuma.co.mz')->call('enviarEmail')->assertHasNoErrors()
            ->assertDispatched('toast', fn ($n, $p) => $p['title'] === 'Email enviado');

        Mail::assertSent(FatDocumentoMail::class, fn (FatDocumentoMail $m) => $m->hasTo('financeiro@rovuma.co.mz')
            && $m->hasSubject('Fatura N.º 1/'.$fatura->serie.' — Inspecções Exemplo Lda')
            && count($m->attachments()) === 1);

        $this->assertSame('financeiro@rovuma.co.mz', $fatura->fresh()->enviado_para);
        $this->assertNotNull($fatura->fresh()->enviado_em);
        $this->assertSame('financeiro@rovuma.co.mz', $this->cliente->fresh()->email, 'kept on the client for next time');
    }

    public function test_a_draft_cannot_be_emailed(): void
    {
        Mail::fake();
        $rascunho = app(FatDocumentos::class)->guardarRascunho(null, [
            'tipo' => FatDocumento::FATURA, 'fat_cliente_id' => $this->cliente->id, 'data' => Carbon::today()->toDateString(), 'moeda' => 'MZN',
        ], [['descricao' => 'X', 'quantidade' => 1, 'preco' => 1, 'taxa_iva' => 16]]);

        Livewire::test(Editor::class, ['documento' => $rascunho])->call('abrirEmail')->assertForbidden();
        Mail::assertNothingSent();
    }

    public function test_issuing_for_a_client_with_an_email_opens_the_send_dialog_once(): void
    {
        $this->cliente->update(['email' => 'financeiro@rovuma.co.mz']);

        Livewire::test(Editor::class, ['tipo' => FatDocumento::FATURA])
            ->set('clienteId', (string) $this->cliente->id)
            ->set('linhas.0.descricao', 'Inspecção')->set('linhas.0.preco', '100')
            ->call('emitir')->assertHasNoErrors()->assertRedirect();

        $fatura = FatDocumento::query()->sole();

        Livewire::test(Editor::class, ['documento' => $fatura])
            ->assertSet('dialogoEmail', true)->assertSet('emailPara', 'financeiro@rovuma.co.mz');
        Livewire::test(Editor::class, ['documento' => $fatura])->assertSet('dialogoEmail', false);
    }

    public function test_issuing_for_a_client_without_an_email_does_not_open_the_send_dialog(): void
    {
        Livewire::test(Editor::class, ['tipo' => FatDocumento::FATURA])
            ->set('clienteId', (string) $this->cliente->id)
            ->set('linhas.0.descricao', 'Inspecção')->set('linhas.0.preco', '100')
            ->call('emitir')->assertHasNoErrors()->assertRedirect();

        Livewire::test(Editor::class, ['documento' => FatDocumento::query()->sole()])->assertSet('dialogoEmail', false);
    }

    public function test_the_panel_charts_the_year_by_month_ageing_and_top_clients(): void
    {
        Carbon::setTestNow('2026-06-20');
        $outro = FatCliente::create(['nome' => 'Armazéns Zambeze Lda']);

        $paga = $this->fatura(1000, '2026-02-10');                 // 1 160,00
        $this->fatura(500, '2026-02-15', $outro);                  //   580,00
        $velha = $this->fatura(2000, '2026-03-01');                // 2 320,00, due long ago
        $velha->forceFill(['vencimento' => '2026-03-31'])->save();
        $this->fatura(100, '2025-11-05');                          // another year

        app(FatDocumentos::class)->emitirRecibo($this->cliente, ['data' => '2026-03-05', 'moeda' => 'MZN'], [$paga->id => 1160]);

        $painel = Livewire::test(Painel::class);
        $serie = $painel->viewData('serie');

        $this->assertSame([1740.0, 0.0], [$serie[1]['faturado'], $serie[1]['recebido']]);
        $this->assertSame([2320.0, 1160.0], [$serie[2]['faturado'], $serie[2]['recebido']]);
        $this->assertSame(4060.0, $painel->viewData('faturadoAno'));
        $this->assertTrue($serie[6]['futuro']);
        $this->assertFalse($serie[5]['futuro']);

        $this->assertSame(['Transportes Rovuma Lda', 3480.0], [$painel->viewData('topClientes')[0]['nome'], $painel->viewData('topClientes')[0]['valor']]);
        $this->assertSame(2320.0, $painel->viewData('antiguidade')['mais']['valor']);
        $this->assertSame(2, $painel->viewData('antiguidade')['prazo']['n']);

        $painel->assertSee('Faturado e recebido em 2026')->assertSee('Vencido há mais de 60 dias')
            ->call('mudarAno', -1)->assertSee('Faturado e recebido em 2025')->assertSet('ano', 2025)
            ->call('mudarAno', 1)->assertSet('ano', 0);

        Carbon::setTestNow();
    }

    public function test_every_listing_can_be_printed_and_downloaded_as_a_pdf(): void
    {
        $paga = $this->fatura(1000, Carbon::today()->toDateString());
        $aberta = $this->fatura(500, Carbon::today()->toDateString());
        app(FatDocumentos::class)->emitirRecibo($this->cliente, ['data' => Carbon::today()->toDateString(), 'moeda' => 'MZN'], [$paga->id => 1160]);

        foreach ([
            route('fat.conciliacao.pdf', ['ano' => Carbon::today()->year, 'tab' => 'pagas']),
            route('fat.conciliacao.pdf'),
            route('fat.em-aberto.pdf'),
            route('fat.clientes.extrato', $this->cliente),
            route('fat.documentos.pdf', $aberta),
        ] as $url) {
            $this->get($url)->assertOk()->assertHeader('Content-Type', 'application/pdf');
            $this->assertStringStartsWith('attachment;', $this->get($url.(str_contains($url, '?') ? '&' : '?').'descarregar=1')->assertOk()->headers->get('Content-Disposition'));
        }

        // The buttons are on every screen that lists or shows documents.
        foreach ([route('fat.painel'), route('fat.faturas'), route('fat.recibos'), route('fat.conciliacao'), route('fat.em-aberto'), route('fat.clientes'), route('fat.documentos.ver', $aberta)] as $pagina) {
            $this->get($pagina)->assertOk()->assertSee('venciaImprimir(', false)->assertSee('descarregar=1', false);
        }

        // Another conta gets nothing of this one.
        $outra = $this->outraConta();
        ContaActual::definir($outra);
        $outra->forceFill(['tipo' => Conta::TIPO_FATURACAO])->save();
        $this->assertSame(0, Conciliacao::faturasDe('', '', '')->count());
    }
}
