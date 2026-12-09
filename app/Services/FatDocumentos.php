<?php

namespace App\Services;

use App\Mail\FatDocumentoMail;
use App\Models\Configuracao;
use App\Models\FatArtigo;
use App\Models\FatCliente;
use App\Models\FatDocumento;
use App\Models\FatLiquidacao;
use App\Models\FatSerie;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/**
 * The rules of invoicing for a "faturacao" conta: totals, drafts, issuing
 * with gap-free numbering, cancelling, and receipts that settle invoices.
 * Every failure a person can cause is a RuntimeException with a message in
 * Portuguese, shown as it is by the pages.
 */
class FatDocumentos
{
    /** The conta's invoicing settings (Configurações → Faturação), with the defaults for a new conta. */
    public static function config(): array
    {
        return array_merge([
            'nuit' => '',
            'morada' => '',
            'contactos' => '',
            'banco' => '',
            'moeda' => 'MZN',
            'cambio' => '',
            'taxa_iva' => '16',
            'idioma' => 'pt',
            'condicao_pagamento' => 'Pronto pagamento',
            'rodape' => '',
        ], Configuracao::obter('fat', []));
    }

    /**
     * Lines as typed → lines with their value, plus the document totals.
     * IVA is worked out per rate on the sum of that rate's lines (not line
     * by line), which is how the tax summary on the document reads.
     *
     * @param  list<array<string, mixed>>  $linhas
     * @return array{linhas: list<array<string, mixed>>, subtotal: float, desconto: float, base: float, iva: float, total: float, impostos: list<array{taxa: float, incidencia: float, iva: float, motivo: ?string}>}
     */
    public static function calcular(array $linhas): array
    {
        $saida = [];
        $subtotal = $desconto = 0.0;
        $grupos = [];

        foreach (array_values($linhas) as $i => $l) {
            $qtd = (float) ($l['quantidade'] ?? 0);
            $preco = (float) ($l['preco'] ?? 0);
            $pct = min(100.0, max(0.0, (float) ($l['desconto_pct'] ?? 0)));
            $taxa = max(0.0, (float) ($l['taxa_iva'] ?? 0));

            $bruto = round($qtd * $preco, 2);
            $valor = round($bruto * (1 - $pct / 100), 2);
            $subtotal += $bruto;
            $desconto += $bruto - $valor;

            $chave = number_format($taxa, 2, '.', '');
            $grupos[$chave] ??= ['taxa' => $taxa, 'incidencia' => 0.0, 'iva' => 0.0, 'motivo' => null];
            $grupos[$chave]['incidencia'] += $valor;
            if ($taxa == 0.0 && filled($l['motivo_isencao'] ?? null)) {
                $grupos[$chave]['motivo'] = (string) $l['motivo_isencao'];
            }

            $saida[] = [
                'ordem' => $i,
                'fat_artigo_id' => ($l['fat_artigo_id'] ?? null) ?: null,
                'codigo' => trim((string) ($l['codigo'] ?? '')) ?: null,
                'descricao' => trim((string) ($l['descricao'] ?? '')),
                'detalhes' => trim((string) ($l['detalhes'] ?? '')) ?: null,
                'quantidade' => $qtd,
                'unidade' => trim((string) ($l['unidade'] ?? '')) ?: 'UN',
                'preco' => $preco,
                'desconto_pct' => $pct,
                'taxa_iva' => $taxa,
                'motivo_isencao' => $taxa == 0.0 ? (trim((string) ($l['motivo_isencao'] ?? '')) ?: null) : null,
                'valor' => $valor,
            ];
        }

        $iva = 0.0;
        foreach ($grupos as &$g) {
            $g['incidencia'] = round($g['incidencia'], 2);
            $g['iva'] = round($g['incidencia'] * $g['taxa'] / 100, 2);
            $iva += $g['iva'];
        }
        unset($g);
        ksort($grupos);

        $base = round($subtotal - $desconto, 2);

        return [
            'linhas' => $saida,
            'subtotal' => round($subtotal, 2),
            'desconto' => round($desconto, 2),
            'base' => $base,
            'iva' => round($iva, 2),
            'total' => round($base + $iva, 2),
            'impostos' => array_values(array_reverse($grupos)),
        ];
    }

