<?php

namespace App\Livewire\Fat;

use App\Models\FatCliente;
use App\Models\FatDocumento;
use App\Services\Limites;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/** The clients an invoicing conta issues documents to. */
#[Layout('layouts.app')]
#[Title('Clientes')]
class Clientes extends Component
{
    use WithPagination;

    #[Url]
    public string $q = '';

    public bool $aberto = false;

    #[Locked]
    public ?int $editandoId = null;

    public string $nome = '';

    public string $nuit = '';

    public string $morada = '';

    public string $email = '';

    public string $telefone = '';

    public string $notas = '';

    public bool $activo = true;

    public function updatedQ(): void
    {
        $this->resetPage();
    }

    public function novo(): void
    {
        $this->resetErrorBag();
        $this->reset(['editandoId', 'nome', 'nuit', 'morada', 'email', 'telefone', 'notas']);
        $this->activo = true;
        $this->aberto = true;
    }

    public function editar(int $id): void
    {
        $c = FatCliente::query()->findOrFail($id);
        $this->resetErrorBag();
        $this->editandoId = $c->id;
        $this->nome = $c->nome;
        $this->nuit = (string) $c->nuit;
        $this->morada = (string) $c->morada;
        $this->email = (string) $c->email;
        $this->telefone = (string) $c->telefone;
        $this->notas = (string) $c->notas;
        $this->activo = $c->activo;
        $this->aberto = true;
    }

    public function guardar(): void
    {
        $dados = $this->validate([
            'nome' => ['required', 'string', 'max:255'],
            'nuit' => ['nullable', 'string', 'max:30'],
            'morada' => ['nullable', 'string', 'max:1000'],
            'email' => ['nullable', 'email', 'max:255'],
            'telefone' => ['nullable', 'string', 'max:60'],
            'notas' => ['nullable', 'string', 'max:2000'],
        ], [], ['nuit' => 'NUIT']);

        if (! $this->editandoId && ! app(Limites::class)->pode('fat_clientes')) {
            $this->addError('nome', app(Limites::class)->motivo('fat_clientes'));

            return;
        }

        $cliente = $this->editandoId ? FatCliente::query()->findOrFail($this->editandoId) : new FatCliente;
        $cliente->fill(array_map(fn ($v) => is_string($v) ? (trim($v) ?: null) : $v, $dados) + ['activo' => $this->activo]);
        $cliente->nome = trim($this->nome);
        $cliente->save();

        $this->aberto = false;
        $this->dispatch('toast', title: 'Cliente guardado', body: $cliente->nome, tone: 'success');
    }

    /** Only a client that never had a document can be deleted; the others are switched off instead. */
    public function apagar(int $id): void
    {
        $cliente = FatCliente::query()->findOrFail($id);

        if ($cliente->documentos()->exists()) {
            $cliente->update(['activo' => false]);
            $this->dispatch('toast', title: 'Cliente desactivado', body: 'Tem documentos, por isso não é apagado: deixa só de aparecer para novos documentos.', tone: 'info');
        } else {
            $cliente->delete();
            $this->dispatch('toast', title: 'Cliente apagado', body: $cliente->nome, tone: 'success');
        }

        $this->aberto = false;
    }

    public function render()
    {
        $termo = trim($this->q);

        $clientes = FatCliente::query()
            ->when($termo !== '', fn (Builder $q) => $q->where(fn (Builder $w) => $w->where('nome', 'like', '%'.$termo.'%')->orWhere('nuit', 'like', '%'.$termo.'%')->orWhere('email', 'like', '%'.$termo.'%')))
            ->withCount(['documentos as n_faturas' => fn (Builder $q) => $q->where(['tipo' => FatDocumento::FATURA, 'estado' => FatDocumento::EMITIDO])])
            ->orderByDesc('activo')->orderBy('nome')
            ->paginate(20);

        // What each client on this page still owes, in meticais.
        $emAberto = FatDocumento::query()
            ->where(['tipo' => FatDocumento::FATURA, 'estado' => FatDocumento::EMITIDO])
            ->whereIn('fat_cliente_id', $clientes->pluck('id'))->whereColumn('liquidado', '<', 'total')->get()
            ->groupBy('fat_cliente_id')
            ->map(fn ($faturas) => $faturas->sum(fn (FatDocumento $f) => round($f->emAberto() * (float) $f->cambio, 2)));

        return view('livewire.fat.clientes', ['clientes' => $clientes, 'emAberto' => $emAberto, 'total' => FatCliente::query()->count()]);
    }
}
