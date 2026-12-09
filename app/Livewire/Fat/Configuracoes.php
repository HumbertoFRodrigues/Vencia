<?php

namespace App\Livewire\Fat;

use App\Models\ActividadeAdmin;
use App\Models\Configuracao;
use App\Models\Conta;
use App\Models\FatDocumento;
use App\Services\FatDocumentos;
use App\Services\Limites;
use App\Support\ContaActual;
use App\Support\Dominio;
use App\Support\Valor;
use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;
use RuntimeException;
use Throwable;

/**
 * What an invoicing conta prints on its documents (company, tax number,
 * address, bank details, logo), the defaults of a new document, and where
 * each numbering continues from.
 */
#[Layout('layouts.app')]
#[Title('Configurações')]
class Configuracoes extends Component
{
    use WithFileUploads;

    public string $nome = '';

    public string $email = '';

    /** @var TemporaryUploadedFile|null */
    public $novoLogo = null;

    public string $nuit = '';

    public string $morada = '';

    public string $contactos = '';

    public string $banco = '';

    public string $idioma = 'pt';

    public string $moeda = 'MZN';

    public string $cambio = '';

    public string $taxaIva = '16';

    public string $condicao = '';

    public string $rodape = '';

    /** How documents are emailed: "plataforma" (through Vencia), "smtp" (the company's mailbox) or "brevo" (its Brevo account). */
    public string $epModo = 'plataforma';

    public string $epRemetente = '';

    public string $epServidor = '';

    public string $epPorta = '587';

    public string $epSeguranca = 'STARTTLS';

    public string $epUtilizador = '';

    /** Only ever filled to change it: the saved one is never sent back to the browser. */
    public string $epPassword = '';

    public string $epBrevoChave = '';

    public string $dominio = '';

    /** @var array<string, string> document type => next number this year */
    public array $proximos = [];

    public function mount(): void
    {
        $empresa = Configuracao::obter('empresa', []);
        $this->nome = (string) ($empresa['nome'] ?? ContaActual::get()?->nome ?? '');
        $this->email = (string) ($empresa['email'] ?? '');

        $fat = FatDocumentos::config();
        $this->nuit = (string) $fat['nuit'];
        $this->morada = (string) $fat['morada'];
        $this->contactos = (string) $fat['contactos'];
        $this->banco = (string) $fat['banco'];
        $this->idioma = (string) $fat['idioma'];
        $this->moeda = (string) $fat['moeda'];
        $this->cambio = (string) $fat['cambio'];
        $this->taxaIva = (string) $fat['taxa_iva'];
        $this->condicao = (string) $fat['condicao_pagamento'];
        $this->rodape = (string) $fat['rodape'];

        $proprio = Configuracao::obter('email_proprio', []);
        $this->epModo = ($proprio['activo'] ?? false) && in_array($proprio['modo'] ?? '', ['smtp', 'brevo'], true) ? $proprio['modo'] : 'plataforma';
        $this->epRemetente = (string) ($proprio['remetente'] ?? '');
        $this->epServidor = (string) ($proprio['servidor'] ?? '');
        $this->epPorta = (string) (($proprio['porta'] ?? '') ?: '587');
        $this->epSeguranca = (string) (($proprio['seguranca'] ?? '') ?: 'STARTTLS');
        $this->epUtilizador = (string) ($proprio['utilizador'] ?? '');
        $this->dominio = (string) (ContaActual::get()?->dominio ?? '');

        $this->carregarProximos();
    }

