<?php

namespace App\Services;

use App\Models\Configuracao;
use App\Models\FatCliente;
use App\Models\FatDocumento;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;

/**
 * The PDFs of an invoicing conta: invoice / pro forma, receipt and the
 * client's statement of open invoices. Wording follows the conta's document
 * language (FatDocumentos::config()['idioma']), numbers follow it too.
 */
class FatPdf
{
    public const VIAS = ['original', 'duplicado', 'triplicado'];

    /** Every text printed on a document, per language. */
    public const TEXTOS = [
        'en' => [
            'FA' => 'INVOICE', 'PF' => 'PRO FORMA INVOICE', 'RC' => 'RECEIPT', 'n' => 'No.',
            'original' => 'Original', 'duplicado' => 'Duplicate', 'triplicado' => 'Triplicate',
            'rascunho' => 'DRAFT', 'anulado' => 'CANCELLED', 'motivo_anulacao' => 'Cancelled on :data. Reason: :motivo',
            'saudacao' => 'Dear Sir(s)/Madam(s),', 'nuit' => 'NUIT', 'v_nuit' => 'Your Tax ID', 'requisicao' => 'Request',
            'moeda' => 'Currency', 'cambio' => 'Exch. Rate', 'data' => 'Date', 'vencimento' => 'Due Date', 'condicao' => 'Payment Term',
            'item' => 'Item', 'descricao' => 'Description', 'qtd' => 'Qty.', 'un' => 'Un', 'preco' => 'Unit Price', 'desc' => 'Disc. %', 'iva' => 'IVA %', 'valor' => 'Value',
            'impostos' => 'Summary Chart of Taxes', 'taxa' => 'Tax', 'incidencia' => 'Taxable Amount', 'total_imposto' => 'Tax Total', 'isencao' => 'Exemption Reason',
            'mercadoria' => 'Goods/Services', 'descontos' => 'Commercial Discounts', 'iva_total' => 'IVA', 'total' => 'Total',
            'banco' => 'Bank details', 'processado' => 'Document processed by computer', 'pagina' => 'Page {PAGE_NUM}/{PAGE_COUNT}',
            'recebemos' => 'We received the amount of', 'meio' => 'Payment method', 'referencia' => 'Reference',
            'para_pagamento' => 'In payment of the following document(s):', 'doc' => 'Document', 'valor_doc' => 'Document Value', 'recebido' => 'Received', 'aberto' => 'Open',
            'total_recebido' => 'Total Received', 'cumprimentos' => 'Yours faithfully,',
            'extrato' => 'STATEMENT OF OPEN ITEMS', 'extrato_ate' => 'Open items until :data', 'valores_em' => 'Values in MT', 'valor_total' => 'Total Value', 'valor_aberto' => 'Outstanding',
            'totais' => 'Totals', 'sem_abertos' => 'No open items.', 'origem' => 'Ref. pro forma',
            'meios' => ['Transferência bancária' => 'Bank transfer', 'Depósito' => 'Bank deposit', 'Numerário' => 'Cash', 'Outro' => 'Other'],
        ],
        'pt' => [
            'FA' => 'FATURA', 'PF' => 'FATURA PRO FORMA', 'RC' => 'RECIBO', 'n' => 'N.º',
            'original' => 'Original', 'duplicado' => 'Duplicado', 'triplicado' => 'Triplicado',
            'rascunho' => 'RASCUNHO', 'anulado' => 'ANULADO', 'motivo_anulacao' => 'Anulado a :data. Motivo: :motivo',
            'saudacao' => 'Exmo.(s) Sr.(s),', 'nuit' => 'NUIT', 'v_nuit' => 'V/ NUIT', 'requisicao' => 'Requisição',
            'moeda' => 'Moeda', 'cambio' => 'Câmbio', 'data' => 'Data', 'vencimento' => 'Vencimento', 'condicao' => 'Condição de pagamento',
            'item' => 'Artigo', 'descricao' => 'Descrição', 'qtd' => 'Qtd.', 'un' => 'Un', 'preco' => 'Preço unit.', 'desc' => 'Desc. %', 'iva' => 'IVA %', 'valor' => 'Valor',
            'impostos' => 'Quadro resumo de impostos', 'taxa' => 'Taxa', 'incidencia' => 'Incidência', 'total_imposto' => 'Total', 'isencao' => 'Motivo de isenção',
            'mercadoria' => 'Mercadoria/Serviços', 'descontos' => 'Descontos comerciais', 'iva_total' => 'IVA', 'total' => 'Total',
            'banco' => 'Dados bancários', 'processado' => 'Documento processado por computador', 'pagina' => 'Página {PAGE_NUM}/{PAGE_COUNT}',
            'recebemos' => 'Recebemos a quantia de', 'meio' => 'Meio de pagamento', 'referencia' => 'Referência',
            'para_pagamento' => 'Para pagamento do(s) seguinte(s) documento(s):', 'doc' => 'Documento', 'valor_doc' => 'Valor do documento', 'recebido' => 'Recebido', 'aberto' => 'Em aberto',
            'total_recebido' => 'Total recebido', 'cumprimentos' => 'Com os melhores cumprimentos,',
            'extrato' => 'EXTRATO DE VALORES EM ABERTO', 'extrato_ate' => 'Valores em aberto até :data', 'valores_em' => 'Valores em MT', 'valor_total' => 'Valor total', 'valor_aberto' => 'Em aberto',
            'totais' => 'Totais', 'sem_abertos' => 'Sem valores em aberto.', 'origem' => 'Ref. pro forma',
            'meios' => [],
        ],
    ];