    /**
     * Creates or rewrites a draft invoice or pro forma.
     *
     * @param  array<string, mixed>  $cabecalho
     * @param  list<array<string, mixed>>  $linhas
     */
    public function guardarRascunho(?FatDocumento $doc, array $cabecalho, array $linhas): FatDocumento
    {
        $doc ??= new FatDocumento(['tipo' => $cabecalho['tipo'] ?? FatDocumento::FATURA]);

        if (! $doc->rascunho()) {
            throw new RuntimeException('Um documento emitido não pode ser alterado. Anula-o e emite outro.');
        }
        if (! in_array($doc->tipo, [FatDocumento::FATURA, FatDocumento::PROFORMA], true)) {
            throw new RuntimeException('Tipo de documento inválido.');
        }

        $cliente = FatCliente::query()->findOrFail($cabecalho['fat_cliente_id']);
        $moeda = (string) ($cabecalho['moeda'] ?? 'MZN');
        $cambio = $moeda === 'MZN' ? 1.0 : (float) ($cabecalho['cambio'] ?? 0);
        if ($cambio <= 0) {
            throw new RuntimeException('Indica o câmbio de '.$moeda.' para meticais.');
        }

        $calculo = self::calcular($linhas);
        // Each line's artigo must be one of this conta's (the scope makes a foreign id simply not found).
        $artigos = FatArtigo::query()->whereIn('id', array_filter(array_column($calculo['linhas'], 'fat_artigo_id')))->pluck('id')->all();

        return DB::transaction(function () use ($doc, $cabecalho, $cliente, $moeda, $cambio, $calculo, $artigos): FatDocumento {
            $doc->fill([
                'fat_cliente_id' => $cliente->id,
                'cliente_nome' => $cliente->nome,
                'cliente_nuit' => $cliente->nuit,
                'cliente_morada' => $cliente->morada,
                'data' => $cabecalho['data'],
                'vencimento' => ($cabecalho['vencimento'] ?? null) ?: null,
                'moeda' => $moeda,
                'cambio' => $cambio,
                'requisicao' => ($cabecalho['requisicao'] ?? null) ?: null,
                'condicao_pagamento' => ($cabecalho['condicao_pagamento'] ?? null) ?: null,
                'notas' => ($cabecalho['notas'] ?? null) ?: null,
                'origem_id' => $cabecalho['origem_id'] ?? $doc->origem_id,
            ]);
            $doc->forceFill([
                'subtotal' => $calculo['subtotal'],
                'desconto' => $calculo['desconto'],
                'iva' => $calculo['iva'],
                'total' => $calculo['total'],
                'total_mzn' => round($calculo['total'] * $cambio, 2),
                'user_id' => auth()->id() ?? $doc->user_id,
            ])->save();

            $doc->linhas()->delete();
            foreach ($calculo['linhas'] as $l) {
                if (! in_array($l['fat_artigo_id'], $artigos, false)) {
                    $l['fat_artigo_id'] = null;
                }
                $doc->linhas()->create($l);
            }

            return $doc->refresh();
        });
    }

