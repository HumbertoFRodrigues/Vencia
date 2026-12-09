<?php

namespace App\Http\Controllers;

use App\Livewire\Fat\Conciliacao;
use App\Models\FatCliente;
use App\Models\FatDocumento;
use App\Services\FatPdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * The PDFs of an invoicing conta, opened in the browser (to print or save).
 * The models are bound through the conta scope, so another conta's document
 * is simply not found.
 */
class FatPdfController extends Controller
{
    public function documento(Request $request, FatDocumento $documento): Response
    {
        $via = (string) $request->query('via', 'original');

        return $this->pdf(app(FatPdf::class)->documento($documento, $via), FatPdf::nomeFicheiro($documento), $request);
    }

    public function extrato(Request $request, FatCliente $cliente): Response
    {
        return $this->pdf(app(FatPdf::class)->extrato($cliente), 'extrato-'.Str::slug($cliente->nome).'.pdf', $request);
    }

    /** What Conciliação shows (same year, month, client and tab), on paper. */
    public function conciliacao(Request $request): Response
    {
        [$ano, $mes, $cliente, $tab] = [(string) $request->query('ano'), (string) $request->query('mes'), (string) $request->query('cliente'), (string) $request->query('tab', 'todas')];
        $abas = ['todas' => 'todas as faturas', 'abertas' => 'por receber', 'parciais' => 'parcialmente pagas', 'vencidas' => 'vencidas', 'pagas' => 'pagas'];
        $tab = isset($abas[$tab]) ? $tab : 'todas';

        $filtro = implode(' · ', array_filter([
            ctype_digit($mes) && isset(Conciliacao::MESES[(int) $mes]) ? Conciliacao::MESES[(int) $mes] : null,
            ctype_digit($ano) ? 'Ano '.$ano : 'Todos os anos',
            ctype_digit($cliente) ? FatCliente::query()->find((int) $cliente)?->nome : null,
            ucfirst($abas[$tab]),
        ]));

        return $this->pdf(app(FatPdf::class)->conciliacao(Conciliacao::daAba(Conciliacao::faturasDe($ano, $mes, $cliente), $tab)->values(), $filtro), 'conciliacao-'.now()->format('Y-m-d').'.pdf', $request);
    }

    public function porReceber(Request $request): Response
    {
        return $this->pdf(app(FatPdf::class)->porReceber(), 'por-receber-'.now()->format('Y-m-d').'.pdf', $request);
    }

    /** The document as a web page (same template as the PDF), shown inside the preview dialog. */
    public function previa(Request $request, FatDocumento $documento): Response
    {
        return response(app(FatPdf::class)->html($documento, (string) $request->query('via', 'original')), 200, [
            'Content-Type' => 'text/html; charset=UTF-8',
            'Cache-Control' => 'no-store',
        ]);
    }

    /** The bank slip kept with a receipt: opened in the browser, or 404 when there is none. */
    public function comprovativo(FatDocumento $documento): Response
    {
        abort_unless($documento->temComprovativo() && Storage::disk('local')->exists($documento->comprovativo_path), 404);

        return response()->file(Storage::disk('local')->path($documento->comprovativo_path), [
            'Content-Disposition' => 'inline; filename="'.str_replace('"', '', (string) $documento->comprovativo_nome).'"',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    private function pdf(string $bytes, string $nome, Request $request): Response
    {
        return response($bytes, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => ($request->boolean('descarregar') ? 'attachment' : 'inline').'; filename="'.$nome.'"',
        ]);
    }
}
