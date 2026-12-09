<?php

namespace App\Livewire\Fat;

use App\Models\FatArtigo;
use App\Models\FatCliente;
use App\Models\FatDocumento;
use App\Services\FatDocumentos;
use App\Services\FatPdf;
use App\Services\Limites;
use App\Support\ContaActual;
use App\Support\Valor;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;
use RuntimeException;

/**
 * Writes an invoice or pro forma (a draft until it is issued) and shows any
 * issued document, receipts included, with what can still be done to it:
 * open the PDF, cancel, copy, turn a pro forma into an invoice.
 */
#[Layout('layouts.app')]
class Editor extends Component
{
    use WithFileUploads;

    /** A bank slip chosen on an issued receipt's page: saved as soon as it finishes uploading. @var TemporaryUploadedFile|null */
    public $novoComprovativo = null;

    #[Locked]
    public ?int $docId = null;

    #[Locked]
    public string $tipo = FatDocumento::FATURA;

    public string $clienteId = '';

    public string $data = '';

    public string $vencimento = '';

    public string $moeda = 'MZN';

    public string $cambio = '1';

    public string $requisicao = '';

    public string $condicao = '';

    public string $notas = '';

    /** @var list<array<string, mixed>> */
    public array $linhas = [];

    /** The catalogue item picked in "Acrescentar serviço". */
    public string $artigoEscolhido = '';

    public bool $dialogoCliente = false;

    public string $novoClienteNome = '';

    public string $novoClienteNuit = '';

    public string $novoClienteMorada = '';

    public bool $dialogoAnular = false;

    /** The preview dialog; $previaVersao changes on every open so the frame reloads. */
    public bool $dialogoPrevia = false;

    public int $previaVersao = 0;

    public bool $dialogoEmail = false;

    /** True on the first screen after issuing: the PDF downloads by itself, once. */
    public bool $descarregarAoAbrir = false;

    public string $emailPara = '';

    public string $emailAssunto = '';

    public string $emailMensagem = '';

    public bool $emailGuardarNoCliente = true;

    public string $motivoAnulacao = '';

    public function mount(?FatDocumento $documento = null, ?string $tipo = null): void
    {
        $config = FatDocumentos::config();

        if ($documento?->exists) {
            $this->docId = $documento->id;
            $this->tipo = $documento->tipo;
            $this->clienteId = (string) $documento->fat_cliente_id;
            $this->data = $documento->data->toDateString();
            $this->vencimento = $documento->vencimento?->toDateString() ?? '';
            $this->moeda = $documento->moeda;
            $this->cambio = self::semZeros($documento->cambio);
            $this->requisicao = (string) $documento->requisicao;
            $this->condicao = (string) $documento->condicao_pagamento;
            $this->notas = (string) $documento->notas;
            $this->linhas = $documento->linhas->map(fn ($l) => [
                'fat_artigo_id' => $l->fat_artigo_id,
                'codigo' => (string) $l->codigo,
                'descricao' => $l->descricao,
                'detalhes' => (string) $l->detalhes,
                'quantidade' => self::semZeros($l->quantidade),
                'unidade' => $l->unidade,
                'preco' => self::semZeros($l->preco),
                'desconto_pct' => self::semZeros($l->desconto_pct),
                'taxa_iva' => self::semZeros($l->taxa_iva),
                'motivo_isencao' => (string) $l->motivo_isencao,
            ])->all();

            // Just issued: the PDF downloads by itself and, for a client with an email
            // (when the plan sends email), the dialog opens ready to send.
            if ((int) session('fat_emitido') === $documento->id && $documento->emitido()) {
                session()->forget('fat_emitido');
                $this->descarregarAoAbrir = true;

                if (filled($documento->cliente?->email) && app(Limites::class)->permite('fat_email')) {
                    $this->abrirEmail();
                }
            }

            return;
        }

        abort_unless(in_array($tipo, [FatDocumento::FATURA, FatDocumento::PROFORMA], true), 404);
        $this->tipo = $tipo;
        $this->data = Carbon::today()->toDateString();
        $this->moeda = isset(FatDocumento::MOEDAS[$config['moeda']]) ? $config['moeda'] : 'MZN';
        $this->cambio = $this->moeda === 'MZN' ? '1' : (string) $config['cambio'];
        $this->condicao = (string) $config['condicao_pagamento'];
        $this->linhas = [$this->linhaVazia()];

        $pedido = (int) request()->query('cliente');
        if ($pedido && FatCliente::query()->whereKey($pedido)->exists()) {
            $this->clienteId = (string) $pedido;
        }
    }

