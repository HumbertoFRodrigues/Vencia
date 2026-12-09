<?php

namespace App\Models;

use App\Models\Concerns\PertenceAConta;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * An invoice (FA), pro forma (PF) or receipt (RC) of an invoicing conta.
 *
 * A draft can be changed freely and has no number. Issuing it
 * (App\Services\FatDocumentos::emitir) gives it the next number of its type
 * for the year and freezes it: from then on it can only be cancelled, with a
 * reason, and the number is never reused.
 */
class FatDocumento extends Model
{
    use PertenceAConta;

    public const FATURA = 'FA';

    public const PROFORMA = 'PF';

    public const RECIBO = 'RC';

    public const RASCUNHO = 'rascunho';

    public const EMITIDO = 'emitido';

    public const ANULADO = 'anulado';

    /** type => [singular, plural] as shown in the app (the PDF has its own wording per language). */
    public const TIPOS = [
        self::FATURA => ['Fatura', 'Faturas'],
        self::PROFORMA => ['Pro forma', 'Pro formas'],
        self::RECIBO => ['Recibo', 'Recibos'],
    ];

    public const MOEDAS = ['MZN' => 'MZN — Metical', 'USD' => 'USD — Dólar', 'ZAR' => 'ZAR — Rand', 'EUR' => 'EUR — Euro'];

    protected $table = 'fat_documentos';

    protected $fillable = [
        'tipo', 'fat_cliente_id', 'cliente_nome', 'cliente_nuit', 'cliente_morada', 'data', 'vencimento',
        'moeda', 'cambio', 'requisicao', 'condicao_pagamento', 'meio_pagamento', 'referencia_pagamento', 'notas',
        'origem_id',
    ];

    protected $attributes = ['estado' => self::RASCUNHO, 'moeda' => 'MZN', 'cambio' => 1];

    protected $casts = [
        'data' => 'date', 'vencimento' => 'date', 'emitido_em' => 'datetime', 'anulado_em' => 'datetime', 'enviado_em' => 'datetime',
        'cambio' => 'decimal:4', 'subtotal' => 'decimal:2', 'desconto' => 'decimal:2', 'iva' => 'decimal:2',
        'total' => 'decimal:2', 'total_mzn' => 'decimal:2', 'liquidado' => 'decimal:2',
        'serie' => 'integer', 'numero' => 'integer',
    ];

    public function cliente(): BelongsTo
    {
        return $this->belongsTo(FatCliente::class, 'fat_cliente_id');
    }

    public function linhas(): HasMany
    {
        return $this->hasMany(FatLinha::class)->orderBy('ordem')->orderBy('id');
    }

    /** For a receipt: the invoices it pays. */
    public function liquidacoes(): HasMany
    {
        return $this->hasMany(FatLiquidacao::class, 'recibo_id');
    }

    /** For an invoice: the receipts that paid it. */
    public function recebimentos(): HasMany
    {
        return $this->hasMany(FatLiquidacao::class, 'fatura_id');
    }

    public function autor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function origem(): BelongsTo
    {
        return $this->belongsTo(self::class, 'origem_id');
    }

    /** A receipt with its bank slip (borderô) on file. */
    public function temComprovativo(): bool
    {
        return filled($this->comprovativo_path);
    }

    public function rascunho(): bool
    {
        return $this->estado === self::RASCUNHO;
    }

    public function emitido(): bool
    {
        return $this->estado === self::EMITIDO;
    }

    public function anulado(): bool
    {
        return $this->estado === self::ANULADO;
    }

    /** "FA 26/2023"; a draft has no number yet. */
    public function referencia(): string
    {
        return $this->numero ? $this->tipo.' '.$this->numero.'/'.$this->serie : self::TIPOS[$this->tipo][0].' (rascunho)';
    }

    /** What is still to be received on an issued invoice, in its own currency. */
    public function emAberto(): float
    {
        if ($this->tipo !== self::FATURA || ! $this->emitido()) {
            return 0.0;
        }

        return max(0.0, round((float) $this->total - (float) $this->liquidado, 2));
    }

    /** How far an invoice is paid, for the badge in lists. */
    public function situacao(): string
    {
        return match (true) {
            $this->rascunho() => 'rascunho',
            $this->anulado() => 'anulado',
            $this->tipo !== self::FATURA => 'emitido',
            $this->emAberto() <= 0 => 'pago',
            (float) $this->liquidado > 0 => 'parcial',
            $this->vencimento && $this->vencimento->isPast() && ! $this->vencimento->isToday() => 'vencido',
            default => 'por_receber',
        };
    }

    /** situacao => [label, tag tone] */
    public const SITUACOES = [
        'rascunho' => ['Rascunho', 'neutral'],
        'emitido' => ['Emitido', 'info'],
        'por_receber' => ['Por receber', 'info'],
        'parcial' => ['Parcialmente paga', 'warning'],
        'vencido' => ['Vencida', 'danger'],
        'pago' => ['Paga', 'success'],
        'anulado' => ['Anulado', 'neutral'],
    ];
}
