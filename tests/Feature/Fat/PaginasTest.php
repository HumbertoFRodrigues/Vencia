<?php

namespace Tests\Feature\Fat;

use App\Enums\Papel;
use App\Livewire\Admin\ContaDetalhe;
use App\Livewire\Admin\Visao;
use App\Livewire\Fat\Artigos;
use App\Livewire\Fat\Clientes;
use App\Livewire\Fat\Configuracoes;
use App\Livewire\Fat\Editor;
use App\Livewire\Fat\ReciboNovo;
use App\Models\Conta;
use App\Models\FatArtigo;
use App\Models\FatCliente;
use App\Models\FatDocumento;
use App\Models\FatLiquidacao;
use App\Models\User;
use App\Services\FatDocumentos;
use App\Support\ContaActual;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use Tests\TestCase;

/** The invoicing pages: who gets in, and the main journeys through the screens. */
class PaginasTest extends TestCase
{
    use RefreshDatabase;

    private User $dono;

    protected function setUp(): void
    {
        parent::setUp();
        $this->dono = User::factory()->create();
        $this->actingAs($this->dono);
    }

    private function tornarFaturacao(): void
    {
        $this->conta->forceFill(['tipo' => Conta::TIPO_FATURACAO])->save();
        ContaActual::definir($this->conta->fresh());
    }

    public function test_a_subscriptions_conta_keeps_its_pages_and_has_no_invoicing(): void
    {
        $this->get('/painel')->assertOk()->assertSee('Dashboard')->assertDontSee('Pro formas');
        $this->get('/clientes')->assertOk();

        foreach (['/faturacao', '/faturacao/faturas', '/faturacao/faturas/nova', '/faturacao/clientes', '/faturacao/configuracoes'] as $url) {
            $this->get($url)->assertNotFound();
        }
    }

    public function test_an_invoicing_conta_lands_on_its_own_area_with_its_own_menu(): void
    {
        $this->tornarFaturacao();

        $this->get('/painel')->assertRedirect(route('fat.painel'));
        $this->get('/clientes')->assertRedirect(route('fat.painel'));
        $this->get('/vencimentos')->assertRedirect(route('fat.painel'));

        $this->get('/faturacao')->assertOk()->assertSee('Nova fatura')->assertSee('Pro formas')->assertSee('Por receber')->assertDontSee('Vencimentos');

        foreach (['/faturacao/faturas', '/faturacao/proformas', '/faturacao/recibos', '/faturacao/recibos/novo', '/faturacao/faturas/nova', '/faturacao/proformas/nova',
            '/faturacao/clientes', '/faturacao/servicos', '/faturacao/em-aberto', '/faturacao/configuracoes', '/conta/perfil', '/pessoal'] as $url) {
            $this->get($url)->assertOk();
        }
    }

    public function test_the_journey_from_client_and_catalogue_to_an_issued_invoice_and_its_receipt(): void
    {
        $this->tornarFaturacao();

        Livewire::test(Clientes::class)->call('novo')
            ->set('nome', 'Navegação Zambeze')->set('nuit', '400000037')->set('morada', "Av. 25 de Setembro 100\nMaputo")
            ->call('guardar')->assertHasNoErrors();
        Livewire::test(Artigos::class)->call('novo')
            ->set('codigo', 'ENS-001')->set('descricao', 'Ensacamento de Garrafas')->set('preco', '1,50')->set('taxaIva', '16')
            ->call('guardar')->assertHasNoErrors();

        $cliente = FatCliente::query()->sole();
        $artigo = FatArtigo::query()->sole();
        $this->assertSame('1.50', $artigo->preco);

        Livewire::test(Editor::class, ['tipo' => FatDocumento::FATURA])
            ->set('clienteId', (string) $cliente->id)
            ->set('moeda', 'USD')->set('cambio', '64,1999')
            ->set('artigoEscolhido', (string) $artigo->id)
            ->assertSet('linhas.0.descricao', 'Ensacamento de Garrafas')
            ->set('linhas.0.quantidade', '3.000')
            ->call('emitir')->assertHasNoErrors()->assertRedirect();

        $fatura = FatDocumento::query()->where('tipo', FatDocumento::FATURA)->sole();
        $this->assertTrue($fatura->emitido());
        $this->assertSame([1, '5220.00', '335123.48'], [$fatura->numero, $fatura->total, $fatura->total_mzn]); // 3,000 x 1.50 USD + 16% at 64.1999, checked against a real pro forma
        $this->assertSame($this->dono->id, $fatura->user_id);

        // The issued invoice opens read-only and its PDF downloads.
        $this->get(route('fat.documentos.ver', $fatura))->assertOk()->assertSee('FA 1/'.$fatura->serie)->assertSee('PDF original')->assertDontSee('Guardar rascunho');
        $this->get(route('fat.documentos.pdf', $fatura))->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->get(route('fat.clientes.extrato', $cliente))->assertOk()->assertHeader('Content-Type', 'application/pdf');

        // Half now, in the invoice's own currency.
        Livewire::test(ReciboNovo::class)
            ->set('clienteId', (string) $cliente->id)->set('moeda', 'USD')->set('cambio', '64,1999')
            ->set('valores.'.$fatura->id, '2.220,00')
            ->call('emitir')->assertHasNoErrors()->assertRedirect();

        $this->assertSame(3000.0, $fatura->fresh()->emAberto());
        $this->assertSame('3000.00', FatLiquidacao::query()->sole()->aberto_depois, 'the receipt keeps what was left at that moment');
        $this->assertSame('parcial', $fatura->fresh()->situacao());
    }