    /** "64.1999" stays, "3.00" becomes "3": what a person would type. */
    private static function semZeros(mixed $valor): string
    {
        $t = (string) $valor;

        return str_contains($t, '.') ? rtrim(rtrim($t, '0'), '.') : $t;
    }

    private function linhaVazia(): array
    {
        return [
            'fat_artigo_id' => null, 'codigo' => '', 'descricao' => '', 'detalhes' => '', 'quantidade' => '1', 'unidade' => 'UN',
            'preco' => '', 'desconto_pct' => '0', 'taxa_iva' => (string) FatDocumentos::config()['taxa_iva'], 'motivo_isencao' => '',
        ];
    }

    #[Computed]
    public function documento(): ?FatDocumento
    {
        return $this->docId ? FatDocumento::query()->with('cliente')->findOrFail($this->docId) : null;
    }

    /** A document that can still be edited: a new one, or a saved draft. */
    #[Computed]
    public function editavel(): bool
    {
        return ! $this->documento || $this->documento->rascunho();
    }

    /** The lines with numbers as numbers (people type "1.500,50" or "1500.5"). */
    private function linhasNormalizadas(): array
    {
        return array_map(function (array $l): array {
            foreach (['quantidade', 'preco', 'desconto_pct', 'taxa_iva'] as $campo) {
                $l[$campo] = Valor::normalizar((string) ($l[$campo] ?? '')) ?: '0';
            }

            return $l;
        }, array_values($this->linhas));
    }

    public function updatedMoeda(): void
    {
        $config = FatDocumentos::config();
        $this->cambio = match (true) {
            $this->moeda === 'MZN' => '1',
            $this->moeda === $config['moeda'] => (string) $config['cambio'],
            default => '',
        };
    }

    public function adicionarLinha(): void
    {
        abort_unless($this->editavel, 403);
        $this->linhas[] = $this->linhaVazia();
    }

    /** Appends a line filled from the catalogue (description, unit, price and IVA can still be changed on the line). */
    public function updatedArtigoEscolhido(): void
    {
        abort_unless($this->editavel, 403);
        $artigo = FatArtigo::query()->find((int) $this->artigoEscolhido);
        $this->artigoEscolhido = '';
        if (! $artigo) {
            return;
        }

        $linha = array_merge($this->linhaVazia(), [
            'fat_artigo_id' => $artigo->id,
            'codigo' => (string) $artigo->codigo,
            'descricao' => $artigo->descricao,
            'unidade' => $artigo->unidade,
            'preco' => self::semZeros($artigo->preco),
            'taxa_iva' => self::semZeros($artigo->taxa_iva),
        ]);

        // Fill the first empty line rather than leaving it behind.
        $ultima = array_key_last($this->linhas);
        if ($ultima !== null && trim((string) $this->linhas[$ultima]['descricao']) === '' && trim((string) $this->linhas[$ultima]['preco']) === '') {
            $this->linhas[$ultima] = $linha;
        } else {
            $this->linhas[] = $linha;
        }
    }

    public function removerLinha(int $i): void
    {
        abort_unless($this->editavel, 403);
        unset($this->linhas[$i]);
        $this->linhas = array_values($this->linhas) ?: [$this->linhaVazia()];
    }

