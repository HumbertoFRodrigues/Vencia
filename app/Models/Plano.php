<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Schema;

/**
 * A plan the super-admin edits in /admin. `limites` holds the counts (null =
 * no limit) and the switches: clientes, servicos, membros, exportar.
 */
class Plano extends Model
{
    public const LIMITES = [
        'clientes' => 'Clientes',
        'servicos' => 'Serviços activos',
        'membros' => 'Membros da equipa',
    ];

    public const FUNCOES = [
        'exportar' => 'Exportar CSV e PDF',
    ];

    /** Plans of an invoicing conta (tipo "faturacao") count and switch other things. */
    public const LIMITES_FAT = [
        'fat_documentos' => 'Faturas e pro formas por mês',
        'fat_clientes' => 'Clientes',
        'membros' => 'Utilizadores',
    ];

    public const FUNCOES_FAT = [
        'fat_email' => 'Enviar documentos por email ao cliente',
        'fat_email_proprio' => 'Emails enviados do email da tua empresa',
        'fat_dominio' => 'Acesso pelo domínio da tua empresa',
    ];

    protected $fillable = ['slug', 'tipo', 'nome', 'descricao', 'preco_mensal', 'preco_anual', 'limites', 'activo', 'ordem'];

    protected function casts(): array
    {
        return [
            'limites' => 'array',
            'activo' => 'boolean',
            'preco_mensal' => 'decimal:2',
            'preco_anual' => 'decimal:2',
        ];
    }

    public function contas(): HasMany
    {
        return $this->hasMany(Conta::class);
    }

    /** The free plan every conta falls back to. Created on the fly if someone deleted it. */
    public static function gratis(): self
    {
        return once(fn () => static::query()->firstOrCreate(['slug' => 'gratis'], [
            'nome' => 'Grátis',
            'limites' => ['clientes' => 10, 'servicos' => 15, 'membros' => 1, 'exportar' => false],
            'ordem' => 1,
        ]));
    }

    /** False between uploading a release and applying its database update: plans then have no kind yet. */
    public static function temTipos(): bool
    {
        return once(fn () => Schema::hasColumn('planos', 'tipo'));
    }

    /** Only the plans for this kind of conta (every plan while the column does not exist yet). */
    public function scopeDoTipo(Builder $query, ?string $tipo): Builder
    {
        return self::temTipos() ? $query->where('tipo', $tipo ?: Conta::TIPO_ASSINATURAS) : $query;
    }

    /** The free plan of invoicing contas. */
    public static function gratisFat(): self
    {
        return once(fn () => static::query()->firstOrCreate(['slug' => 'fat-gratis'], [
            'tipo' => Conta::TIPO_FATURACAO,
            'nome' => 'Faturação Grátis',
            'limites' => ['fat_documentos' => 10, 'fat_clientes' => 10, 'membros' => 1, 'fat_email' => false, 'fat_email_proprio' => false, 'fat_dominio' => false],
            'ordem' => (int) static::query()->max('ordem') + 1,
        ]));
    }

    /** The free plan a conta of this type falls back to. */
    public static function gratisDe(?string $tipo): self
    {
        return $tipo === Conta::TIPO_FATURACAO && self::temTipos() ? self::gratisFat() : self::gratis();
    }

    public function deFaturacao(): bool
    {
        return $this->tipo === Conta::TIPO_FATURACAO;
    }

    /** @return array<string, string> the counted limits this kind of plan has */
    public static function limitesDe(?string $tipo): array
    {
        return $tipo === Conta::TIPO_FATURACAO ? self::LIMITES_FAT : self::LIMITES;
    }

    /** @return array<string, string> the switches this kind of plan has */
    public static function funcoesDe(?string $tipo): array
    {
        return $tipo === Conta::TIPO_FATURACAO ? self::FUNCOES_FAT : self::FUNCOES;
    }

    public function gratuito(): bool
    {
        return (float) $this->preco_mensal <= 0 && (float) $this->preco_anual <= 0;
    }

    /** A count limit (null = no limit). */
    public function limite(string $chave): ?int
    {
        $valor = $this->limites[$chave] ?? null;

        return $valor === null || $valor === '' ? null : (int) $valor;
    }

    /** "Clientes sem limite", "Até 10 clientes", "1 membro da equipa". */
    public function textoLimite(string $chave): string
    {
        $limite = $this->limite($chave);
        $nome = self::LIMITES_FAT[$chave] ?? self::LIMITES[$chave] ?? $chave;
        if ($this->deFaturacao() && $chave === 'membros') {
            $nome = self::LIMITES_FAT[$chave];
        }

        return match (true) {
            $limite === null => $nome.' sem limite',
            $limite === 1 => '1 '.mb_strtolower($this->deFaturacao() && $chave === 'membros' ? 'Utilizador' : (self::SINGULAR[$chave] ?? $nome)),
            default => 'Até '.$limite.' '.mb_strtolower($nome),
        };
    }

    private const SINGULAR = [
        'clientes' => 'Cliente',
        'servicos' => 'Serviço activo',
        'membros' => 'Membro da equipa',
        'fat_clientes' => 'Cliente',
        'fat_documentos' => 'Fatura ou pro forma por mês',
    ];

    public function permite(string $funcao): bool
    {
        // An invoicing conta still on a general plan (from before the invoicing plans existed) keeps everything it had.
        if (array_key_exists($funcao, self::FUNCOES_FAT) && ! $this->deFaturacao()) {
            return true;
        }

        return (bool) ($this->limites[$funcao] ?? false);
    }

    public function preco(string $ciclo): float
    {
        return (float) ($ciclo === 'anual' ? $this->preco_anual : $this->preco_mensal);
    }
}