    /**
     * Gives a draft its number and freezes it. The number comes from the
     * series row under a lock, so two people issuing at the same moment get
     * consecutive numbers, never the same one.
     */
    public function emitir(FatDocumento $doc): FatDocumento
    {
        if (! $doc->rascunho()) {
            throw new RuntimeException('Este documento já foi emitido.');
        }

        $linhas = $doc->linhas()->get();
        if ($linhas->isEmpty() || $linhas->contains(fn ($l) => trim((string) $l->descricao) === '')) {
            throw new RuntimeException('Acrescenta pelo menos uma linha, e todas as linhas precisam de descrição.');
        }
        if ((float) $doc->total <= 0) {
            throw new RuntimeException('O total do documento tem de ser maior do que zero.');
        }
        if ($doc->tipo !== FatDocumento::RECIBO && ! app(Limites::class)->pode('fat_documentos')) {
            throw new RuntimeException(app(Limites::class)->motivo('fat_documentos'));
        }
        if ($doc->tipo !== FatDocumento::PROFORMA && $doc->data->isFuture()) {
            throw new RuntimeException('A data de uma fatura não pode ser futura.');
        }

        return DB::transaction(function () use ($doc): FatDocumento {
            $cliente = FatCliente::query()->findOrFail($doc->fat_cliente_id);
            [$serie, $numero] = $this->reservarNumero($doc->tipo, $doc->data);

            $doc->forceFill([
                'estado' => FatDocumento::EMITIDO,
                'serie' => $serie,
                'numero' => $numero,
                'cliente_nome' => $cliente->nome,
                'cliente_nuit' => $cliente->nuit,
                'cliente_morada' => $cliente->morada,
                'emitido_em' => Carbon::now(),
                'user_id' => auth()->id() ?? $doc->user_id,
            ])->save();

            return $doc;
        });
    }

    /**
     * The next number of $tipo in the year of $data, and a check that the
     * date does not go back in time within the series: numbers and dates
     * must run in the same order. Call inside a transaction.
     *
     * @return array{0: int, 1: int} [year, number]
     */
    private function reservarNumero(string $tipo, Carbon $data): array
    {
        $ano = (int) $data->year;

        FatSerie::query()->firstOrCreate(['tipo' => $tipo, 'ano' => $ano], ['proximo' => 1]);
        $serie = FatSerie::query()->where(['tipo' => $tipo, 'ano' => $ano])->lockForUpdate()->firstOrFail();

        $ultima = FatDocumento::query()->where(['tipo' => $tipo, 'serie' => $ano])->whereNotNull('numero')->max('data');
        if ($ultima && $data->lt(Carbon::parse($ultima)->startOfDay())) {
            throw new RuntimeException('Já existe '.mb_strtolower(FatDocumento::TIPOS[$tipo][0]).' com data de '.Carbon::parse($ultima)->format('d/m/Y').'. A data não pode ser anterior a essa.');
        }

        // Never hand out a number that is already in use, whatever the counter says.
        $maior = (int) FatDocumento::query()->where(['tipo' => $tipo, 'serie' => $ano])->max('numero');
        $numero = max((int) $serie->proximo, $maior + 1);
        $serie->forceFill(['proximo' => $numero + 1])->save();

        return [$ano, $numero];
    }

    /** Cancels an issued document. The number stays taken; an invoice with receipts must have them cancelled first. */
    public function anular(FatDocumento $doc, string $motivo): FatDocumento
    {
        $motivo = trim($motivo);
        if (! $doc->emitido()) {
            throw new RuntimeException($doc->anulado() ? 'Este documento já está anulado.' : 'Um rascunho apaga-se, não se anula.');
        }
        if (mb_strlen($motivo) < 5) {
            throw new RuntimeException('Escreve o motivo da anulação (pelo menos 5 letras).');
        }

        return DB::transaction(function () use ($doc, $motivo): FatDocumento {
            if ($doc->tipo === FatDocumento::FATURA) {
                $temRecibos = FatLiquidacao::query()->where('fatura_id', $doc->id)
                    ->whereHas('recibo', fn ($q) => $q->where('estado', FatDocumento::EMITIDO))->exists();
                if ($temRecibos) {
                    throw new RuntimeException('Esta fatura tem recibos. Anula primeiro os recibos.');
                }
            }

            if ($doc->tipo === FatDocumento::RECIBO) {
                foreach ($doc->liquidacoes()->get() as $l) {
                    $fatura = FatDocumento::query()->lockForUpdate()->find($l->fatura_id);
                    $fatura?->forceFill(['liquidado' => max(0, round((float) $fatura->liquidado - (float) $l->valor_documento, 2))])->save();
                }
            }

            $doc->forceFill([
                'estado' => FatDocumento::ANULADO,
                'anulado_em' => Carbon::now(),
                'motivo_anulacao' => mb_substr($motivo, 0, 255),
            ])->save();

            return $doc;
        });
    }