    /** Validates the form and writes the draft. Returns null (with errors on the form) when something is wrong. */
    private function gravar(): ?FatDocumento
    {
        abort_unless($this->editavel, 403);
        $this->resetErrorBag();

        $this->cambio = Valor::normalizar($this->cambio);
        $this->linhas = $this->linhasNormalizadas();
        // Lines left completely empty are dropped instead of failing validation.
        $this->linhas = array_values(array_filter($this->linhas, fn (array $l) => trim((string) $l['descricao']) !== '' || (float) $l['preco'] > 0)) ?: [$this->linhaVazia()];

        $this->validate([
            'clienteId' => ['required', Rule::exists('fat_clientes', 'id')->where('conta_id', ContaActual::id())],
            'data' => ['required', 'date'],
            'vencimento' => ['nullable', 'date', 'after_or_equal:data'],
            'moeda' => ['required', Rule::in(array_keys(FatDocumento::MOEDAS))],
            'cambio' => [Rule::requiredIf($this->moeda !== 'MZN'), 'nullable', 'numeric', 'gt:0', 'max:1000000'],
            'requisicao' => ['nullable', 'string', 'max:120'],
            'condicao' => ['nullable', 'string', 'max:120'],
            'notas' => ['nullable', 'string', 'max:2000'],
            'linhas' => ['required', 'array', 'min:1', 'max:100'],
            'linhas.*.codigo' => ['nullable', 'string', 'max:40'],
            'linhas.*.descricao' => ['required', 'string', 'max:500'],
            'linhas.*.detalhes' => ['nullable', 'string', 'max:2000'],
            'linhas.*.quantidade' => ['required', 'numeric', 'gt:0', 'max:999999999'],
            'linhas.*.unidade' => ['nullable', 'string', 'max:10'],
            'linhas.*.preco' => ['required', 'numeric', 'min:0', 'max:999999999'],
            'linhas.*.desconto_pct' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'linhas.*.taxa_iva' => ['required', 'numeric', 'min:0', 'max:100'],
            'linhas.*.motivo_isencao' => ['nullable', 'string', 'max:160'],
        ], [
            'clienteId.required' => 'Escolhe o cliente.',
            'linhas.*.descricao.required' => 'Cada linha precisa de uma descrição.',
            'linhas.*.preco.required' => 'Indica o preço.',
            'cambio.required' => 'Indica o câmbio para meticais.',
        ], [
            'clienteId' => 'cliente', 'data' => 'data', 'vencimento' => 'vencimento', 'cambio' => 'câmbio',
            'linhas.*.quantidade' => 'quantidade', 'linhas.*.preco' => 'preço', 'linhas.*.desconto_pct' => 'desconto',
            'linhas.*.taxa_iva' => 'IVA', 'linhas.*.descricao' => 'descrição',
        ]);

        try {
            $doc = app(FatDocumentos::class)->guardarRascunho($this->documento, [
                'tipo' => $this->tipo,
                'fat_cliente_id' => (int) $this->clienteId,
                'data' => $this->data,
                'vencimento' => $this->vencimento,
                'moeda' => $this->moeda,
                'cambio' => $this->cambio,
                'requisicao' => $this->requisicao,
                'condicao_pagamento' => $this->condicao,
                'notas' => $this->notas,
            ], $this->linhas);
        } catch (RuntimeException $e) {
            $this->addError('geral', $e->getMessage());

            return null;
        }

        $this->docId = $doc->id;
        unset($this->documento, $this->editavel);

        return $doc;
    }

    public function guardar(): void
    {
        $novo = $this->docId === null;
        if (! $doc = $this->gravar()) {
            return;
        }

        if ($novo) {
            session()->flash('toast', ['title' => 'Rascunho guardado', 'body' => 'Ainda não tem número: só fica válido quando for emitido.']);
            $this->redirectRoute('fat.documentos.ver', $doc, navigate: true);

            return;
        }

        $this->dispatch('toast', title: 'Rascunho guardado', tone: 'success');
    }