    public function test_the_editor_explains_what_is_missing_instead_of_issuing(): void
    {
        $this->tornarFaturacao();

        Livewire::test(Editor::class, ['tipo' => FatDocumento::FATURA])
            ->call('emitir')->assertHasErrors(['clienteId', 'linhas.0.descricao']);

        $cliente = FatCliente::create(['nome' => 'Cliente']);
        Livewire::test(Editor::class, ['tipo' => FatDocumento::FATURA])
            ->set('clienteId', (string) $cliente->id)->set('moeda', 'USD')->set('cambio', '')
            ->set('linhas.0.descricao', 'Serviço')->set('linhas.0.preco', '100')
            ->call('emitir')->assertHasErrors(['cambio']);

        $this->assertSame(0, FatDocumento::query()->whereNotNull('numero')->count());
    }

    public function test_a_draft_is_saved_edited_and_deleted_but_an_issued_one_is_not(): void
    {
        $this->tornarFaturacao();
        $cliente = FatCliente::create(['nome' => 'Cliente']);

        Livewire::test(Editor::class, ['tipo' => FatDocumento::PROFORMA])
            ->set('clienteId', (string) $cliente->id)
            ->set('linhas.0.descricao', 'Inspecção')->set('linhas.0.preco', '1000')
            ->call('guardar')->assertHasNoErrors();

        $rascunho = FatDocumento::query()->sole();
        $this->assertTrue($rascunho->rascunho());
        $this->assertNull($rascunho->numero);
        $this->assertSame(FatDocumento::PROFORMA, $rascunho->tipo);

        Livewire::test(Editor::class, ['documento' => $rascunho])
            ->set('linhas.0.preco', '2000')->call('guardar')->assertHasNoErrors();
        $this->assertSame('2320.00', $rascunho->fresh()->total);

        Livewire::test(Editor::class, ['documento' => $rascunho])->call('emitir')->assertRedirect();
        Livewire::test(Editor::class, ['documento' => $rascunho->fresh()])->call('guardar')->assertForbidden();
        Livewire::test(Editor::class, ['documento' => $rascunho->fresh()])->call('apagarRascunho')->assertForbidden();

        // A pro forma becomes an invoice draft; cancelling asks for a reason.
        Livewire::test(Editor::class, ['documento' => $rascunho->fresh()])->call('copiar', true)->assertRedirect();
        $this->assertSame(1, FatDocumento::query()->where(['tipo' => FatDocumento::FATURA, 'estado' => FatDocumento::RASCUNHO, 'origem_id' => $rascunho->id])->count());

        Livewire::test(Editor::class, ['documento' => $rascunho->fresh()])
            ->set('motivoAnulacao', '')->call('anular')->assertHasErrors(['motivoAnulacao'])
            ->set('motivoAnulacao', 'Cliente desistiu do serviço')->call('anular')->assertHasNoErrors();
        $this->assertTrue($rascunho->fresh()->anulado());
    }

