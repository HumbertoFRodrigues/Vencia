<?php

namespace App\Livewire\Admin;

use App\Models\ActividadeAdmin;
use App\Models\Conta;
use App\Models\Plano;
use App\Services\FatArranque;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;
use RuntimeException;

/** Every conta on the platform, with search and a plan filter. */
#[Layout('layouts.app')]
#[Title('Contas')]
class Contas extends Component
{
    use WithPagination;

    #[Url]
    public string $q = '';

    #[Url]
    public string $plano = '';

    public bool $novaAberta = false;

    public string $novaEmpresa = '';

    public string $novaEmail = '';

    public string $novaNome = '';

    /** Optional first password for a new owner; blank = a generated one. */
    public string $novaPassword = '';

    /** Optional starter pack, pasted as JSON (FatArranque::chaves()). */
    public string $novaPacote = '';

    /** Shown once, right after creating: the new owner's login. */
    public ?array $criada = null;

    public function updated(string $propriedade): void
    {
        if (in_array($propriedade, ['q', 'plano'], true)) {
            $this->resetPage();
        }
    }

    public function abrirNova(): void
    {
        $this->resetErrorBag();
        $this->reset(['novaEmpresa', 'novaEmail', 'novaNome', 'novaPassword', 'novaPacote', 'criada']);
        $this->novaAberta = true;
    }

    /** An invoicing conta and its owner, ready to use (App\Services\FatArranque). */
    public function criarFaturacao(): void
    {
        Gate::authorize('super-admin');
        $this->resetErrorBag();

        $dados = $this->validate([
            'novaEmpresa' => ['required', 'string', 'max:120'],
            'novaEmail' => ['required', 'email', 'max:255'],
            'novaNome' => ['nullable', 'string', 'max:120'],
            'novaPassword' => ['nullable', 'string', 'min:8', 'max:100'],
            'novaPacote' => ['nullable', 'string', 'max:4000000'],
        ], [], ['novaEmpresa' => 'nome da empresa', 'novaEmail' => 'email do dono', 'novaNome' => 'nome do dono', 'novaPassword' => 'palavra-passe', 'novaPacote' => 'pacote de arranque']);

        $pacote = [];
        if (trim($this->novaPacote) !== '') {
            $pacote = json_decode($this->novaPacote, true);
            if (! is_array($pacote)) {
                $this->addError('novaPacote', 'O pacote de arranque não é JSON válido.');

                return;
            }
        }

        try {
            $r = app(FatArranque::class)->criar(trim($dados['novaEmpresa']), mb_strtolower(trim($dados['novaEmail'])), trim((string) $dados['novaNome']), $pacote, $dados['novaPassword'] ?: null);
        } catch (QueryException) {
            $this->addError('novaEmpresa', 'Falta actualizar a base de dados: Visão geral → Estado do sistema → "Actualizar a base de dados".');

            return;
        } catch (RuntimeException $e) {
            $this->addError('novaPacote', $e->getMessage());

            return;
        }

        ActividadeAdmin::registar('conta.criada_faturacao', 'conta:'.$r['conta']->id, $r['conta']->nome.' para '.$r['user']->email);
        $this->novaPacote = $this->novaPassword = '';
        $this->criada = ['conta' => $r['conta']->nome, 'contaId' => $r['conta']->id, 'email' => $r['user']->email, 'password' => $r['password']];
        unset($this->contas);
    }

    #[Computed]
    public function contas()
    {
        return Conta::query()
            ->with('plano')
            ->withCount(['membros', 'clientes', 'servicos'])
            ->when($this->q !== '', fn ($q) => $q->where(fn ($w) => $w->where('nome', 'like', '%'.$this->q.'%')
                ->orWhereHas('membros', fn ($m) => $m->where('email', 'like', '%'.$this->q.'%'))))
            ->when($this->plano !== '', fn ($q) => $q->where('plano_id', (int) $this->plano))
            ->latest('id')
            ->paginate(20);
    }

    public function render()
    {
        return view('livewire.admin.contas', ['planos' => Plano::query()->orderBy('ordem')->get()]);
    }
}