    /** MZN is printed as "MT", like on the documents businesses here already use. */
    public static function moeda(string $codigo): string
    {
        return $codigo === 'MZN' ? 'MT' : $codigo;
    }

    public static function nomeFicheiro(FatDocumento $doc): string
    {
        return $doc->numero
            ? strtolower($doc->tipo).'-'.$doc->numero.'-'.$doc->serie.'.pdf'
            : 'rascunho-'.strtolower($doc->tipo).'-'.$doc->id.'.pdf';
    }

    /** An invoice, pro forma or receipt as PDF bytes. $via marks the copy (original, duplicado, triplicado). */
    public function documento(FatDocumento $doc, string $via = 'original'): string
    {
        $via = in_array($via, self::VIAS, true) ? $via : 'original';
        $dados = $this->base() + ['doc' => $doc, 'via' => $via];

        if ($doc->tipo === FatDocumento::RECIBO) {
            return $this->render('pdf.fat.recibo', $dados + ['liquidacoes' => $doc->liquidacoes()->with('fatura')->get()]);
        }

        $linhas = $doc->linhas()->get();

        return $this->render('pdf.fat.documento', $dados + [
            'linhas' => $linhas,
            'calculo' => FatDocumentos::calcular($linhas->map->toArray()->all()),
            'origem' => $doc->origem_id ? FatDocumento::query()->find($doc->origem_id) : null,
        ]);
    }

    /**
     * The document as an HTML page, from the very same template as the PDF:
     * what the preview shows on screen (also on phones, which do not display
     * a PDF inside a page).
     */
    public function html(FatDocumento $doc, string $via = 'original'): string
    {
        $via = in_array($via, self::VIAS, true) ? $via : 'original';
        $dados = ['previa' => true] + $this->base() + ['doc' => $doc, 'via' => $via];

        if ($doc->tipo === FatDocumento::RECIBO) {
            return view('pdf.fat.recibo', $dados + ['liquidacoes' => $doc->liquidacoes()->with('fatura')->get()])->render();
        }

        $linhas = $doc->linhas()->get();

        return view('pdf.fat.documento', $dados + [
            'linhas' => $linhas,
            'calculo' => FatDocumentos::calcular($linhas->map->toArray()->all()),
            'origem' => $doc->origem_id ? FatDocumento::query()->find($doc->origem_id) : null,
        ])->render();
    }

