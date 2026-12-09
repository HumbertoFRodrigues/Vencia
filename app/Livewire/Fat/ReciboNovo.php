<?php

namespace App\Livewire\Fat;

use App\Models\FatCliente;
use App\Models\FatDocumento;
use App\Services\FatDocumentos;
use App\Support\Valor;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;
use RuntimeException;

/** Records what a client paid: pick the client, say how much goes to each open invoice, and a numbered receipt is issued. */
#[Layout('layouts.app')]
#[Title('Registar recebimento')]
class ReciboNovo extends Component
{
    use WithFileUploads;

    /** The bank slip (borderô) proving the payment: photo or PDF, optional. @var TemporaryUploadedFile|null */
    public $comprovativo = null;

    public const MEIOS = ['Transferência bancária', 'Depósito', 'Cheque', 'Numerário', 'M-Pesa', 'e-Mola', 'Outro'];

    public string $clienteId = '';

    public string $data = '';

    public string $moeda = 'MZN';

    public string $cambio = '1';

    public string $meio = 'Transferência bancária';

    public string $referencia = '';

    public string $notas = '';

    /** @var array<int|string, string> invoice id => amount received, in the receipt's currency */
    public array $valores = [];

    public function mount(): void
    {
        $this->data = Carbon::today()->toDateString();

        $cliente = FatCliente::query()->find((int) request()->query('cliente'));
        if ($cliente) {
            $this->clienteId = (string) $cliente->id;

            // Coming from one invoice: receive in its currency and propose paying all of it.
            $fatura = $this->faturas->firstWhere('id', (int) request()->query('fatura'));
            if ($fatura) {
                $this->moeda = $fatura->moeda;
                $this->cambio = $fatura->moeda === 'MZN' ? '1' : rtrim(rtrim((string) $fatura->cambio, '0'), '.');
                $this->valores[$fatura->id] = number_format($fatura->emAberto(), 2, '.', '');
            }
        }
    }

    /** The chosen client's issued invoices that still have something to receive, oldest first. */
    #[Computed]
    public function faturas(): Collection
    {
        if ($this->clienteId === '') {
            return collect();
        }

        return FatDocumento::query()
            ->where(['tipo' => FatDocumento::FATURA, 'estado' => FatDocumento::EMITIDO, 'fat_cliente_id' => (int) $this->clienteId])
            ->whereColumn('liquidado', '<', 'total')
            ->orderBy('data')->orderBy('numero')->get();
    }

    private function cambioNumero(): float
    {
        $t = Valor::normalizar($this->cambio);

        return $this->moeda === 'MZN' ? 1.0 : (is_numeric($t) ? (float) $t : 0.0);
    }

    /** What an invoice still owes, in the receipt's currency (0 while the exchange rate is missing). */
    public function emAbertoAqui(FatDocumento $fatura): float
    {
        $cambio = $this->cambioNumero();

        return $cambio > 0 ? FatDocumentos::emAbertoEm($fatura, $this->moeda, $cambio) : 0.0;
    }

    #[Computed]
    public function total(): float
    {
        return round(collect($this->valores)->sum(fn ($v) => is_numeric(Valor::normalizar((string) $v)) ? (float) Valor::normalizar((string) $v) : 0), 2);
    }

    public function updatedClienteId(): void
    {
        $this->valores = [];
        unset($this->faturas);
    }

    public function updatedMoeda(): void
    {
        $config = FatDocumentos::config();
        $this->cambio = match (true) {
            $this->moeda === 'MZN' => '1',
            $this->moeda === $config['moeda'] => (string) $config['cambio'],
            default => '',
        };
        $this->valores = [];
    }

    /** Fills one invoice's amount with all that is open. */
    public function tudo(int $faturaId): void
    {
        $fatura = $this->faturas->firstWhere('id', $faturaId);
        if ($fatura && $this->cambioNumero() > 0) {
            $this->valores[$faturaId] = number_format($this->emAbertoAqui($fatura), 2, '.', '');
        }
    }

    public function tudoEmTodas(): void
    {
        foreach ($this->faturas as $fatura) {
            $this->tudo($fatura->id);
        }
    }

    public function emitir(): void
    {
        $this->resetErrorBag();
        $this->cambio = Valor::normalizar($this->cambio);

        $this->validate([
            'clienteId' => ['required'],
            'data' => ['required', 'date', 'before_or_equal:today'],
            'moeda' => ['required', Rule::in(array_keys(FatDocumento::MOEDAS))],
            'cambio' => [Rule::requiredIf($this->moeda !== 'MZN'), 'nullable', 'numeric', 'gt:0'],
            'meio' => ['required', Rule::in(self::MEIOS)],
            'referencia' => ['nullable', 'string', 'max:120'],
            'notas' => ['nullable', 'string', 'max:1000'],
            'comprovativo' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp,pdf', 'max:4096'],
        ], [
            'clienteId.required' => 'Escolhe o cliente.',
            'cambio.required' => 'Indica o câmbio para meticais.',
            'data.before_or_equal' => 'A data de um recibo não pode ser futura.',
        ], ['cambio' => 'câmbio', 'meio' => 'meio de pagamento', 'referencia' => 'referência', 'comprovativo' => 'borderô']);

        $cliente = FatCliente::query()->findOrFail((int) $this->clienteId);
        $valores = [];
        foreach ($this->valores as $id => $v) {
            $n = Valor::normalizar((string) $v);
            if ($n !== '' && ! is_numeric($n)) {
                $this->addError('valores', 'Um dos valores não é um número.');

                return;
            }
            $valores[(int) $id] = (float) $n;
        }

        try {
            $recibo = app(FatDocumentos::class)->emitirRecibo($cliente, [
                'data' => $this->data,
                'moeda' => $this->moeda,
                'cambio' => $this->cambio,
                'meio_pagamento' => $this->meio,
                'referencia_pagamento' => $this->referencia,
                'notas' => $this->notas,
            ], $valores);
        } catch (RuntimeException $e) {
            $this->addError('valores', $e->getMessage());

            return;
        }

        if ($this->comprovativo) {
            app(FatDocumentos::class)->guardarComprovativo($recibo, $this->comprovativo);
        }

        session()->flash('toast', ['title' => 'Recibo emitido', 'body' => $recibo->referencia().' para '.$recibo->cliente_nome.($this->comprovativo ? ', com o borderô guardado' : '')]);
        session()->flash('fat_emitido', $recibo->id);
        $this->redirectRoute('fat.documentos.ver', $recibo, navigate: true);
    }

    public function render()
    {
        return view('livewire.fat.recibo-novo', [
            // Clients who owe something come first: they are who a receipt is for.
            'clientes' => FatCliente::query()->where('activo', true)->orderBy('nome')->get(['id', 'nome', 'nuit']),
            'devedores' => FatDocumento::query()->where(['tipo' => FatDocumento::FATURA, 'estado' => FatDocumento::EMITIDO])->whereColumn('liquidado', '<', 'total')->pluck('fat_cliente_id')->unique()->all(),
        ]);
    }
}
