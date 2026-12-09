<?php

namespace App\Models;

use App\Models\Concerns\PertenceAConta;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A client of an invoicing conta: who documents are issued to (name, NUIT, address). */
class FatCliente extends Model
{
    use PertenceAConta;

    protected $table = 'fat_clientes';

    protected $fillable = ['nome', 'nuit', 'morada', 'email', 'telefone', 'notas', 'activo'];

    protected $casts = ['activo' => 'boolean'];

    public function documentos(): HasMany
    {
        return $this->hasMany(FatDocumento::class);
    }
}