    /**
     * The subject, title, message and summary proposed when a document is
     * emailed to the client, in the conta's document language.
     *
     * @return array{assunto: string, titulo: string, mensagem: string, resumo: array<string, string>}
     */
    public function textosDoEmail(FatDocumento $doc): array
    {
        $base = $this->base();
        $t = $base['t'];
        $en = $base['idioma'] === 'en';
        $empresa = (string) ($base['empresa']['nome'] ?? config('app.name'));
        $nome = ucfirst(mb_strtolower($t[$doc->tipo]));
        $numero = $t['n'].' '.$doc->numero.'/'.$doc->serie;
        $valor = FatDocumentos::numero($doc->total, $base['idioma']).' '.self::moeda($doc->moeda);

        $frase = match (true) {
            $doc->tipo === FatDocumento::RECIBO && $en => "Please find attached our receipt {$numero}, for the amount of {$valor}. Thank you for your payment.",
            $doc->tipo === FatDocumento::RECIBO => "Segue em anexo o nosso recibo {$numero}, no valor de {$valor}. Obrigado pelo pagamento.",
            $en => 'Please find attached our '.mb_strtolower($t[$doc->tipo])." {$numero}, in the amount of {$valor}.",
            default => 'Segue em anexo a nossa '.mb_strtolower($t[$doc->tipo])." {$numero}, no valor de {$valor}.",
        };

        return [
            'assunto' => "{$nome} {$numero} — {$empresa}",
            'titulo' => $nome,
            'mensagem' => $t['saudacao']."\n\n".$frase."\n\n".$t['cumprimentos']."\n".$empresa,
            'resumo' => array_filter([
                $nome => $doc->numero.'/'.$doc->serie,
                $t['data'] => $doc->data->format('Y-m-d'),
                $t['vencimento'] => $doc->tipo === FatDocumento::FATURA ? (string) $doc->vencimento?->format('Y-m-d') : '',
                $t['total'] => $valor,
            ]),
        ];
    }

    /** A client's open invoices on $ate (today by default), with totals in meticais. */
    public function extrato(FatCliente $cliente, ?Carbon $ate = null): string
    {
        $ate ??= Carbon::today();
        $faturas = FatDocumento::query()
            ->where(['tipo' => FatDocumento::FATURA, 'estado' => FatDocumento::EMITIDO, 'fat_cliente_id' => $cliente->id])
            ->whereDate('data', '<=', $ate)->whereColumn('liquidado', '<', 'total')
            ->orderBy('data')->orderBy('numero')->get();

        return $this->render('pdf.fat.extrato', $this->base() + ['cliente' => $cliente, 'faturas' => $faturas, 'ate' => $ate]);
    }

    /**
     * Paid against unpaid as a PDF: the invoices on screen in Conciliação, with what was received and what is missing.
     *
     * @param  Collection<int, FatDocumento>  $faturas  with recebimentos.recibo loaded
     */
    public function conciliacao(Collection $faturas, string $filtro): string
    {
        $n = fn ($v) => FatDocumentos::numero($v, 'pt');
        $recibos = fn (FatDocumento $f) => $f->recebimentos->filter(fn ($l) => $l->recibo?->emitido());
        $recebidoMt = fn (FatDocumento $f) => $recibos($f)->sum(fn ($l) => round((float) $l->valor * (float) $l->recibo->cambio, 2));
        $faltaMt = fn (FatDocumento $f) => round($f->emAberto() * (float) $f->cambio, 2);

        return $this->relatorio('CONCILIAÇÃO DE FATURAS', $filtro, [
            ['Fatura', ''], ['Data', ''], ['Vencimento', ''], ['Cliente', ''], ['Moeda', ''], ['Total', 'd'], ['Recebido', 'd'], ['Falta', 'd'], ['Falta (MT)', 'd'], ['Situação', ''], ['Recibos', ''],
        ], $faturas->map(fn (FatDocumento $f) => [
            $f->referencia(), $f->data->format('d/m/Y'), $f->vencimento?->format('d/m/Y') ?? '—', $f->cliente_nome, self::moeda($f->moeda),
            $n($f->total), $n($f->liquidado), $n($f->emAberto()), $n($faltaMt($f)), FatDocumento::SITUACOES[$f->situacao()][0],
            $recibos($f)->map(fn ($l) => $l->recibo->referencia())->implode(', ') ?: '—',
        ])->all(), [
            ['Faturado ( MT )', $n($faturas->sum(fn (FatDocumento $f) => (float) $f->total_mzn))],
            ['Recebido ( MT )', $n($faturas->sum($recebidoMt))],
            ['Em falta ( MT )', $n($faturas->sum($faltaMt))],
        ], $faturas->count().' '.($faturas->count() === 1 ? 'fatura' : 'faturas').'. Valores noutras moedas passados a meticais ao câmbio de cada documento.');
    }

