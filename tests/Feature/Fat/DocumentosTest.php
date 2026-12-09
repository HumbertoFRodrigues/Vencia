<?php

namespace Tests\Feature\Fat;

use App\Models\Configuracao;
use App\Models\Conta;
use App\Models\FatCliente;
use App\Models\FatDocumento;
use App\Models\User;
use App\Services\DadosDaConta;
use App\Services\FatDocumentos;
use App\Services\FatPdf;
use App\Support\ContaActual;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Tests\TestCase;

/** The rules of invoicing: totals, numbering, freezing, cancelling, receipts and isolation between contas. */
class DocumentosTest extends TestCase
{
    use RefreshDatabase;

    private FatDocumentos $fat;

    private FatCliente $cliente;

    protected function setUp(): void
    {
        parent::setUp();
        $this->conta->forceFill(['tipo' => Conta::TIPO_FATURACAO])->save();
        $this->actingAs(User::factory()->create());
        $this->fat = app(FatDocumentos::class);
        $this->cliente = FatCliente::create(['nome' => 'Transportes Rovuma Lda', 'nuit' => '400000011', 'morada' => "Rua do Porto 12\nBairro Central\nBeira"]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /** @param  list<array<string, mixed>>  $linhas */
    private function rascunho(array $linhas = [], array $cabecalho = []): FatDocumento
    {
        return $this->fat->guardarRascunho(null, $cabecalho + [
            'tipo' => FatDocumento::FATURA,
            'fat_cliente_id' => $this->cliente->id,
            'data' => Carbon::today()->toDateString(),
            'moeda' => 'USD',
            'cambio' => 64.1999,
        ], $linhas ?: [['codigo' => '25', 'descricao' => "Unpacking 03x20' Containers", 'quantidade' => 3, 'preco' => 45, 'taxa_iva' => 16]]);
    }

    public function test_totals_match_a_real_invoice_including_the_metical_total(): void
    {
        // A real invoice this was checked against: 3 x 45.00 USD + 16% IVA at 64.1999.
        $doc = $this->rascunho();

        $this->assertSame('135.00', $doc->subtotal);
        $this->assertSame('21.60', $doc->iva);
        $this->assertSame('156.60', $doc->total);
        $this->assertSame('10053.70', $doc->total_mzn);
    }

    public function test_discounts_and_mixed_rates_are_summed_per_rate(): void
    {
        $c = FatDocumentos::calcular([
            ['descricao' => 'A', 'quantidade' => 3000, 'preco' => 1.5, 'taxa_iva' => 16],
            ['descricao' => 'B', 'quantidade' => 2, 'preco' => 100, 'desconto_pct' => 10, 'taxa_iva' => 16],
            ['descricao' => 'C', 'quantidade' => 1, 'preco' => 50, 'taxa_iva' => 0, 'motivo_isencao' => 'Exportação'],
        ]);

        $this->assertSame(4750.0, $c['subtotal']);
        $this->assertSame(20.0, $c['desconto']);
        $this->assertSame(748.8, $c['iva']); // 16% of 4500 + 180
        $this->assertSame(5478.8, $c['total']);
        $this->assertSame([16.0, 0.0], array_column($c['impostos'], 'taxa'));
        $this->assertSame('Exportação', $c['impostos'][1]['motivo']);
    }

    public function test_issuing_numbers_each_type_on_its_own_in_order(): void
    {
        $a = $this->fat->emitir($this->rascunho());
        $b = $this->fat->emitir($this->rascunho());
        $pro = $this->fat->emitir($this->rascunho([], ['tipo' => FatDocumento::PROFORMA]));

        $ano = (int) Carbon::today()->year;
        $this->assertSame([1, $ano], [$a->numero, $a->serie]);
        $this->assertSame(2, $b->numero);
        $this->assertSame(1, $pro->numero, 'pro formas have their own sequence');
        $this->assertSame('FA 2/'.$ano, $b->referencia());
    }

    public function test_numbering_can_continue_from_the_previous_software_but_never_go_back(): void
    {
        $ano = (int) Carbon::today()->year;
        $this->fat->definirProximoNumero(FatDocumento::FATURA, $ano, 37);

        $this->assertSame(37, $this->fat->emitir($this->rascunho())->numero);
        $this->assertSame(38, FatDocumentos::proximoNumero(FatDocumento::FATURA));

        $this->expectException(RuntimeException::class);
        $this->fat->definirProximoNumero(FatDocumento::FATURA, $ano, 37);
    }

    public function test_an_issued_document_is_frozen_and_keeps_the_client_as_it_was(): void
    {
        $doc = $this->fat->emitir($this->rascunho());
        $this->cliente->update(['nome' => 'Nome novo', 'morada' => 'Outra rua']);

        $this->assertSame('Transportes Rovuma Lda', $doc->fresh()->cliente_nome);

        $this->expectException(RuntimeException::class);
        $this->fat->guardarRascunho($doc, ['fat_cliente_id' => $this->cliente->id, 'data' => Carbon::today()->toDateString(), 'moeda' => 'MZN'], []);
    }

    public function test_a_document_needs_lines_a_total_and_a_date_that_does_not_go_back(): void
    {
        $vazio = $this->rascunho([['descricao' => 'Sem valor', 'quantidade' => 1, 'preco' => 0]]);
        try {
            $this->fat->emitir($vazio);
            $this->fail('a zero-total document was issued');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('maior do que zero', $e->getMessage());
        }

        $this->fat->emitir($this->rascunho());
        $antiga = $this->rascunho([], ['data' => Carbon::today()->subDays(3)->toDateString()]);

        $this->expectExceptionMessage('não pode ser anterior');
        $this->fat->emitir($antiga);
    }

    public function test_cancelling_keeps_the_number_and_asks_for_a_reason(): void
    {
        $doc = $this->fat->emitir($this->rascunho());

        try {
            $this->fat->anular($doc, 'x');
            $this->fail('cancelled without a reason');
        } catch (RuntimeException) {
        }

        $this->fat->anular($doc, 'Valor errado, emitida de novo');
        $this->assertTrue($doc->fresh()->anulado());
        $this->assertSame(2, $this->fat->emitir($this->rascunho())->numero, 'the cancelled number is not reused');
    }

    public function test_a_receipt_in_meticais_settles_dollar_invoices_to_the_cent(): void
    {
        $f1 = $this->fat->emitir($this->rascunho());            // 156.60 USD = 10,053.70 MT
        $f2 = $this->fat->emitir($this->rascunho([['descricao' => 'Ensacamento', 'quantidade' => 3000, 'preco' => 1.5, 'taxa_iva' => 16]])); // 5,220.00 USD

        $recibo = $this->fat->emitirRecibo($this->cliente, ['data' => Carbon::today()->toDateString(), 'moeda' => 'MZN', 'meio_pagamento' => 'Transferência'], [
            $f1->id => 10053.70,   // all of it
            $f2->id => 100000,     // part
        ]);

        $this->assertSame(1, $recibo->numero);
        $this->assertSame('110053.70', $recibo->total);
        $this->assertSame('pago', $f1->fresh()->situacao());
        $this->assertSame(0.0, $f1->fresh()->emAberto());
        $this->assertSame('parcial', $f2->fresh()->situacao());
        $this->assertSame(round(5220 - 100000 / 64.1999, 2), $f2->fresh()->emAberto());

        // Cancelling the receipt gives the invoices their debt back.
        $this->fat->anular($recibo, 'Pagamento devolvido pelo banco');
        $this->assertSame(156.6, $f1->fresh()->emAberto());
        $this->assertSame(5220.0, $f2->fresh()->emAberto());
    }

    public function test_a_receipt_cannot_overpay_or_pay_someone_elses_invoice(): void
    {
        $fatura = $this->fat->emitir($this->rascunho());
        $outro = FatCliente::create(['nome' => 'Navegação Zambeze']);

        foreach ([[$this->cliente, 200.0], [$outro, 50.0]] as [$cliente, $valor]) {
            try {
                $this->fat->emitirRecibo($cliente, ['data' => Carbon::today()->toDateString(), 'moeda' => 'USD', 'cambio' => 64.2], [$fatura->id => $valor]);
                $this->fail('receipt accepted');
            } catch (RuntimeException) {
            }
        }

        $this->assertSame(156.6, $fatura->fresh()->emAberto());
        $this->assertSame(0, FatDocumento::query()->where('tipo', FatDocumento::RECIBO)->count());
    }

    public function test_an_invoice_with_receipts_cannot_be_cancelled_first(): void
    {
        $fatura = $this->fat->emitir($this->rascunho());
        $this->fat->emitirRecibo($this->cliente, ['data' => Carbon::today()->toDateString(), 'moeda' => 'USD', 'cambio' => 64.2], [$fatura->id => 156.60]);

        $this->expectExceptionMessage('Anula primeiro os recibos');
        $this->fat->anular($fatura->fresh(), 'Engano no cliente');
    }

    public function test_a_pro_forma_becomes_an_invoice_draft_that_remembers_it(): void
    {
        $pro = $this->fat->emitir($this->rascunho([], ['tipo' => FatDocumento::PROFORMA]));
        $fatura = $this->fat->duplicar($pro, FatDocumento::FATURA);

        $this->assertTrue($fatura->rascunho());
        $this->assertSame(FatDocumento::FATURA, $fatura->tipo);
        $this->assertSame($pro->id, $fatura->origem_id);
        $this->assertSame('156.60', $fatura->total);
        $this->assertCount(1, $fatura->linhas);
    }

    public function test_one_conta_never_sees_or_numbers_with_anothers_documents(): void
    {
        $minha = $this->fat->emitir($this->rascunho());

        $outra = $this->outraConta();
        ContaActual::usar($outra, function () use ($minha): void {
            $this->assertSame(0, FatDocumento::query()->count());
            $this->assertNull(FatDocumento::query()->find($minha->id));
            $this->assertNull(FatCliente::query()->find($this->cliente->id));

            $cliente = FatCliente::create(['nome' => 'Cliente da outra']);
            $doc = app(FatDocumentos::class)->guardarRascunho(null, [
                'tipo' => FatDocumento::FATURA, 'fat_cliente_id' => $cliente->id, 'data' => Carbon::today()->toDateString(), 'moeda' => 'MZN',
            ], [['descricao' => 'Serviço', 'quantidade' => 1, 'preco' => 100, 'taxa_iva' => 16]]);

            $this->assertSame(1, app(FatDocumentos::class)->emitir($doc)->numero, 'each conta has its own numbering');
        });

        $this->assertSame(1, FatDocumento::query()->count());
    }

    public function test_deleting_the_conta_takes_its_invoicing_with_it(): void
    {
        $fatura = $this->fat->emitir($this->rascunho());
        $this->fat->emitirRecibo($this->cliente, ['data' => Carbon::today()->toDateString(), 'moeda' => 'USD', 'cambio' => 64.2], [$fatura->id => 100]);
        $this->fat->duplicar($this->fat->emitir($this->rascunho([], ['tipo' => FatDocumento::PROFORMA])), FatDocumento::FATURA);

        app(DadosDaConta::class)->apagarConta($this->conta);

        foreach (['fat_liquidacoes', 'fat_linhas', 'fat_documentos', 'fat_clientes', 'fat_series'] as $tabela) {
            $this->assertSame(0, DB::table($tabela)->count(), $tabela);
        }
    }

    public function test_the_pdfs_render_in_both_languages(): void
    {
        Configuracao::query()->updateOrCreate(['chave' => 'empresa'], ['valor' => ['nome' => 'Inspecções Exemplo Lda']]);
        $fatura = $this->fat->emitir($this->rascunho([[
            'codigo' => '25', 'descricao' => "Unpacking 03x20' Containers", 'detalhes' => "-ABCU1234567;\nBL: XYZ 0000001\nJOB NUMBER: 000001",
            'quantidade' => 3, 'preco' => 45, 'taxa_iva' => 16,
        ]]));
        $recibo = $this->fat->emitirRecibo($this->cliente, ['data' => Carbon::today()->toDateString(), 'moeda' => 'MZN'], [$fatura->id => 5000]);

        foreach (['en', 'pt'] as $idioma) {
            Configuracao::query()->updateOrCreate(['chave' => 'fat'], ['valor' => ['idioma' => $idioma, 'nuit' => '400000029', 'banco' => "BANCO USD 000\nBANCO MZN 111"]]);

            foreach ([app(FatPdf::class)->documento($fatura->fresh(), 'duplicado'), app(FatPdf::class)->documento($recibo), app(FatPdf::class)->extrato($this->cliente)] as $pdf) {
                $this->assertStringStartsWith('%PDF-', $pdf);
                $this->assertGreaterThan(1500, strlen($pdf));
            }
        }

        $this->assertSame('fa-1-'.Carbon::today()->year.'.pdf', FatPdf::nomeFicheiro($fatura));
    }
}
