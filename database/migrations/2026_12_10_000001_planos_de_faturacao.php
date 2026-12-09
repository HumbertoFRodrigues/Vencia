<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Plans for invoicing contas (Grátis, Plus, Pro) and a conta's own domain.
 * Only adds: two columns and three plan rows. Nothing that exists is changed,
 * so every conta keeps the plan it has.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('planos', 'tipo')) {
            Schema::table('planos', function (Blueprint $table) {
                $table->string('tipo', 20)->default('assinaturas')->after('slug');
            });
        }

        if (! Schema::hasColumn('contas', 'dominio')) {
            Schema::table('contas', function (Blueprint $table) {
                $table->string('dominio', 190)->nullable()->unique()->after('tipo');
            });
        }

        $ordem = (int) DB::table('planos')->max('ordem');
        $planos = [
            ['fat-gratis', 'Faturação Grátis', 'Para começar a faturar.', 0, 0,
                ['fat_documentos' => 10, 'fat_clientes' => 10, 'membros' => 1, 'fat_email' => false, 'fat_email_proprio' => false, 'fat_dominio' => false]],
            ['fat-plus', 'Faturação Plus', 'Faturas sem limite, enviadas por email ao cliente.', 750, 7500,
                ['fat_documentos' => null, 'fat_clientes' => null, 'membros' => 3, 'fat_email' => true, 'fat_email_proprio' => false, 'fat_dominio' => false]],
            ['fat-pro', 'Faturação Pro', 'Com o domínio e o email da tua empresa.', 1500, 15000,
                ['fat_documentos' => null, 'fat_clientes' => null, 'membros' => 10, 'fat_email' => true, 'fat_email_proprio' => true, 'fat_dominio' => true]],
        ];

        foreach ($planos as [$slug, $nome, $descricao, $mensal, $anual, $limites]) {
            if (DB::table('planos')->where('slug', $slug)->orWhere('nome', $nome)->exists()) {
                continue;
            }

            DB::table('planos')->insert([
                'slug' => $slug, 'tipo' => 'faturacao', 'nome' => $nome, 'descricao' => $descricao,
                'preco_mensal' => $mensal, 'preco_anual' => $anual, 'limites' => json_encode($limites),
                'activo' => true, 'ordem' => ++$ordem, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
    }

    /** The columns go; the plans stay, because contas may already be on them. */
    public function down(): void
    {
        if (Schema::hasColumn('contas', 'dominio')) {
            Schema::table('contas', function (Blueprint $table) {
                $table->dropUnique(['dominio']);
                $table->dropColumn('dominio');
            });
        }

        if (Schema::hasColumn('planos', 'tipo')) {
            Schema::table('planos', function (Blueprint $table) {
                $table->dropColumn('tipo');
            });
        }
    }
};