    /**
     * The company's own sending. The password and the API key are stored
     * encrypted and kept when the field is left empty.
     */
    public function guardarEmail(): void
    {
        $this->authorize('gerir-negocio');
        $this->resetErrorBag();
        $limites = app(Limites::class);

        if ($this->epModo !== 'plataforma' && ! $limites->permite('fat_email_proprio')) {
            $this->addError('epModo', $limites->motivo('fat_email_proprio'));

            return;
        }

        $existente = Configuracao::obter('email_proprio', []);
        $dados = $this->validate([
            'epModo' => ['required', Rule::in(['plataforma', 'smtp', 'brevo'])],
            'epRemetente' => [$this->epModo === 'plataforma' ? 'nullable' : 'required', 'email', 'max:255'],
            'epServidor' => [$this->epModo === 'smtp' ? 'required' : 'nullable', 'string', 'max:255', 'regex:/^[A-Za-z0-9.-]+$/'],
            'epPorta' => ['nullable', 'integer', 'between:1,65535'],
            'epSeguranca' => ['required', Rule::in(['STARTTLS', 'SSL'])],
            'epUtilizador' => [$this->epModo === 'smtp' ? 'required' : 'nullable', 'string', 'max:255'],
            'epPassword' => [$this->epModo === 'smtp' && blank($existente['password'] ?? null) ? 'required' : 'nullable', 'string', 'max:255'],
            'epBrevoChave' => [$this->epModo === 'brevo' && blank($existente['brevo_chave'] ?? null) ? 'required' : 'nullable', 'string', 'max:255'],
        ], [], ['epRemetente' => 'endereço de envio', 'epServidor' => 'servidor', 'epPorta' => 'porta', 'epUtilizador' => 'utilizador', 'epPassword' => 'palavra-passe', 'epBrevoChave' => 'chave API do Brevo']);

        Configuracao::query()->updateOrCreate(['chave' => 'email_proprio'], ['valor' => [
            'activo' => $dados['epModo'] !== 'plataforma',
            'modo' => $dados['epModo'] === 'plataforma' ? ($existente['modo'] ?? 'smtp') : $dados['epModo'],
            'remetente' => trim((string) $dados['epRemetente']),
            'servidor' => trim((string) $dados['epServidor']),
            'porta' => (string) ($dados['epPorta'] ?: 587),
            'seguranca' => $dados['epSeguranca'],
            'utilizador' => trim((string) $dados['epUtilizador']),
            'password' => filled($dados['epPassword']) ? Crypt::encryptString($dados['epPassword']) : ($existente['password'] ?? null),
            'brevo_chave' => filled($dados['epBrevoChave']) ? Crypt::encryptString(trim($dados['epBrevoChave'])) : ($existente['brevo_chave'] ?? null),
        ]]);

        $this->epPassword = '';
        $this->epBrevoChave = '';
        $this->dispatch('toast', title: 'Envio de email guardado', body: $dados['epModo'] === 'plataforma'
            ? 'Os documentos saem pelo envio da Vencia, com o nome da empresa.'
            : 'Os documentos passam a sair de '.$dados['epRemetente'].'. Envia um email de teste para confirmar.', tone: 'success');
    }

    /** Sends one message to the person signed in, through whatever is saved, and says plainly if it failed. */
    public function testarEmail(): void
    {
        $this->authorize('gerir-negocio');
        $destino = (string) auth()->user()->email;
        $chave = 'fat-teste-email:'.ContaActual::id();

        if (RateLimiter::tooManyAttempts($chave, 5)) {
            $this->dispatch('toast', title: 'Espera um pouco', body: 'Já foram enviados vários testes. Tenta de novo daqui a '.ceil(RateLimiter::availableIn($chave) / 60).' minutos.', tone: 'warning');

            return;
        }
        RateLimiter::hit($chave, 900);

        try {
            Configuracao::aplicarSmtpEmTempoDeExecucao();
            $proprio = Configuracao::emailProprio() !== [];
            Mail::raw("Este é um email de teste do envio de documentos.\n\nSe o estás a ler, as faturas, pro formas e recibos chegam aos teus clientes a partir deste endereço.", function ($m) use ($destino): void {
                $m->to($destino)->subject('Teste de envio de email');
            });
        } catch (Throwable $e) {
            Log::warning('Teste de email da conta '.ContaActual::id().' falhou: '.$e->getMessage());
            $this->dispatch('toast', title: 'O envio falhou', body: Str::limit($e->getMessage(), 240), tone: 'danger');

            return;
        }

        $this->dispatch('toast', title: 'Email de teste enviado', body: 'Para '.$destino.', '.($proprio ? 'pelo email da empresa' : 'pelo envio da Vencia').'. Se não o vires, vê o Spam.', tone: 'success');
    }

