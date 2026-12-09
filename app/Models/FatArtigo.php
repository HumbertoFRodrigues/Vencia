<?php

namespace App\Models;

use App\Models\Concerns\PertenceAConta;
use Illuminate\Database\Eloquent\Model;

/** A service or product in an invoicing conta's catalogue: picked on a line, it fills description, unit, price and IVA. */
class FatArtigo extends Model
{
    use PertenceAConta;

    protected $table = 'fat_artigos';

    protected $fillable = ['codigo', 'descricao', 'unidade', 'preco', 'taxa_iva', 'activo'];

    protected $casts = ['preco' => 'decimal:2', 'taxa_iva' => 'decimal:2', 'activo' => 'boolean'];
}
