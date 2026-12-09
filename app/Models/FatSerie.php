<?php

namespace App\Models;

use App\Models\Concerns\PertenceAConta;
use Illuminate\Database\Eloquent\Model;

/** The next number of one document type in one year (see FatDocumentos::emitir). */
class FatSerie extends Model
{
    use PertenceAConta;

    protected $table = 'fat_series';

    protected $fillable = ['tipo', 'ano', 'proximo'];

    protected $casts = ['ano' => 'integer', 'proximo' => 'integer'];
}
