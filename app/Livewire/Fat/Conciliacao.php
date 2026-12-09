<?php

namespace App\Livewire\Fat;

use App\Models\FatCliente;
use App\Models\FatDocumento;
use App\Services\FatPdf;
use App\Support\Csv;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Paid against unpaid: every issued invoice of a period with what was
 * invoiced, what receipts already settled and what is still open, plus the
 * receipts behind each one and whether their bank slip (borderô) is on file.
 */
#[Layout('layouts.app')]
#[Title('Conciliação')]
class Conciliacao extends Component
{
    use WithPagination;

    public const MESES = [1 => 'Janeiro', 'Fevereiro', 'Março', 'Abril', 'Maio', 'Junho', 'Julho', 'Agosto', 'Setembro', 'Outubro', 'Novembro', 'Dezembro'];

    #[Url]
    public string $ano = '';

    #[Url]
    public string $mes = '';

    #[Url]
    public string $cliente = '';

    #[Url]
    public string $tab = 'todas';

    public function mount(): void
    {
        if ($this->ano === '') {
            $this->ano = (string) Carbon::today()->year;
        }
    }

    public function setTab(string $tab): void
    {
        $this->tab = in_array($tab, ['todas', 'abertas', 'parciais', 'vencidas', 'pagas'], true) ? $tab : 'todas';
        $this->resetPage();
    }

    public function updated(string $propriedade): void
    {
        if (in_array($propriedade, ['ano', 'mes', 'cliente'], true)) {
            $this->resetPage();
        }
    }

    /** The issued invoices of the chosen period and client, oldest first, with their receipts. */
    private function faturas(): Collection
    {
        return self::faturasDe($this->ano, $this->mes, $this->cliente);
    }

    /** Shared with the PDF (FatPdfController::conciliacao), so the paper always shows what the screen shows. */
    public static function faturasDe(string $ano, string $mes, string $cliente): Collection
    {
        return FatDocumento::query()
            ->where(['tipo' => FatDocumento::FATURA, 'estado' => FatDocumento::EMITIDO])
            ->when(ctype_digit($ano), fn ($q) => $q->whereYear('data', (int) $ano))
            ->when(ctype_digit($mes) && isset(self::MESES[(int) $mes]), fn ($q) => $q->whereMonth('data', (int) $mes))
            ->when(ctype_digit($cliente), fn ($q) => $q->where('fat_cliente_id', (int) $cliente))
            ->with(['recebimentos.recibo'])
            ->orderBy('data')->orderBy('numero')
            ->get();
    }

    public static function daAba(Collection $faturas, string $tab): Collection
    {
        return match ($tab) {
            'abertas' => $faturas->filter(fn (FatDocumento $f) => $f->emAberto() > 0),
            'parciais' => $faturas->filter(fn (FatDocumento $f) => $f->situacao() === 'parcial'),
            'vencidas' => $faturas->filter(fn (FatDocumento $f) => $f->emAberto() > 0 && $f->vencimento && $f->vencimento->lt(Carbon::today())),
            'pagas' => $faturas->filter(fn (FatDocumento $f) => $f->situacao() === 'pago'),
            default => $faturas,
        };
    }

    /** The receipts that really count for an invoice (a cancelled receipt gave its amount back). */
    public static function recibosDe(FatDocumento $fatura): Collection
    {
        return $fatura->recebimentos->filter(fn ($l) => $l->recibo?->emitido())->values();
    }

    public function exportar(): StreamedResponse
    {
        $linhas = self::daAba($this->faturas(), $this->tab)->map(fn (FatDocumento $f) => [
            $f->referencia(),
            $f->data->format('d/m/Y'),
            $f->vencimento?->format('d/m/Y') ?? '',
            $f->cliente_nome,
            (string) $f->cliente_nuit,
            FatPdf::moeda($f->moeda),
            number_format((float) $f->total, 2, ',', ''),
            number_format((float) $f->liquidado, 2, ',', ''),
            number_format($f->emAberto(), 2, ',', ''),
            number_format(round($f->emAberto() * (float) $f->cambio, 2), 2, ',', ''),
            FatDocumento::SITUACOES[$f->situacao()][0],
            self::recibosDe($f)->map(fn ($l) => $l->recibo->referencia().($l->recibo->temComprovativo() ? '' : ' (sem borderô)'))->implode(', '),
        ]);

        return Csv::download('conciliacao_'.Carbon::now()->format('Y-m-d_His').'.csv', [
            'Fatura', 'Data', 'Vencimento', 'Cliente', 'NUIT', 'Moeda', 'Total', 'Recebido', 'Falta', 'Falta (MT)', 'Situação', 'Recibos',
        ], $linhas);
    }

    public function render()
    {
        $faturas = $this->faturas();
        $emMt = fn (FatDocumento $f, float $valor) => round($valor * (float) $f->cambio, 2);
        $lista = self::daAba($faturas, $this->tab)->values();
        $porPagina = 25;

        return view('livewire.fat.conciliacao', [
            'lista' => new LengthAwarePaginator($lista->forPage($this->getPage(), $porPagina), $lista->count(), $porPagina, $this->getPage()),
            'contagens' => collect(['todas', 'abertas', 'parciais', 'vencidas', 'pagas'])->mapWithKeys(fn ($t) => [$t => self::daAba($faturas, $t)->count()])->all(),
            'faturado' => $faturas->sum(fn (FatDocumento $f) => (float) $f->total_mzn),
            // The money that actually came in: each receipt's amount at the receipt's own rate.
            'recebido' => $faturas->sum(fn (FatDocumento $f) => self::recibosDe($f)->sum(fn ($l) => round((float) $l->valor * (float) $l->recibo->cambio, 2))),
            'emFalta' => $faturas->sum(fn (FatDocumento $f) => $emMt($f, $f->emAberto())),
            'semBordero' => FatDocumento::query()->where(['tipo' => FatDocumento::RECIBO, 'estado' => FatDocumento::EMITIDO])->whereNull('comprovativo_path')->count(),
            'anos' => FatDocumento::query()->where('tipo', FatDocumento::FATURA)->whereNotNull('serie')->distinct()->orderByDesc('serie')->pluck('serie')
                ->push((int) Carbon::today()->year)->unique()->sortDesc()->values(),
            'clientes' => FatCliente::query()->orderBy('nome')->get(['id', 'nome']),
            'urlPdf' => route('fat.conciliacao.pdf', array_filter(['ano' => $this->ano, 'mes' => $this->mes, 'cliente' => $this->cliente, 'tab' => $this->tab === 'todas' ? '' : $this->tab])),
        ]);
    }
}