    public function emitir(): void
    {
        if (! $doc = $this->gravar()) {
            return;
        }

        try {
            $doc = app(FatDocumentos::class)->emitir($doc);
        } catch (RuntimeException $e) {
            $this->addError('geral', $e->getMessage());

            return;
        }

        session()->flash('fat_emitido', $doc->id);

        session()->flash('toast', ['title' => FatDocumento::TIPOS[$doc->tipo][0].' emitida', 'body' => $doc->referencia().' para '.$doc->cliente_nome]);
        $this->redirectRoute('fat.documentos.ver', $doc, navigate: true);
    }

    public function apagarRascunho(): void
    {
        $doc = $this->documento;
        abort_unless($doc && $doc->rascunho(), 403);
        $tipo = $doc->tipo;
        $doc->delete();

        session()->flash('toast', ['title' => 'Rascunho apagado']);
        $this->redirectRoute($tipo === FatDocumento::PROFORMA ? 'fat.proformas' : 'fat.faturas', navigate: true);
    }

    public function anular(): void
    {
        Gate::authorize('gerir-negocio');
        $this->resetErrorBag();
        $doc = $this->documento;
        abort_unless($doc, 404);

        try {
            app(FatDocumentos::class)->anular($doc, $this->motivoAnulacao);
        } catch (RuntimeException $e) {
            $this->addError('motivoAnulacao', $e->getMessage());

            return;
        }

        $this->dialogoAnular = false;
        $this->motivoAnulacao = '';
        unset($this->documento, $this->editavel);
        $this->dispatch('toast', title: 'Documento anulado', body: $doc->referencia().'. O número fica registado e não volta a ser usado.', tone: 'success');
    }

    /**
     * Shows the document as it will come out. A draft is saved first (it
     * gets no number), so what is shown is exactly what is on the form.
     */
    public function preVisualizar(): void
    {
        if ($this->editavel && ! $this->gravar()) {
            return;
        }

        $this->previaVersao = time();
        $this->dialogoPrevia = true;
    }

    public function abrirEmail(): void
    {
        $doc = $this->documento;
        abort_unless($doc && $doc->emitido(), 403);

        $textos = app(FatPdf::class)->textosDoEmail($doc);
        $this->resetErrorBag();
        $this->emailPara = (string) ($doc->cliente?->email ?: $doc->enviado_para);
        $this->emailAssunto = $textos['assunto'];
        $this->emailMensagem = $textos['mensagem'];
        $this->emailGuardarNoCliente = blank($doc->cliente?->email);
        $this->dialogoEmail = true;
    }

    public function enviarEmail(): void
    {
        $doc = $this->documento;
        abort_unless($doc && $doc->emitido(), 403);
        $this->resetErrorBag();

        $dados = $this->validate([
            'emailPara' => ['required', 'email', 'max:255'],
            'emailAssunto' => ['required', 'string', 'max:200'],
            'emailMensagem' => ['required', 'string', 'max:5000'],
        ], [], ['emailPara' => 'email do cliente', 'emailAssunto' => 'assunto', 'emailMensagem' => 'mensagem']);

        try {
            app(FatDocumentos::class)->enviarPorEmail($doc, $dados['emailPara'], $dados['emailAssunto'], $dados['emailMensagem']);
        } catch (RuntimeException $e) {
            $this->addError('emailPara', $e->getMessage());

            return;
        }

        if ($this->emailGuardarNoCliente && $doc->cliente && blank($doc->cliente->email)) {
            $doc->cliente->update(['email' => $dados['emailPara']]);
        }

        $this->dialogoEmail = false;
        unset($this->documento);
        $this->dispatch('toast', title: 'Email enviado', body: $doc->referencia().' para '.$dados['emailPara'].'. Se o cliente não o vir, peça-lhe para ver o Spam.', tone: 'success');
    }

    public function updatedNovoComprovativo(): void
    {
        $doc = $this->documento;
        abort_unless($doc && $doc->tipo === FatDocumento::RECIBO && ! $doc->rascunho(), 403);

        $this->validate(['novoComprovativo' => ['required', 'file', 'mimes:jpg,jpeg,png,webp,pdf', 'max:4096']], [], ['novoComprovativo' => 'borderô']);

        app(FatDocumentos::class)->guardarComprovativo($doc, $this->novoComprovativo);
        $this->novoComprovativo = null;
        unset($this->documento);
        $this->dispatch('toast', title: 'Borderô guardado', body: 'Fica junto do '.$doc->referencia().'.', tone: 'success');
    }