    /** A new draft with the same client and lines: to repeat a document, or to turn a pro forma into an invoice. */
    public function duplicar(FatDocumento $doc, ?string $tipo = null): FatDocumento
    {
        $tipo ??= $doc->tipo;
        if ($doc->tipo === FatDocumento::RECIBO || ! in_array($tipo, [FatDocumento::FATURA, FatDocumento::PROFORMA], true)) {
            throw new RuntimeException('Só faturas e pro formas podem ser copiadas.');
        }

        return $this->guardarRascunho(null, [
            'tipo' => $tipo,
            'fat_cliente_id' => $doc->fat_cliente_id,
            'data' => Carbon::today()->toDateString(),
            'vencimento' => null,
            'moeda' => $doc->moeda,
            'cambio' => (float) $doc->cambio,
            'requisicao' => $doc->requisicao,
            'condicao_pagamento' => $doc->condicao_pagamento,
            'notas' => $doc->notas,
            'origem_id' => $doc->tipo === FatDocumento::PROFORMA && $tipo === FatDocumento::FATURA ? $doc->id : null,
        ], $doc->linhas()->get()->map->only([
            'fat_artigo_id', 'codigo', 'descricao', 'detalhes', 'quantidade', 'unidade', 'preco', 'desconto_pct', 'taxa_iva', 'motivo_isencao',
        ])->all());
    }

    /** What $fatura still owes, expressed in a receipt's currency (through meticais when the currencies differ). */
    public static function emAbertoEm(FatDocumento $fatura, string $moeda, float $cambio): float
    {
        $aberto = $fatura->emAberto();

        return $fatura->moeda === $moeda ? $aberto : round($aberto * (float) $fatura->cambio / $cambio, 2);
    }