    /** The company's own address for opening the app. Only the dono changes it, and only on a plan that includes it. */
    public function guardarDominio(): void
    {
        $this->authorize('gerir-conta');
        $this->resetErrorBag('dominio');
        $conta = ContaActual::get();
        $novo = Dominio::normalizar($this->dominio);
        $antigo = $conta->dominio;

        if ($novo !== '') {
            if (! app(Limites::class)->permite('fat_dominio')) {
                $this->addError('dominio', app(Limites::class)->motivo('fat_dominio'));

                return;
            }
            if (! Dominio::valido($novo) || Dominio::daPlataforma($novo)) {
                $this->addError('dominio', 'Escreve um domínio teu, por exemplo faturas.empresa.co.mz.');

                return;
            }
            if (Conta::query()->where('dominio', $novo)->whereKeyNot($conta->id)->exists()) {
                $this->addError('dominio', 'Este domínio já está ligado a outra conta. Se é teu, fala com o suporte.');

                return;
            }
        }

        try {
            $conta->forceFill(['dominio' => $novo ?: null])->save();
        } catch (QueryException) {
            $this->addError('dominio', 'Ainda não é possível guardar o domínio. Fala com o suporte.');

            return;
        }

        Dominio::esquecer($antigo);
        Dominio::esquecer($novo);
        $this->dominio = $novo;
        ActividadeAdmin::registar('conta.dominio', 'conta:'.$conta->id, $novo !== '' ? $novo : 'removido ('.$antigo.')');
        $this->dispatch('toast', title: $novo !== '' ? 'Domínio guardado' : 'Domínio removido', body: $novo !== '' ? 'Falta apontá-lo para o servidor: segue os passos abaixo e depois clica em Verificar.' : null, tone: 'success');
    }

    /** Asks the domain for the code only this app can give: yes means people can already open the app there. */
    public function verificarDominio(): void
    {
        $this->authorize('gerir-conta');
        $dominio = (string) ContaActual::get()->dominio;
        if ($dominio === '') {
            return;
        }

        $chega = false;
        foreach (['https', 'http'] as $esquema) {
            try {
                $r = Http::timeout(8)->connectTimeout(5)->withoutRedirecting()->get($esquema.'://'.$dominio.'/dominio-ok');
                if ($r->ok() && hash_equals(Dominio::token($dominio), trim($r->body()))) {
                    $chega = $esquema;
                    break;
                }
            } catch (Throwable) {
                // Not reachable this way: try the next one.
            }
        }

        match ($chega) {
            'https' => $this->dispatch('toast', title: 'O domínio está a funcionar', body: 'Já podes entrar em https://'.$dominio, tone: 'success'),
            'http' => $this->dispatch('toast', title: 'Quase: falta o certificado', body: 'O domínio já chega aqui, mas ainda sem ligação segura (https). O suporte activa o certificado no servidor.', tone: 'warning'),
            default => $this->dispatch('toast', title: 'O domínio ainda não chega aqui', body: 'Confirma o registo no DNS (pode demorar algumas horas) e que o suporte já o activou no servidor.', tone: 'warning'),
        };
    }

    private function carregarProximos(): void
    {
        foreach (array_keys(FatDocumento::TIPOS) as $tipo) {
            $this->proximos[$tipo] = (string) FatDocumentos::proximoNumero($tipo);
        }
    }

    public function guardarEmpresa(): void
    {
        $dados = $this->validate([
            'nome' => ['required', 'string', 'max:255'],
            'email' => ['nullable', 'email', 'max:255'],
            'novoLogo' => ['nullable', 'image', 'mimes:png,jpg,jpeg,webp,gif', 'max:2048'],
            'nuit' => ['nullable', 'string', 'max:30'],
            'morada' => ['nullable', 'string', 'max:600'],
            'contactos' => ['nullable', 'string', 'max:600'],
        ], [], ['nome' => 'nome da empresa', 'novoLogo' => 'logótipo', 'nuit' => 'NUIT']);

        $empresa = Configuracao::obter('empresa', []);
        $empresa['nome'] = trim($dados['nome']);
        $empresa['email'] = trim((string) $dados['email']);
        if ($this->novoLogo) {
            $empresa['logo_path'] = $this->novoLogo->store(ContaActual::pastaLogos(), 'public');
        }
        Configuracao::query()->updateOrCreate(['chave' => 'empresa'], ['valor' => $empresa]);

        $this->gravarFat(['nuit' => trim($this->nuit), 'morada' => trim($this->morada), 'contactos' => trim($this->contactos)]);

        $this->novoLogo = null;
        $this->dispatch('toast', title: 'Dados da empresa guardados', body: 'Passam a aparecer nos próximos documentos.', tone: 'success');
    }