    public function test_only_owner_and_manager_cancel_documents_or_open_the_settings(): void
    {
        $this->tornarFaturacao();
        $cliente = FatCliente::create(['nome' => 'Cliente']);
        $doc = app(FatDocumentos::class)->emitir(app(FatDocumentos::class)->guardarRascunho(null, [
            'tipo' => FatDocumento::FATURA, 'fat_cliente_id' => $cliente->id, 'data' => Carbon::today()->toDateString(), 'moeda' => 'MZN',
        ], [['descricao' => 'Serviço', 'quantidade' => 1, 'preco' => 100, 'taxa_iva' => 16]]));

        $this->actingAs(User::factory()->papel(Papel::Registos)->create());

        $this->get('/faturacao/faturas')->assertOk();
        $this->get('/faturacao/configuracoes')->assertForbidden();
        Livewire::test(Editor::class, ['documento' => $doc])->set('motivoAnulacao', 'Quero anular isto')->call('anular')->assertForbidden();
        $this->assertTrue($doc->fresh()->emitido());
    }

    public function test_another_contas_document_and_pdf_are_not_found(): void
    {
        $this->tornarFaturacao();
        $outra = $this->outraConta();
        $outra->forceFill(['tipo' => Conta::TIPO_FATURACAO])->save();

        $alheio = ContaActual::usar($outra, function () {
            $cliente = FatCliente::create(['nome' => 'Cliente da outra conta']);

            return app(FatDocumentos::class)->emitir(app(FatDocumentos::class)->guardarRascunho(null, [
                'tipo' => FatDocumento::FATURA, 'fat_cliente_id' => $cliente->id, 'data' => Carbon::today()->toDateString(), 'moeda' => 'MZN',
            ], [['descricao' => 'Segredo', 'quantidade' => 1, 'preco' => 100, 'taxa_iva' => 16]]));
        });

        $this->get('/faturacao/documentos/'.$alheio->id)->assertNotFound();
        $this->get('/faturacao/documentos/'.$alheio->id.'/pdf')->assertNotFound();
        $this->get('/faturacao/clientes/'.$alheio->fat_cliente_id.'/extrato')->assertNotFound();
        $this->get('/faturacao/faturas')->assertOk()->assertDontSee('Cliente da outra conta');

        // Neither can its client be put on one of our documents.
        Livewire::test(Editor::class, ['tipo' => FatDocumento::FATURA])
            ->set('clienteId', (string) $alheio->fat_cliente_id)
            ->set('linhas.0.descricao', 'X')->set('linhas.0.preco', '1')
            ->call('guardar')->assertHasErrors(['clienteId']);
    }

    public function test_settings_feed_new_documents_and_continue_the_numbering(): void
    {
        $this->tornarFaturacao();

        Livewire::test(Configuracoes::class)
            ->set('nome', 'Inspecções Exemplo Lda')->set('nuit', '400000029')->set('morada', "Rua X\nBeira")
            ->call('guardarEmpresa')->assertHasNoErrors()
            ->set('idioma', 'en')->set('moeda', 'USD')->set('cambio', '64,20')->set('taxaIva', '16')->set('banco', 'BANCO 000')
            ->call('guardarDocumentos')->assertHasNoErrors()
            ->set('proximos.FA', '37')->call('guardarNumero', 'FA')->assertHasNoErrors()
            ->set('proximos.PF', 'abc')->call('guardarNumero', 'PF')->assertHasErrors(['proximos.PF']);

        $config = FatDocumentos::config();
        $this->assertSame(['en', 'USD', '64.20', '400000029'], [$config['idioma'], $config['moeda'], $config['cambio'], $config['nuit']]);
        $this->assertSame(37, FatDocumentos::proximoNumero(FatDocumento::FATURA));

        // A new invoice starts in dollars at the usual rate.
        Livewire::test(Editor::class, ['tipo' => FatDocumento::FATURA])->assertSet('moeda', 'USD')->assertSet('cambio', '64.20');
    }

    public function test_the_super_admin_sets_the_type_and_sees_the_database_is_up_to_date(): void
    {
        $this->actingAs(User::factory()->create(['super_admin' => true]));

        Livewire::test(ContaDetalhe::class, ['conta' => $this->conta])
            ->assertSet('tipo', Conta::TIPO_ASSINATURAS)
            ->set('tipo', Conta::TIPO_FATURACAO)->call('guardarTipo')->assertHasNoErrors()
            ->set('tipo', 'inventado')->call('guardarTipo')->assertHasErrors(['tipo']);

        $this->assertTrue($this->conta->fresh()->faturacao());

        Livewire::test(Visao::class)->assertSee('Base de dados')->assertSee('Actualizada.')
            ->call('actualizarBaseDeDados')->assertDispatched('toast', fn ($n, $p) => $p['title'] === 'A base de dados já está actualizada');
    }
}
