<?php

namespace App\Livewire\Fat;

use App\Models\FatDocumento;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/** The list of one type of document (invoices, pro formas or receipts; the route says which). */
#[Layout('layouts.app')]
class Documentos extends Component
{
    use WithPagination;

    #[Locked]
    public string $tipo = FatDocumento::FATURA;

    #[Url]
    public string $tab = 'todos';

    #[Url]
    public string $q = '';

    public function mount(string $tipo = FatDocumento::FATURA): void
    {
        abort_unless(isset(FatDocumento::TIPOS[$tipo]), 404);
        $this->tipo = $tipo;
    }

    public function setTab(string $tab): void
    {
        $this->tab = in_array($tab, ['todos', 'rascunho', 'aberto', 'emitido', 'anulado', 'sem_bordero'], true) ? $tab : 'todos';
        $this->resetPage();
    }

    public function updatedQ(): void
    {
        $this->resetPage();
    }

    private function base(): Builder
    {
        return FatDocumento::query()->where('tipo', $this->tipo);
    }

    public function render()
    {
        $termo = trim($this->q);

        $lista = $this->base()
            ->when($this->tab === 'rascunho', fn (Builder $q) => $q->where('estado', FatDocumento::RASCUNHO))
            ->when($this->tab === 'emitido', fn (Builder $q) => $q->where('estado', FatDocumento::EMITIDO))
            ->when($this->tab === 'anulado', fn (Builder $q) => $q->where('estado', FatDocumento::ANULADO))
            ->when($this->tab === 'sem_bordero', fn (Builder $q) => $q->where('estado', FatDocumento::EMITIDO)->whereNull('comprovativo_path'))
            ->when($this->tab === 'aberto', fn (Builder $q) => $q->where('estado', FatDocumento::EMITIDO)->whereColumn('liquidado', '<', 'total'))
            ->when($termo !== '', fn (Builder $q) => $q->where(function (Builder $w) use ($termo): void {
                $w->where('cliente_nome', 'like', '%'.$termo.'%')
                    ->orWhere('cliente_nuit', 'like', '%'.$termo.'%')
                    ->orWhere('requisicao', 'like', '%'.$termo.'%');
                if (ctype_digit($termo)) {
                    $w->orWhere('numero', (int) $termo);
                }
            }))
            // Drafts first (they still need work), then the newest numbers.
            ->orderByRaw('numero is null desc')->orderByDesc('serie')->orderByDesc('numero')->orderByDesc('id')
            ->paginate(20);

        return view('livewire.fat.documentos', [
            'lista' => $lista,
            'contagens' => [
                'todos' => $this->base()->count(),
                'rascunho' => $this->base()->where('estado', FatDocumento::RASCUNHO)->count(),
                'aberto' => $this->base()->where('estado', FatDocumento::EMITIDO)->whereColumn('liquidado', '<', 'total')->count(),
                'anulado' => $this->base()->where('estado', FatDocumento::ANULADO)->count(),
                'sem_bordero' => $this->base()->where('estado', FatDocumento::EMITIDO)->whereNull('comprovativo_path')->count(),
            ],
        ])->title(FatDocumento::TIPOS[$this->tipo][1]);
    }
}
