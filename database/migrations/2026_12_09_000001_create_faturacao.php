<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Invoicing for contas of type "faturacao": their own clients, catalogue and
 * numbered documents (invoices, pro formas, receipts). Everything lives in
 * new fat_* tables; the subscription tables are not touched. Existing contas
 * keep the default type and see no difference.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('contas', function (Blueprint $table) {
            $table->string('tipo', 20)->default('assinaturas')->after('nome');
        });

        Schema::create('fat_clientes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('conta_id')->constrained('contas')->cascadeOnDelete();
            $table->string('nome');
            $table->string('nuit', 30)->nullable();
            $table->text('morada')->nullable();
            $table->string('email')->nullable();
            $table->string('telefone', 60)->nullable();
            $table->text('notas')->nullable();
            $table->boolean('activo')->default(true);
            $table->timestamps();
            $table->index(['conta_id', 'nome']);
        });

        Schema::create('fat_artigos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('conta_id')->constrained('contas')->cascadeOnDelete();
            $table->string('codigo', 40)->nullable();
            $table->string('descricao', 500);
            $table->string('unidade', 10)->default('UN');
            $table->decimal('preco', 14, 2)->default(0);
            $table->decimal('taxa_iva', 5, 2)->default(16);
            $table->boolean('activo')->default(true);
            $table->timestamps();
            $table->index(['conta_id', 'descricao']);
        });

        // The next number of each document type per year, taken under a row lock.
        Schema::create('fat_series', function (Blueprint $table) {
            $table->id();
            $table->foreignId('conta_id')->constrained('contas')->cascadeOnDelete();
            $table->string('tipo', 2);
            $table->unsignedSmallInteger('ano');
            $table->unsignedInteger('proximo')->default(1);
            $table->timestamps();
            $table->unique(['conta_id', 'tipo', 'ano']);
        });

        Schema::create('fat_documentos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('conta_id')->constrained('contas')->cascadeOnDelete();
            $table->string('tipo', 2); // FA invoice, PF pro forma, RC receipt
            $table->string('estado', 12)->default('rascunho'); // rascunho, emitido, anulado
            $table->unsignedSmallInteger('serie')->nullable(); // the year, set when issued
            $table->unsignedInteger('numero')->nullable();
            $table->foreignId('fat_cliente_id')->constrained('fat_clientes');
            // The client as it was when the document was issued.
            $table->string('cliente_nome');
            $table->string('cliente_nuit', 30)->nullable();
            $table->text('cliente_morada')->nullable();
            $table->date('data');
            $table->date('vencimento')->nullable();
            $table->string('moeda', 3)->default('MZN');
            $table->decimal('cambio', 14, 4)->default(1); // MZN per 1 unit of moeda
            $table->string('requisicao', 120)->nullable();
            $table->string('condicao_pagamento', 120)->nullable();
            $table->string('meio_pagamento', 60)->nullable(); // receipts
            $table->string('referencia_pagamento', 120)->nullable(); // receipts
            $table->string('comprovativo_path')->nullable(); // receipts: the bank slip (borderô), on the private disk
            $table->string('comprovativo_nome')->nullable(); // its original file name
            $table->text('notas')->nullable();
            $table->decimal('subtotal', 14, 2)->default(0);
            $table->decimal('desconto', 14, 2)->default(0);
            $table->decimal('iva', 14, 2)->default(0);
            $table->decimal('total', 14, 2)->default(0);
            $table->decimal('total_mzn', 16, 2)->default(0);
            $table->decimal('liquidado', 14, 2)->default(0); // invoices: settled so far, in the invoice's currency
            $table->foreignId('origem_id')->nullable()->constrained('fat_documentos')->nullOnDelete(); // pro forma an invoice came from
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('emitido_em')->nullable();
            $table->timestamp('anulado_em')->nullable();
            $table->string('motivo_anulacao', 255)->nullable();
            $table->timestamp('enviado_em')->nullable(); // last time it was emailed to the client
            $table->string('enviado_para')->nullable();
            $table->timestamps();
            $table->unique(['conta_id', 'tipo', 'serie', 'numero']);
            $table->index(['conta_id', 'tipo', 'estado', 'data']);
        });

        Schema::create('fat_linhas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('fat_documento_id')->constrained('fat_documentos')->cascadeOnDelete();
            $table->unsignedSmallInteger('ordem')->default(0);
            $table->foreignId('fat_artigo_id')->nullable()->constrained('fat_artigos')->nullOnDelete();
            $table->string('codigo', 40)->nullable();
            $table->string('descricao', 500);
            $table->text('detalhes')->nullable(); // extra lines under the description (containers, BL, job number)
            $table->decimal('quantidade', 14, 2)->default(1);
            $table->string('unidade', 10)->default('UN');
            $table->decimal('preco', 14, 2)->default(0);
            $table->decimal('desconto_pct', 5, 2)->default(0);
            $table->decimal('taxa_iva', 5, 2)->default(16);
            $table->string('motivo_isencao', 160)->nullable();
            $table->decimal('valor', 14, 2)->default(0); // after discount, before IVA
            $table->timestamps();
        });

        // What a receipt settles: one row per invoice it pays (in full or in part).
        Schema::create('fat_liquidacoes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('conta_id')->constrained('contas')->cascadeOnDelete();
            $table->foreignId('recibo_id')->constrained('fat_documentos')->cascadeOnDelete();
            $table->foreignId('fatura_id')->constrained('fat_documentos');
            $table->decimal('valor', 14, 2); // in the receipt's currency
            $table->decimal('valor_documento', 14, 2); // in the invoice's currency
            $table->decimal('aberto_depois', 14, 2)->default(0); // what the invoice still owed right after this receipt
            $table->timestamps();
            $table->index(['fatura_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('fat_liquidacoes');
        Schema::dropIfExists('fat_linhas');
        Schema::dropIfExists('fat_documentos');
        Schema::dropIfExists('fat_series');
        Schema::dropIfExists('fat_artigos');
        Schema::dropIfExists('fat_clientes');

        Schema::table('contas', function (Blueprint $table) {
            $table->dropColumn('tipo');
        });
    }
};