    /**
     * Issues a receipt for what a client paid, spread over their open
     * invoices. A receipt has no draft: it is issued at once.
     *
     * @param  array{data: string, moeda: string, cambio?: float|string, meio_pagamento?: ?string, referencia_pagamento?: ?string, notas?: ?string}  $dados
     * @param  array<int, float|string>  $valores  invoice id => amount received, in the receipt's currency
     */
    public function emitirRecibo(FatCliente $cliente, array $dados, array $valores): FatDocumento
    {
        $moeda = (string) $dados['moeda'];
        $cambio = $moeda === 'MZN' ? 1.0 : (float) ($dados['cambio'] ?? 0);
        if ($cambio <= 0) {
            throw new RuntimeException('Indica o câmbio de '.$moeda.' para meticais.');
        }

        $valores = array_filter(array_map(fn ($v) => round((float) $v, 2), $valores), fn ($v) => $v > 0);
        if ($valores === []) {
            throw new RuntimeException('Indica o valor recebido em pelo menos uma fatura.');
        }

        $data = Carbon::parse($dados['data'])->startOfDay();
        if ($data->isFuture()) {
            throw new RuntimeException('A data de um recibo não pode ser futura.');
        }

        return DB::transaction(function () use ($cliente, $dados, $valores, $moeda, $cambio, $data): FatDocumento {
            $total = 0.0;
            $liquidacoes = [];

            foreach ($valores as $faturaId => $valor) {
                $fatura = FatDocumento::query()->where(['tipo' => FatDocumento::FATURA, 'estado' => FatDocumento::EMITIDO, 'fat_cliente_id' => $cliente->id])
                    ->lockForUpdate()->find($faturaId);
                if (! $fatura) {
                    throw new RuntimeException('Uma das faturas escolhidas não é deste cliente ou já não está emitida.');
                }

                $aberto = $fatura->emAberto();
                $emAbertoAqui = self::emAbertoEm($fatura, $moeda, $cambio);
                if ($aberto <= 0) {
                    throw new RuntimeException('A '.$fatura->referencia().' já está paga.');
                }
                if ($valor > $emAbertoAqui + 0.005) {
                    throw new RuntimeException('O valor para a '.$fatura->referencia().' é maior do que o que está em aberto ('.number_format($emAbertoAqui, 2, ',', '.').' '.$moeda.').');
                }

                // Paying exactly what is open closes the invoice to the cent, whatever the exchange rounding.
                $noDocumento = abs($valor - $emAbertoAqui) < 0.005
                    ? $aberto
                    : min($aberto, $fatura->moeda === $moeda ? $valor : round($valor * $cambio / (float) $fatura->cambio, 2));

                $fatura->forceFill(['liquidado' => round((float) $fatura->liquidado + $noDocumento, 2)])->save();
                $liquidacoes[] = ['fatura_id' => $fatura->id, 'valor' => $valor, 'valor_documento' => $noDocumento, 'aberto_depois' => max(0, round($aberto - $noDocumento, 2))];
                $total += $valor;
            }

            [$serie, $numero] = $this->reservarNumero(FatDocumento::RECIBO, $data);

            $recibo = new FatDocumento([
                'tipo' => FatDocumento::RECIBO,
                'fat_cliente_id' => $cliente->id,
                'cliente_nome' => $cliente->nome,
                'cliente_nuit' => $cliente->nuit,
                'cliente_morada' => $cliente->morada,
                'data' => $data->toDateString(),
                'moeda' => $moeda,
                'cambio' => $cambio,
                'meio_pagamento' => ($dados['meio_pagamento'] ?? null) ?: null,
                'referencia_pagamento' => ($dados['referencia_pagamento'] ?? null) ?: null,
                'notas' => ($dados['notas'] ?? null) ?: null,
            ]);
            $recibo->forceFill([
                'estado' => FatDocumento::EMITIDO,
                'serie' => $serie,
                'numero' => $numero,
                'subtotal' => round($total, 2),
                'total' => round($total, 2),
                'total_mzn' => round($total * $cambio, 2),
                'emitido_em' => Carbon::now(),
                'user_id' => auth()->id(),
            ])->save();

            foreach ($liquidacoes as $l) {
                $recibo->liquidacoes()->create($l);
            }

            return $recibo;
        });
    }

    /**
     * Emails an issued document to the client with its PDF attached (beta).
     * It leaves through the platform's sending, under the company's name and
     * with replies going to the company's own email.
     */
    public function enviarPorEmail(FatDocumento $doc, string $para, string $assunto, string $mensagem): void
    {
        if (! $doc->emitido()) {
            throw new RuntimeException('Só um documento emitido pode ser enviado.');
        }
        if (! app(Limites::class)->permite('fat_email')) {
            throw new RuntimeException(app(Limites::class)->motivo('fat_email'));
        }
        if (! Configuracao::envioDisponivel()) {
            throw new RuntimeException('O envio de email ainda não está configurado na plataforma.');
        }

        $chave = 'fat-envios:'.$doc->conta_id;
        if (RateLimiter::tooManyAttempts($chave, 40)) {
            throw new RuntimeException('Foram enviados muitos emails na última hora. Tenta de novo daqui a '.ceil(RateLimiter::availableIn($chave) / 60).' minutos.');
        }

        $pdf = app(FatPdf::class);
        $textos = $pdf->textosDoEmail($doc);

        try {
            Configuracao::aplicarSmtpEmTempoDeExecucao();
            Mail::to($para)->send(new FatDocumentoMail($doc, $assunto, $mensagem, $textos['titulo'], $textos['resumo'], $pdf->documento($doc)));
        } catch (Throwable $e) {
            Log::error('Falha ao enviar '.$doc->referencia().' por email: '.$e->getMessage());

            throw new RuntimeException('O email não saiu: '.Str::limit($e->getMessage(), 160));
        }

        RateLimiter::hit($chave, 3600);
        $doc->forceFill(['enviado_em' => Carbon::now(), 'enviado_para' => mb_substr($para, 0, 255)])->save();
    }