    public function guardarDocumentos(): void
    {
        $this->cambio = Valor::normalizar($this->cambio);
        $this->taxaIva = Valor::normalizar($this->taxaIva);

        $this->validate([
            'idioma' => ['required', Rule::in(['pt', 'en'])],
            'moeda' => ['required', Rule::in(array_keys(FatDocumento::MOEDAS))],
            'cambio' => ['nullable', 'numeric', 'gt:0', 'max:1000000'],
            'taxaIva' => ['required', 'numeric', 'min:0', 'max:100'],
            'condicao' => ['nullable', 'string', 'max:120'],
            'banco' => ['nullable', 'string', 'max:1000'],
            'rodape' => ['nullable', 'string', 'max:300'],
        ], [], ['cambio' => 'câmbio', 'taxaIva' => 'IVA', 'condicao' => 'condição de pagamento', 'banco' => 'dados bancários', 'rodape' => 'rodapé']);

        $this->gravarFat([
            'idioma' => $this->idioma,
            'moeda' => $this->moeda,
            'cambio' => $this->moeda === 'MZN' ? '' : $this->cambio,
            'taxa_iva' => $this->taxaIva,
            'condicao_pagamento' => trim($this->condicao),
            'banco' => trim($this->banco),
            'rodape' => trim($this->rodape),
        ]);

        $this->dispatch('toast', title: 'Documentos configurados', tone: 'success');
    }

    /** Merges $valores into the conta's "fat" settings. */
    private function gravarFat(array $valores): void
    {
        Configuracao::query()->updateOrCreate(['chave' => 'fat'], ['valor' => array_merge(Configuracao::obter('fat', []), $valores)]);
    }

    /** Where a numbering continues from, for a company that already issued documents elsewhere this year. */
    public function guardarNumero(string $tipo): void
    {
        abort_unless(isset(FatDocumento::TIPOS[$tipo]), 404);
        $valor = trim((string) ($this->proximos[$tipo] ?? ''));

        if (! ctype_digit($valor) || (int) $valor < 1) {
            $this->addError('proximos.'.$tipo, 'Escreve um número inteiro, a partir de 1.');

            return;
        }

        try {
            app(FatDocumentos::class)->definirProximoNumero($tipo, (int) Carbon::today()->year, (int) $valor);
        } catch (RuntimeException $e) {
            $this->addError('proximos.'.$tipo, $e->getMessage());
            $this->carregarProximos();

            return;
        }

        $this->resetErrorBag('proximos.'.$tipo);
        $this->carregarProximos();
        $this->dispatch('toast', title: 'Numeração actualizada', body: 'Próxim'.($tipo === FatDocumento::RECIBO ? 'o ' : 'a ').mb_strtolower(FatDocumento::TIPOS[$tipo][0]).': n.º '.$valor.'/'.Carbon::today()->year, tone: 'success');
    }

    public function render()
    {
        return view('livewire.fat.configuracoes', [
            'empresa' => Configuracao::obter('empresa', []),
            'podeEmailProprio' => app(Limites::class)->permite('fat_email_proprio'),
            'podeEnviar' => app(Limites::class)->permite('fat_email'),
            'podeDominio' => app(Limites::class)->permite('fat_dominio'),
            'emailGuardado' => Configuracao::obter('email_proprio', []),
            'dominioGuardado' => (string) (ContaActual::get()?->dominio ?? ''),
            'hostPlataforma' => Dominio::principal(),
            'ano' => (int) Carbon::today()->year,
            'emitidos' => FatDocumento::query()->whereNotNull('numero')->where('serie', Carbon::today()->year)
                ->selectRaw('tipo, max(numero) as maior')->groupBy('tipo')->pluck('maior', 'tipo'),
        ]);
    }
}
