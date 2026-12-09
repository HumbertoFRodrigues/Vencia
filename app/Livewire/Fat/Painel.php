<?php

namespace App\Livewire\Fat;

use App\Models\FatDocumento;
use App\Services\FatDocumentos;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * The home of an invoicing conta: this month's figures, the year month by
 * month, who owes what and for how long, and the latest documents. Every
 * amount is in meticais (each document's own exchange rate).
 */
#[Layout('layouts.app')]
#[Title('Painel')]
class Painel extends Component
{
    /** The year the charts show. 0 = the current one. */
    #[Url(as: 'ano', except: 0)]
    public int $ano = 0;

    public function anoActual(): int
    {
        $este = (int) Carbon::today()->year;

        return $this->ano >= 2000 && $this->ano <= $este ? $this->ano : $este;
    }

    public function mudarAno(int $passo): void
    {
        $novo = $this->anoActual() + ($passo < 0 ? -1 : 1);
        $este = (int) Carbon::today()->year;
        $this->ano = $novo >= $este ? 0 : max(2000, $novo);
    }

    public function irParaEsteAno(): void
    {
        $this->ano = 0;
    }

    /** Invoiced and received per month of the year, in meticais. */
    private function serie(int $ano): array
    {
        $porMes = fn (string $tipo): Collection => FatDocumento::query()
            ->where(['tipo' => $tipo, 'estado' => FatDocumento::EMITIDO])
            ->whereYear('data', $ano)
            ->get(['data', 'total_mzn'])
            ->groupBy(fn (FatDocumento $d) => (int) $d->data->month)
            ->map(fn (Collection $g) => round((float) $g->sum('total_mzn'), 2));

        $faturado = $porMes(FatDocumento::FATURA);
        $recebido = $porMes(FatDocumento::RECIBO);
        $hoje = Carbon::today();

        return array_map(function (int $m) use ($ano, $faturado, $recebido, $hoje): array {
            $mes = Carbon::create($ano, $m, 1);

            return [
                'mes' => $mes,
                'label' => ucfirst(rtrim($mes->locale('pt_PT')->translatedFormat('M'), '.')),
                'faturado' => (float) ($faturado[$m] ?? 0),
                'recebido' => (float) ($recebido[$m] ?? 0),
                'futuro' => $mes->gt($hoje),
            ];
        }, range(1, 12));
    }

    /** What is still owed, split by how late it is. */
    private function antiguidade(Collection $abertas): array
    {
        $hoje = Carbon::today();
        $faixas = [
            'prazo' => ['rotulo' => 'Dentro do prazo', 'valor' => 0.0, 'n' => 0, 'tom' => 'ok'],
            'd30' => ['rotulo' => 'Vencido até 30 dias', 'valor' => 0.0, 'n' => 0, 'tom' => 'aviso'],
            'd60' => ['rotulo' => 'Vencido 31 a 60 dias', 'valor' => 0.0, 'n' => 0, 'tom' => 'perigo'],
            'mais' => ['rotulo' => 'Vencido há mais de 60 dias', 'valor' => 0.0, 'n' => 0, 'tom' => 'perigo'],
        ];

        foreach ($abertas as $f) {
            $dias = $f->vencimento && $f->vencimento->lt($hoje) ? (int) $f->vencimento->diffInDays($hoje) : 0;
            $chave = match (true) {
                $dias <= 0 => 'prazo',
                $dias <= 30 => 'd30',
                $dias <= 60 => 'd60',
                default => 'mais',
            };
            $faixas[$chave]['valor'] += round($f->emAberto() * (float) $f->cambio, 2);
            $faixas[$chave]['n']++;
        }

        return $faixas;
    }

    public function render()
    {
        $ano = $this->anoActual();
        $mes = [Carbon::today()->startOfMonth(), Carbon::today()->endOfMonth()];
        $emitidas = fn () => FatDocumento::query()->where(['tipo' => FatDocumento::FATURA, 'estado' => FatDocumento::EMITIDO]);

        $abertas = $emitidas()->whereColumn('liquidado', '<', 'total')->get();
        $serie = $this->serie($ano);

        $clientes = $emitidas()->whereYear('data', $ano)->get(['cliente_nome', 'total_mzn'])
            ->groupBy('cliente_nome')
            ->map(fn (Collection $g, string $nome) => ['nome' => $nome, 'valor' => round((float) $g->sum('total_mzn'), 2), 'n' => $g->count()])
            ->sortByDesc('valor')->values();

        return view('livewire.fat.painel', [
            'faturadoMes' => (float) $emitidas()->whereBetween('data', $mes)->sum('total_mzn'),
            'recebidoMes' => (float) FatDocumento::query()->where(['tipo' => FatDocumento::RECIBO, 'estado' => FatDocumento::EMITIDO])->whereBetween('data', $mes)->sum('total_mzn'),
            'porReceber' => $abertas->sum(fn (FatDocumento $f) => round($f->emAberto() * (float) $f->cambio, 2)),
            'vencidas' => $abertas->filter(fn (FatDocumento $f) => $f->situacao() === 'vencido')->count(),
            'nAbertas' => $abertas->count(),
            'rascunhos' => FatDocumento::query()->where('estado', FatDocumento::RASCUNHO)->count(),
            'recentes' => FatDocumento::query()->latest('updated_at')->limit(8)->get(),
            'faltaConfigurar' => blank(FatDocumentos::config()['nuit']),
            'anoVisto' => $ano,
            'esteAno' => $ano === (int) Carbon::today()->year,
            'serie' => $serie,
            'maxSerie' => max(1.0, ...array_map(fn (array $m) => max($m['faturado'], $m['recebido']), $serie)),
            'faturadoAno' => array_sum(array_column($serie, 'faturado')),
            'recebidoAno' => array_sum(array_column($serie, 'recebido')),
            'topClientes' => $clientes->take(5),
            'totalClientes' => (float) $clientes->sum('valor'),
            'antiguidade' => $this->antiguidade($abertas),
        ]);
    }
}
