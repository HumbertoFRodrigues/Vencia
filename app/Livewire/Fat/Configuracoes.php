<?php

namespace App\Livewire\Fat;

use App\Models\Configuracao;
use App\Models\FatDocumento;
use App\Services\FatDocumentos;
use App\Support\ContaActual;
use App\Support\Valor;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;
use RuntimeException;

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

        $this->carregarProximos();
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
            'ano' => (int) Carbon::today()->year,
            'emitidos' => FatDocumento::query()->whereNotNull('numero')->where('serie', Carbon::today()->year)
                ->selectRaw('tipo, max(numero) as maior')->groupBy('tipo')->pluck('maior', 'tipo'),
        ]);
    }
}
