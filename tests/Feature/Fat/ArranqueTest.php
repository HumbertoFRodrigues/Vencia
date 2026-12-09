<?php

namespace Tests\Feature\Fat;

use App\Livewire\Admin\Contas;
use App\Models\Configuracao;
use App\Models\Conta;
use App\Models\FatArtigo;
use App\Models\FatCliente;
use App\Models\User;
use App\Services\FatDocumentos;
use App\Support\ContaActual;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

/** The super-admin creates an invoicing conta that is ready to use: owner, type, plan and a starter pack. */
class ArranqueTest extends TestCase
{
    use RefreshDatabase;

    private function pacote(array $mudar = []): string
    {
        return json_encode($mudar + [
            'fat' => ['nuit' => '400000029', 'morada' => "Rua X\nBeira", 'banco' => 'BANCO 000', 'moeda' => 'USD', 'cambio' => '64.20', 'idioma' => 'en', 'tipo' => 'ignorado'],
            'logo' => ['nome' => 'logo.png', 'base64' => base64_encode(file_get_contents(public_path('assets/logo-mark.png')))],
            'clientes' => [['nome' => 'Transportes Rovuma Lda', 'nuit' => '400000011', 'morada' => "Rua do Porto 12\nBeira", 'conta_id' => 999]],
            'artigos' => [['codigo' => 'INS-001', 'descricao' => 'Inspecção de carga', 'preco' => 230], ['descricao' => 'Selo', 'preco' => 4.5, 'taxa_iva' => 0]],
            'numeracao' => ['FA' => 37, 'XX' => 5],
        ]);
    }

    public function test_one_step_gives_an_owner_a_ready_invoicing_conta(): void
    {
        Storage::fake('public');
        $this->actingAs(User::factory()->create(['super_admin' => true]));

        $pagina = Livewire::test(Contas::class)->call('abrirNova')
            ->set('novaEmpresa', 'Inspecções Exemplo Lda')->set('novaEmail', 'Dono@Exemplo.co.mz')->set('novaPacote', $this->pacote())
            ->call('criarFaturacao')->assertHasNoErrors();

        $criada = $pagina->get('criada');
        $dono = User::query()->where('email', 'dono@exemplo.co.mz')->sole();
        $conta = Conta::query()->where('nome', 'Inspecções Exemplo Lda')->sole();

        $this->assertSame($dono->email, $criada['email']);
        $this->assertTrue(Hash::check($criada['password'], $dono->password), 'the password shown is the one that works');
        $this->assertNotNull($dono->email_verified_at);
        $this->assertTrue($conta->faturacao());
        $this->assertSame('fat-pro', $conta->planoEfectivo()->slug);
        $this->assertNull($conta->plano_ate);
        $this->assertSame($conta->id, $dono->fresh()->conta_actual_id);

        ContaActual::usar($conta, function () use ($conta): void {
            $fat = FatDocumentos::config();
            $this->assertSame(['400000029', 'USD', '64.20', 'en'], [$fat['nuit'], $fat['moeda'], $fat['cambio'], $fat['idioma']]);
            $this->assertArrayNotHasKey('tipo', Configuracao::obter('fat'), 'unknown keys are dropped');

            $logo = Configuracao::obter('empresa')['logo_path'];
            $this->assertStringStartsWith('contas/'.$conta->id.'/logos/', $logo);
            Storage::disk('public')->assertExists($logo);

            $this->assertSame($conta->id, FatCliente::query()->sole()->conta_id, 'a conta_id in the pack is ignored');
            $this->assertSame(['INS-001', null], FatArtigo::query()->orderBy('id')->pluck('codigo')->all());
            $this->assertSame(['16.00', '0.00'], FatArtigo::query()->orderBy('id')->pluck('taxa_iva')->all());
            $this->assertSame(37, FatDocumentos::proximoNumero('FA'));
        });

        // The owner lands straight in the invoicing area.
        $this->actingAs($dono->fresh())->get('/painel')->assertRedirect(route('fat.painel'));
    }

    public function test_an_existing_user_keeps_their_password_and_a_bad_pack_creates_nothing(): void
    {
        $this->actingAs(User::factory()->create(['super_admin' => true]));
        $existente = User::factory()->create(['email' => 'ja@existe.mz']);

        Livewire::test(Contas::class)->call('abrirNova')
            ->set('novaEmpresa', 'Empresa A')->set('novaEmail', 'ja@existe.mz')
            ->call('criarFaturacao')->assertHasNoErrors()
            ->assertSet('criada.password', null);
        $this->assertSame($existente->password, $existente->fresh()->password);
        $this->assertTrue(Conta::query()->where('nome', 'Empresa A')->sole()->faturacao());

        $antes = Conta::query()->count();
        foreach (['isto não é json', $this->pacote(['logo' => ['base64' => base64_encode('<?php echo 1;')]]), $this->pacote(['artigos' => [['descricao' => 'Sem preço']]])] as $mau) {
            Livewire::test(Contas::class)->call('abrirNova')
                ->set('novaEmpresa', 'Empresa B')->set('novaEmail', 'novo@b.mz')->set('novaPacote', $mau)
                ->call('criarFaturacao')->assertHasErrors(['novaPacote']);
        }
        $this->assertSame($antes, Conta::query()->count());
        $this->assertNull(User::query()->where('email', 'novo@b.mz')->first());
    }

    public function test_the_super_admin_may_choose_the_first_password(): void
    {
        $this->actingAs(User::factory()->create(['super_admin' => true]));

        Livewire::test(Contas::class)->call('abrirNova')
            ->set('novaEmpresa', 'Empresa C')->set('novaEmail', 'dono@c.mz')->set('novaPassword', 'curta')
            ->call('criarFaturacao')->assertHasErrors(['novaPassword'])
            ->set('novaPassword', 'Escolhida123')->call('criarFaturacao')->assertHasNoErrors()
            ->assertSet('criada.password', 'Escolhida123');

        $this->assertTrue(Hash::check('Escolhida123', User::query()->where('email', 'dono@c.mz')->sole()->password));
    }

    public function test_only_the_super_admin_can_create_one(): void
    {
        $this->actingAs(User::factory()->create());

        $this->get('/admin/contas')->assertForbidden();
        Livewire::test(Contas::class)->set('novaEmpresa', 'X')->set('novaEmail', 'x@x.mz')->call('criarFaturacao')->assertForbidden();
    }
}