    /** Who owes what as a PDF: every issued invoice not fully received, grouped by client, biggest debt first. */
    public function porReceber(): string
    {
        $n = fn ($v) => FatDocumentos::numero($v, 'pt');
        $emMt = fn (FatDocumento $f) => round($f->emAberto() * (float) $f->cambio, 2);
        $faturas = FatDocumento::query()
            ->where(['tipo' => FatDocumento::FATURA, 'estado' => FatDocumento::EMITIDO])->whereColumn('liquidado', '<', 'total')
            ->orderBy('data')->orderBy('numero')->get();
        $hoje = Carbon::today();

        $linhas = [];
        foreach ($faturas->groupBy('fat_cliente_id')->sortByDesc(fn (Collection $g) => $g->sum($emMt)) as $grupo) {
            $linhas[] = ['grupo' => $grupo->first()->cliente_nome.' — '.$n($grupo->sum($emMt)).' MT'];
            foreach ($grupo as $f) {
                $dias = $f->vencimento && $f->vencimento->lt($hoje) ? (int) $f->vencimento->diffInDays($hoje) : 0;
                $linhas[] = [
                    $f->referencia(), $f->data->format('d/m/Y'), $f->vencimento?->format('d/m/Y') ?? '—', $dias > 0 ? $dias.' dias' : '—',
                    self::moeda($f->moeda), $n($f->total), $n($f->emAberto()), $n($emMt($f)),
                ];
            }
        }

        $vencidas = $faturas->filter(fn (FatDocumento $f) => $f->situacao() === 'vencido');

        return $this->relatorio('VALORES POR RECEBER', 'Faturas em aberto a '.$hoje->format('d/m/Y'), [
            ['Fatura', ''], ['Data', ''], ['Vencimento', ''], ['Atraso', ''], ['Moeda', ''], ['Total', 'd'], ['Em aberto', 'd'], ['Em aberto (MT)', 'd'],
        ], $linhas, [
            ['Já vencido ( MT )', $n($vencidas->sum($emMt))],
            ['Total por receber ( MT )', $n($faturas->sum($emMt))],
        ], $faturas->count().' '.($faturas->count() === 1 ? 'fatura' : 'faturas').' de '.$faturas->groupBy('fat_cliente_id')->count().' cliente(s). Valores noutras moedas passados a meticais ao câmbio de emissão.');
    }

    /** An internal listing, always in Portuguese (the app's language), whatever language the documents go out in. */
    private function relatorio(string $titulo, string $subtitulo, array $colunas, array $linhas, array $totais, string $nota): string
    {
        return $this->render('pdf.fat.relatorio', $this->base('pt') + compact('titulo', 'subtitulo', 'colunas', 'linhas', 'totais', 'nota'), 'landscape');
    }

    /** What every document shares: the issuing company, its settings, the language and its texts. */
    private function base(?string $forcarIdioma = null): array
    {
        $empresa = Configuracao::obter('empresa', []);
        $fat = FatDocumentos::config();
        $idioma = $forcarIdioma ?? (isset(self::TEXTOS[$fat['idioma']]) ? $fat['idioma'] : 'pt');

        return [
            'empresa' => $empresa,
            'fat' => $fat,
            'idioma' => $idioma,
            't' => self::TEXTOS[$idioma],
            'logo' => $this->logoDataUri($empresa['logo_path'] ?? null),
            'previa' => false,
            'n' => fn ($valor, int $casas = 2) => FatDocumentos::numero($valor, $idioma, $casas),
        ];
    }

    private function render(string $vista, array $dados, string $orientacao = 'portrait'): string
    {
        $pdf = Pdf::loadView($vista, $dados)->setPaper('a4', $orientacao);
        $pdf->render();

        // "Page 1/2" in the top right corner of every page.
        $dompdf = $pdf->getDomPDF();
        $fonte = $dompdf->getFontMetrics()->getFont('Helvetica');
        $dompdf->getCanvas()->page_text($orientacao === 'landscape' ? 745 : 500, 28, $dados['t']['pagina'], $fonte, 7.5, [0.35, 0.37, 0.42]);

        return $pdf->output();
    }

    /** The company's own logo, inlined. No logo: the template prints the company name instead. */
    private function logoDataUri(?string $logoPath): ?string
    {
        if (! $logoPath || ! Storage::disk('public')->exists($logoPath)) {
            return null;
        }

        $mime = Storage::disk('public')->mimeType($logoPath) ?: 'image/png';

        return 'data:'.$mime.';base64,'.base64_encode(Storage::disk('public')->get($logoPath));
    }
}