    /**
     * Keeps the bank slip (borderô) that proves a receipt's payment, on the
     * private disk: it is only ever served through FatPdfController to the
     * conta's own members. Replaces a previous one. Attaching it later does
     * not change the receipt itself.
     */
    public function guardarComprovativo(FatDocumento $recibo, UploadedFile $ficheiro): void
    {
        if ($recibo->tipo !== FatDocumento::RECIBO) {
            throw new RuntimeException('O borderô guarda-se num recibo.');
        }

        $antigo = $recibo->comprovativo_path;
        $caminho = $ficheiro->store('fat/'.$recibo->conta_id.'/comprovativos', 'local');

        $recibo->forceFill([
            'comprovativo_path' => $caminho,
            'comprovativo_nome' => mb_substr($ficheiro->getClientOriginalName() ?: basename($caminho), 0, 200),
        ])->save();

        if ($antigo && $antigo !== $caminho) {
            Storage::disk('local')->delete($antigo);
        }
    }

    public function removerComprovativo(FatDocumento $recibo): void
    {
        if ($recibo->comprovativo_path) {
            Storage::disk('local')->delete($recibo->comprovativo_path);
            $recibo->forceFill(['comprovativo_path' => null, 'comprovativo_nome' => null])->save();
        }
    }

    /**
     * Sets where a series continues from (a company arriving from other
     * software carries on its numbering). Never below a number already used.
     */
    public function definirProximoNumero(string $tipo, int $ano, int $proximo): void
    {
        if (! isset(FatDocumento::TIPOS[$tipo]) || $proximo < 1) {
            throw new RuntimeException('Número inválido.');
        }

        DB::transaction(function () use ($tipo, $ano, $proximo): void {
            FatSerie::query()->firstOrCreate(['tipo' => $tipo, 'ano' => $ano], ['proximo' => 1]);
            $serie = FatSerie::query()->where(['tipo' => $tipo, 'ano' => $ano])->lockForUpdate()->firstOrFail();

            $maior = (int) FatDocumento::query()->where(['tipo' => $tipo, 'serie' => $ano])->max('numero');
            if ($proximo <= $maior) {
                throw new RuntimeException('Já existe '.mb_strtolower(FatDocumento::TIPOS[$tipo][0]).' n.º '.$maior.'/'.$ano.'. O próximo número tem de ser maior.');
            }

            $serie->forceFill(['proximo' => $proximo])->save();
        });
    }

    /** The number the next document of $tipo will get this year. */
    public static function proximoNumero(string $tipo, ?int $ano = null): int
    {
        $ano ??= (int) Carbon::today()->year;
        $serie = (int) FatSerie::query()->where(['tipo' => $tipo, 'ano' => $ano])->value('proximo');
        $maior = (int) FatDocumento::query()->where(['tipo' => $tipo, 'serie' => $ano])->max('numero');

        return max($serie ?: 1, $maior + 1);
    }

    /** "1,234.56" on English documents, "1.234,56" on Portuguese ones. */
    public static function numero(float|string|null $valor, string $idioma = 'pt', int $casas = 2): string
    {
        return $idioma === 'en'
            ? number_format((float) $valor, $casas, '.', ',')
            : number_format((float) $valor, $casas, ',', '.');
    }
}