    public function removerComprovativo(): void
    {
        Gate::authorize('gerir-negocio');
        $doc = $this->documento;
        abort_unless($doc && $doc->tipo === FatDocumento::RECIBO, 403);

        app(FatDocumentos::class)->removerComprovativo($doc);
        unset($this->documento);
        $this->dispatch('toast', title: 'Borderô removido', tone: 'success');
    }

    /** A new draft with the same content; $paraFatura turns a pro forma into an invoice draft. */
    public function copiar(bool $paraFatura = false): void
    {
        $doc = $this->documento;
        abort_unless($doc && ! $doc->rascunho(), 403);

        try {
            $novo = app(FatDocumentos::class)->duplicar($doc, $paraFatura ? FatDocumento::FATURA : null);
        } catch (RuntimeException $e) {
            $this->dispatch('toast', title: 'Não foi possível copiar', body: $e->getMessage(), tone: 'danger');

            return;
        }

        session()->flash('toast', ['title' => 'Rascunho criado', 'body' => 'Revê os dados e emite quando estiver certo.']);
        $this->redirectRoute('fat.documentos.ver', $novo, navigate: true);
    }

    public function abrirNovoCliente(): void
    {
        $this->resetErrorBag();
        $this->novoClienteNome = $this->novoClienteNuit = $this->novoClienteMorada = '';
        $this->dialogoCliente = true;
    }

    public function criarCliente(): void
    {
        abort_unless($this->editavel, 403);
        $dados = $this->validate([
            'novoClienteNome' => ['required', 'string', 'max:255'],
            'novoClienteNuit' => ['nullable', 'string', 'max:30'],
            'novoClienteMorada' => ['nullable', 'string', 'max:1000'],
        ], [], ['novoClienteNome' => 'nome', 'novoClienteNuit' => 'NUIT', 'novoClienteMorada' => 'morada']);

        if (! app(Limites::class)->pode('fat_clientes')) {
            $this->addError('novoClienteNome', app(Limites::class)->motivo('fat_clientes'));

            return;
        }

        $cliente = FatCliente::create([
            'nome' => trim($dados['novoClienteNome']),
            'nuit' => trim((string) $dados['novoClienteNuit']) ?: null,
            'morada' => trim((string) $dados['novoClienteMorada']) ?: null,
        ]);

        $this->clienteId = (string) $cliente->id;
        $this->dialogoCliente = false;
        $this->dispatch('toast', title: 'Cliente criado', body: $cliente->nome, tone: 'success');
    }

    public function render()
    {
        $doc = $this->documento;
        $titulo = $doc && ! $doc->rascunho()
            ? $doc->referencia()
            : ($doc ? 'Rascunho de ' : 'Nova ').mb_strtolower(FatDocumento::TIPOS[$this->tipo][0]);

        return view('livewire.fat.editor', [
            'doc' => $doc,
            'titulo' => $titulo,
            'clientes' => $this->editavel ? FatCliente::query()->where(fn ($q) => $q->where('activo', true)->orWhere('id', (int) $this->clienteId))->orderBy('nome')->get(['id', 'nome', 'nuit']) : collect(),
            'artigos' => $this->editavel ? FatArtigo::query()->where('activo', true)->orderBy('descricao')->get() : collect(),
            'liquidacoes' => $doc && $doc->tipo === FatDocumento::RECIBO ? $doc->liquidacoes()->with('fatura')->get() : collect(),
            'recebimentos' => $doc && $doc->tipo === FatDocumento::FATURA ? $doc->recebimentos()->with('recibo')->get()->filter(fn ($l) => $l->recibo?->emitido()) : collect(),
        ])->title($titulo);
    }
}
