<?php

namespace App\Livewire\Fat;

use App\Models\FatArtigo;
use App\Services\FatDocumentos;
use App\Services\FatPdf;
use App\Support\Valor;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/** The catalogue of an invoicing conta: services (or products) picked on a document line. */
#[Layout('layouts.app')]
#[Title('Serviços')]
class Artigos extends Component
{
    use WithPagination;

    #[Url]
    public string $q = '';

    public bool $aberto = false;

    #[Locked]
    public ?int $editandoId = null;

    public string $codigo = '';

    public string $descricao = '';

    public string $unidade = 'UN';

    public string $preco = '';

    public string $taxaIva = '16';

    public bool $activo = true;

    public function updatedQ(): void
    {
        $this->resetPage();
    }

    public function novo(): void
    {
        $this->resetErrorBag();
        $this->reset(['editandoId', 'codigo', 'descricao', 'preco']);
        $this->unidade = 'UN';
        $this->taxaIva = (string) FatDocumentos::config()['taxa_iva'];
        $this->activo = true;
        $this->aberto = true;
    }

    public function editar(int $id): void
    {
        $a = FatArtigo::query()->findOrFail($id);
        $this->resetErrorBag();
        $this->editandoId = $a->id;
        $this->codigo = (string) $a->codigo;
        $this->descricao = $a->descricao;
        $this->unidade = $a->unidade;
        $this->preco = rtrim(rtrim((string) $a->preco, '0'), '.');
        $this->taxaIva = rtrim(rtrim((string) $a->taxa_iva, '0'), '.');
        $this->activo = $a->activo;
        $this->aberto = true;
    }

    public function guardar(): void
    {
        $this->preco = Valor::normalizar($this->preco);
        $this->taxaIva = Valor::normalizar($this->taxaIva);

        $this->validate([
            'codigo' => ['nullable', 'string', 'max:40'],
            'descricao' => ['required', 'string', 'max:500'],
            'unidade' => ['required', 'string', 'max:10'],
            'preco' => ['required', 'numeric', 'min:0', 'max:999999999'],
            'taxaIva' => ['required', 'numeric', 'min:0', 'max:100'],
        ], [], ['codigo' => 'código', 'descricao' => 'descrição', 'preco' => 'preço', 'taxaIva' => 'IVA']);

        $artigo = $this->editandoId ? FatArtigo::query()->findOrFail($this->editandoId) : new FatArtigo;
        $artigo->fill([
            'codigo' => trim($this->codigo) ?: null,
            'descricao' => trim($this->descricao),
            'unidade' => trim($this->unidade),
            'preco' => (float) $this->preco,
            'taxa_iva' => (float) $this->taxaIva,
            'activo' => $this->activo,
        ])->save();

        $this->aberto = false;
        $this->dispatch('toast', title: 'Serviço guardado', body: $artigo->descricao, tone: 'success');
    }

    /** Documents keep their own copy of each line, so deleting from the catalogue changes nothing already issued. */
    public function apagar(int $id): void
    {
        $artigo = FatArtigo::query()->findOrFail($id);
        $artigo->delete();
        $this->aberto = false;
        $this->dispatch('toast', title: 'Serviço apagado', body: 'Os documentos já emitidos não mudam.', tone: 'success');
    }

    public function render()
    {
        $termo = trim($this->q);

        return view('livewire.fat.artigos', [
            'artigos' => FatArtigo::query()
                ->when($termo !== '', fn (Builder $q) => $q->where(fn (Builder $w) => $w->where('descricao', 'like', '%'.$termo.'%')->orWhere('codigo', 'like', '%'.$termo.'%')))
                ->orderByDesc('activo')->orderBy('codigo')->orderBy('descricao')
                ->paginate(25),
            'total' => FatArtigo::query()->count(),
            'moeda' => FatPdf::moeda(FatDocumentos::config()['moeda']),
        ]);
    }
}
