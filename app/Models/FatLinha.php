<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One line of an invoice or pro forma. Reached only through its document, which carries the conta. */
class FatLinha extends Model
{
    protected $table = 'fat_linhas';

    protected $fillable = [
        'ordem', 'fat_artigo_id', 'codigo', 'descricao', 'detalhes', 'quantidade', 'unidade',
        'preco', 'desconto_pct', 'taxa_iva', 'motivo_isencao', 'valor',
    ];

    protected $casts = [
        'quantidade' => 'decimal:2', 'preco' => 'decimal:2', 'desconto_pct' => 'decimal:2',
        'taxa_iva' => 'decimal:2', 'valor' => 'decimal:2',
    ];

    public function documento(): BelongsTo
    {
        return $this->belongsTo(FatDocumento::class, 'fat_documento_id');
    }
}
