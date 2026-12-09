<?php

namespace App\Livewire\Fat;

use App\Models\FatDocumento;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

/** Who owes what: every issued invoice not yet fully received, per client, with totals in meticais. */
#[Layout('layouts.app')]
#[Title('Por receber')]
class EmAberto extends Component
{
    public function render()
    {
        $faturas = FatDocumento::query()
            ->where(['tipo' => FatDocumento::FATURA, 'estado' => FatDocumento::EMITIDO])
            ->whereColumn('liquidado', '<', 'total')
            ->orderBy('cliente_nome')->orderBy('data')->orderBy('numero')
            ->get();

        $emMt = fn (FatDocumento $f) => round($f->emAberto() * (float) $f->cambio, 2);

        return view('livewire.fat.em-aberto', [
            'grupos' => $faturas->groupBy('fat_cliente_id')->map(fn ($lista) => [
                'cliente' => $lista->first()->cliente_nome,
                'clienteId' => $lista->first()->fat_cliente_id,
                'faturas' => $lista,
                'total' => $lista->sum($emMt),
                'vencido' => $lista->filter(fn (FatDocumento $f) => $f->situacao() === 'vencido')->sum($emMt),
            ])->sortByDesc('total')->values(),
            'total' => $faturas->sum($emMt),
            'vencido' => $faturas->filter(fn (FatDocumento $f) => $f->situacao() === 'vencido')->sum($emMt),
            'nFaturas' => $faturas->count(),
        ]);
    }
}
