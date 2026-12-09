<?php

namespace App\Livewire\Fat;

use App\Models\FatDocumento;
use App\Services\FatDocumentos;
use Illuminate\Support\Carbon;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

/** The home of an invoicing conta: this month's figures in meticais, what is owed, and the latest documents. */
#[Layout('layouts.app')]
#[Title('Painel')]
class Painel extends Component
{
    public function render()
    {
        $mes = [Carbon::today()->startOfMonth(), Carbon::today()->endOfMonth()];
        $emitidas = fn () => FatDocumento::query()->where(['tipo' => FatDocumento::FATURA, 'estado' => FatDocumento::EMITIDO]);

        $abertas = $emitidas()->whereColumn('liquidado', '<', 'total')->get();

        return view('livewire.fat.painel', [
            'faturadoMes' => (float) $emitidas()->whereBetween('data', $mes)->sum('total_mzn'),
            'recebidoMes' => (float) FatDocumento::query()->where(['tipo' => FatDocumento::RECIBO, 'estado' => FatDocumento::EMITIDO])->whereBetween('data', $mes)->sum('total_mzn'),
            'porReceber' => $abertas->sum(fn (FatDocumento $f) => round($f->emAberto() * (float) $f->cambio, 2)),
            'vencidas' => $abertas->filter(fn (FatDocumento $f) => $f->situacao() === 'vencido')->count(),
            'nAbertas' => $abertas->count(),
            'rascunhos' => FatDocumento::query()->where('estado', FatDocumento::RASCUNHO)->count(),
            'recentes' => FatDocumento::query()->latest('updated_at')->limit(8)->get(),
            'faltaConfigurar' => blank(FatDocumentos::config()['nuit']),
        ]);
    }
}
