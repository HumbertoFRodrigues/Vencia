<?php

namespace Tests\Feature\Fat;

use App\Livewire\Admin\Visao;
use App\Livewire\Conta\Plano as PlanoPage;
use App\Livewire\Fat\Clientes;
use App\Livewire\Fat\Configuracoes;
use App\Livewire\Fat\Editor;
use App\Models\Configuracao;
use App\Models\Conta;
use App\Models\FatCliente;
use App\Models\FatDocumento;
use App\Models\Plano;
use App\Models\User;
use App\Services\CopiaSeguranca;
use App\Services\FatDocumentos;
use App\Services\FatPdf;
use App\Services\Limites;
use App\Support\ContaActual;
use App\Support\Dominio;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;
use RuntimeException;
use Tests\TestCase;

/** The invoicing plans and what each one opens: limits, email, the company's own email and its own domain. */
class PlanosDominioEEmailTest extends TestCase
{
    use RefreshDatabase;

    private User $dono;

    private FatCliente $cliente;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.url' => 'https://vencia.exemplo.test']);
        $this->conta->forceFill(['tipo' => Conta::TIPO_FATURACAO])->save();
        ContaActual::definir($this->conta->fresh());
        $this->dono = User::factory()->create();
        $this->actingAs($this->dono);
        $this->cliente = FatCliente::create(['nome' => 'Transportes Rovuma Lda', 'email' => 'financeiro@rovuma.co.mz']);
    }

    private function noPlano(string $slug): void
    {
        $this->conta->forceFill(['plano_id' => Plano::query()->where('slug', $slug)->value('id'), 'plano_ate' => null])->save();
        ContaActual::definir($this->conta->fresh());
    }

    private function fatura(string $tipo = FatDocumento::FATURA): FatDocumento
    {
        $fat = app(FatDocumentos::class);

        return $fat->emitir($fat->guardarRascunho(null, [
            'tipo' => $tipo, 'fat_cliente_id' => $this->cliente->id, 'data' => Carbon::today()->toDateString(), 'moeda' => 'MZN',
        ], [['descricao' => 'Inspecção', 'quantidade' => 1, 'preco' => 100, 'taxa_iva' => 16]]));
    }

    public function test_the_three_invoicing_plans_exist_with_their_prices_and_nothing_else_changed(): void
    {
        $planos = Plano::query()->where('tipo', Conta::TIPO_FATURACAO)->orderBy('ordem')->get()->keyBy('slug');

        $this->assertSame(['fat-gratis', 'fat-plus', 'fat-pro'], $planos->keys()->all());
        $this->assertSame(['750.00', '7500.00'], [$planos['fat-plus']->preco_mensal, $planos['fat-plus']->preco_anual]);
        $this->assertSame(['1500.00', '15000.00'], [$planos['fat-pro']->preco_mensal, $planos['fat-pro']->preco_anual]);
        $this->assertTrue($planos['fat-gratis']->gratuito());
        $this->assertSame(Conta::TIPO_ASSINATURAS, Plano::query()->where('slug', 'pro')->sole()->tipo, 'the existing plans stay as they were');
    }

    public function test_a_conta_still_on_a_general_plan_keeps_everything(): void
    {
        $this->fatura();

        $this->assertTrue($this->conta->planoEfectivo()->permite('fat_email'));
        $this->assertNull(app(Limites::class)->restante('fat_documentos'));
    }

    public function test_the_free_plan_stops_at_ten_documents_a_month_but_never_blocks_receipts(): void
    {
        $this->noPlano('fat-gratis');

        for ($i = 0; $i < 9; $i++) {
            $this->fatura();
        }
        $decima = $this->fatura(FatDocumento::PROFORMA);

        try {
            $this->fatura();
            $this->fail('the eleventh document should have been refused');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('Faturação Grátis inclui até 10', $e->getMessage());
        }

        // What is already issued can still be paid, and the count starts again next month.
        app(FatDocumentos::class)->emitirRecibo($this->cliente, ['data' => Carbon::today()->toDateString(), 'moeda' => 'MZN'], [FatDocumento::query()->where('tipo', FatDocumento::FATURA)->first()->id => 116]);
        $this->assertSame(10, $decima->numero + 9);

        Carbon::setTestNow(Carbon::today()->addMonthNoOverflow()->startOfMonth()->addDays(2));
        $this->assertSame(11, FatDocumento::query()->whereNotNull('numero')->count());
        $this->fatura();
        Carbon::setTestNow();
    }

    public function test_the_free_plan_stops_at_ten_clients_and_does_not_email(): void
    {
        $this->noPlano('fat-gratis');
        for ($i = 2; $i <= 10; $i++) {
            FatCliente::create(['nome' => 'Cliente '.$i]);
        }

        Livewire::test(Clientes::class)->call('novo')->set('nome', 'Mais um')->call('guardar')->assertHasErrors(['nome']);
        $this->assertSame(10, FatCliente::query()->count());

        $fatura = $this->fatura();
        Mail::fake();
        Livewire::test(Editor::class, ['documento' => $fatura])
            ->call('abrirEmail')->set('emailPara', 'financeiro@rovuma.co.mz')->call('enviarEmail')->assertHasErrors(['emailPara']);
        Mail::assertNothingSent();

        $this->noPlano('fat-plus');
        Livewire::test(Clientes::class)->call('novo')->set('nome', 'Mais um')->call('guardar')->assertHasNoErrors();
    }

    public function test_the_plan_page_of_an_invoicing_conta_offers_the_invoicing_plans(): void
    {
        $this->noPlano('fat-gratis');

        $this->get(route('conta.plano'))->assertOk()
            ->assertSee('Faturação Plus')->assertSee('Faturação Pro')->assertSee('poupas 1.500')
            ->assertSee('Emails enviados do email da tua empresa')->assertDontSee('Serviços activos');

        // A plan of the other kind cannot be asked for.
        Livewire::test(PlanoPage::class)->call('escolher', Plano::query()->where('slug', 'pro')->value('id'))->assertNotFound();
        $this->assertSame(0, $this->conta->faturas()->count());
    }

    public function test_issuing_downloads_the_pdf_once_and_the_document_can_be_printed(): void
    {
        Livewire::test(Editor::class, ['tipo' => FatDocumento::FATURA])
            ->set('clienteId', (string) $this->cliente->id)
            ->set('linhas.0.descricao', 'Inspecção')->set('linhas.0.preco', '100')
            ->call('emitir')->assertHasNoErrors()->assertRedirect();

        $fatura = FatDocumento::query()->sole();

        Livewire::test(Editor::class, ['documento' => $fatura])
            ->assertSet('descarregarAoAbrir', true)->assertSet('dialogoEmail', true)
            ->assertSeeHtml('descarregar=1')->assertSee('Imprimir');
        Livewire::test(Editor::class, ['documento' => $fatura])->assertSet('descarregarAoAbrir', false)->assertSee('Imprimir');

        $this->get(route('fat.documentos.pdf', [$fatura, 'descarregar' => 1]))->assertOk()
            ->assertHeader('Content-Type', 'application/pdf')
            ->assertHeader('Content-Disposition', 'attachment; filename="'.FatPdf::nomeFicheiro($fatura).'"');
    }

    public function test_the_company_sends_from_its_own_mailbox_only_on_the_plan_that_includes_it(): void
    {
        $this->noPlano('fat-plus');

        Livewire::test(Configuracoes::class)
            ->set('epModo', 'smtp')->set('epRemetente', 'faturas@rovuma.co.mz')->set('epServidor', 'mail.rovuma.co.mz')
            ->set('epUtilizador', 'faturas@rovuma.co.mz')->set('epPassword', 'segredo-123')
            ->call('guardarEmail')->assertHasErrors(['epModo']);
        $this->assertSame([], Configuracao::obter('email_proprio', []));

        $this->noPlano('fat-pro');

        Livewire::test(Configuracoes::class)
            ->set('epModo', 'smtp')->set('epRemetente', 'faturas@rovuma.co.mz')->set('epServidor', 'mail.rovuma.co.mz')
            ->set('epPorta', '465')->set('epSeguranca', 'SSL')->set('epUtilizador', 'faturas@rovuma.co.mz')
            ->call('guardarEmail')->assertHasErrors(['epPassword'])
            ->set('epPassword', 'segredo-123')->call('guardarEmail')->assertHasNoErrors()
            ->assertSet('epPassword', '')->assertDontSeeHtml('segredo-123');

        $guardado = Configuracao::obter('email_proprio');
        $this->assertNotSame('segredo-123', $guardado['password']);
        $this->assertSame('segredo-123', Crypt::decryptString($guardado['password']));

        Configuracao::aplicarSmtpEmTempoDeExecucao();
        $this->assertSame(['smtp', 'mail.rovuma.co.mz', 465, 'faturas@rovuma.co.mz', 'segredo-123'], [
            config('mail.default'), config('mail.mailers.smtp.host'), config('mail.mailers.smtp.port'), config('mail.from.address'), config('mail.mailers.smtp.password'),
        ]);

        // Leaving the password empty keeps it; going back to Vencia's sending keeps the details but stops using them.
        Livewire::test(Configuracoes::class)->assertSet('epModo', 'smtp')->set('epModo', 'plataforma')->call('guardarEmail')->assertHasNoErrors();
        $this->assertSame('segredo-123', Crypt::decryptString(Configuracao::obter('email_proprio')['password']));
        $this->assertSame([], Configuracao::emailProprio());

        // And a conta that drops to a smaller plan sends through the platform again.
        Livewire::test(Configuracoes::class)->set('epModo', 'brevo')->set('epRemetente', 'faturas@rovuma.co.mz')->set('epBrevoChave', 'xkeysib-teste')->call('guardarEmail')->assertHasNoErrors();
        $this->assertSame('brevo', Configuracao::emailProprio()['modo']);
        $this->noPlano('fat-plus');
        $this->assertSame([], Configuracao::emailProprio());
    }

    public function test_a_company_domain_needs_the_right_plan_and_must_be_its_own(): void
    {
        $this->noPlano('fat-plus');
        Livewire::test(Configuracoes::class)->set('dominio', 'faturas.rovuma.co.mz')->call('guardarDominio')->assertHasErrors(['dominio']);

        $this->noPlano('fat-pro');
        $outra = $this->outraConta();
        $outra->forceFill(['dominio' => 'ocupado.co.mz'])->save();

        Livewire::test(Configuracoes::class)
            ->set('dominio', 'vencia.exemplo.test')->call('guardarDominio')->assertHasErrors(['dominio'])
            ->set('dominio', 'app.vencia.exemplo.test')->call('guardarDominio')->assertHasErrors(['dominio'])
            ->set('dominio', '10.0.0.1')->call('guardarDominio')->assertHasErrors(['dominio'])
            ->set('dominio', 'ocupado.co.mz')->call('guardarDominio')->assertHasErrors(['dominio'])
            ->set('dominio', 'https://WWW.Faturas.Rovuma.co.mz/entrar')->call('guardarDominio')->assertHasNoErrors()
            ->assertSet('dominio', 'faturas.rovuma.co.mz')->assertSee('CNAME');

        $this->assertSame('faturas.rovuma.co.mz', $this->conta->fresh()->dominio);

        Http::fake(['https://faturas.rovuma.co.mz/dominio-ok' => Http::response(Dominio::token('faturas.rovuma.co.mz'))]);
        Livewire::test(Configuracoes::class)->call('verificarDominio')
            ->assertDispatched('toast', fn ($n, $p) => $p['title'] === 'O domínio está a funcionar');

        Livewire::test(Configuracoes::class)->set('dominio', '')->call('guardarDominio')->assertHasNoErrors();
        $this->assertNull($this->conta->fresh()->dominio);
    }

    public function test_visiting_through_the_company_domain_shows_the_company_and_opens_its_conta(): void
    {
        Configuracao::query()->updateOrCreate(['chave' => 'empresa'], ['valor' => ['nome' => 'Inspecções Exemplo Lda']]);
        $this->conta->forceFill(['dominio' => 'faturas.rovuma.co.mz'])->save();

        // The member also belongs to another conta and was last working there.
        $outra = $this->outraConta();
        $outra->membros()->attach($this->dono->id, ['papel' => 'dono']);
        $this->dono->forceFill(['conta_actual_id' => $outra->id])->save();

        auth()->logout();
        $this->get('https://faturas.rovuma.co.mz/')->assertRedirect('https://faturas.rovuma.co.mz/login');
        $this->get('https://faturas.rovuma.co.mz/login')->assertOk()->assertSee('Inspecções Exemplo Lda')->assertDontSee('Criar conta grátis');
        $this->get('https://faturas.rovuma.co.mz/dominio-ok')->assertOk()->assertSee(Dominio::token('faturas.rovuma.co.mz'));

        // The platform's own address and unknown hosts are untouched.
        $this->get('https://vencia.exemplo.test/login')->assertOk()->assertDontSee('Inspecções Exemplo Lda');
        $this->get('https://desconhecido.co.mz/login')->assertOk()->assertDontSee('Inspecções Exemplo Lda');

        $this->actingAs($this->dono->fresh());
        $this->get('https://faturas.rovuma.co.mz/faturacao')->assertOk()->assertSee('Painel');
        $this->assertSame($this->conta->id, $this->dono->fresh()->conta_actual_id);
    }

    public function test_updating_the_database_first_saves_a_full_copy(): void
    {
        $admin = User::factory()->create(['super_admin' => true]);
        $this->actingAs($admin);
        $pasta = app(CopiaSeguranca::class)->pasta();
        $antes = File::isDirectory($pasta) ? count(File::files($pasta)) : 0;

        DB::table('migrations')->where('migration', '2026_12_10_000001_planos_de_faturacao')->delete();

        Livewire::test(Visao::class)->call('actualizarBaseDeDados')
            ->assertDispatched('toast', fn ($n, $p) => $p['title'] === 'Base de dados actualizada' && str_contains($p['body'], 'cópia de segurança'));

        $this->assertSame($antes + 1, count(File::files($pasta)));
        $this->assertSame(3, Plano::query()->where('tipo', Conta::TIPO_FATURACAO)->count(), 'running it again adds nothing twice');

        collect(File::files($pasta))->sortByDesc(fn ($f) => $f->getMTime())->take(1)->each(fn ($f) => File::delete($f->getPathname()));
    }

    public function test_the_app_keeps_working_between_uploading_a_release_and_updating_the_database(): void
    {
        // What production looks like right after the files are extracted: the new columns are not there yet.
        Schema::table('planos', fn ($t) => $t->dropColumn('tipo'));
        Schema::table('contas', function ($t) {
            $t->dropUnique(['dominio']);
            $t->dropColumn('dominio');
        });

        $this->get(route('fat.painel'))->assertOk();
        $this->get(route('conta.plano'))->assertOk();
        $this->get(route('fat.configuracoes'))->assertOk();
        $this->get(route('fat.faturas'))->assertOk();
        $this->fatura();

        $this->actingAs(User::factory()->create(['super_admin' => true]));
        $this->get(route('admin.visao'))->assertOk();

        auth()->logout();
        $this->get('/')->assertOk();
        $this->get('/login')->assertOk();
        $this->get('https://faturas.rovuma.co.mz/login')->assertOk();
    }
}
