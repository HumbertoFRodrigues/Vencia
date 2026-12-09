<?php

namespace App\Models;

use App\Models\Concerns\PertenceAConta;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * What one receipt pays of one invoice: `valor` in the receipt's currency,
 * `valor_documento` in the invoice's, and `aberto_depois`, what the invoice
 * still owed at that moment (printed on the receipt, so a reprint never changes).
 */
class FatLiquidacao extends Model
{
    use PertenceAConta;

    protected $table = 'fat_liquidacoes';

    protected $fillable = ['recibo_id', 'fatura_id', 'valor', 'valor_documento', 'aberto_depois'];

    protected $casts = ['valor' => 'decimal:2', 'valor_documento' => 'decimal:2', 'aberto_depois' => 'decimal:2'];

    public function recibo(): BelongsTo
    {
        return $this->belongsTo(FatDocumento::class, 'recibo_id');
    }

    public function fatura(): BelongsTo
    {
        return $this->belongsTo(FatDocumento::class, 'fatura_id');
    }
}
