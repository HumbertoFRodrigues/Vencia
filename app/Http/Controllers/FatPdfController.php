<?php

namespace App\Http\Controllers;

use App\Models\FatCliente;
use App\Models\FatDocumento;
use App\Services\FatPdf;
use Illuminate\Http\Request;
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

    private function pdf(string $bytes, string $nome, Request $request): Response
    {
        return response($bytes, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => ($request->boolean('descarregar') ? 'attachment' : 'inline').'; filename="'.$nome.'"',
        ]);
    }
}
