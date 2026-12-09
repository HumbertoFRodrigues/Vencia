{{-- Invoice or pro forma (App\Services\FatPdf::documento). --}}
@php
    $moeda = \App\Services\FatPdf::moeda($doc->moeda);
    $temDesconto = $linhas->contains(fn ($l) => (float) $l->desconto_pct > 0);
@endphp
<!DOCTYPE html>
<html lang="{{ $idioma }}">
<head>
    <meta charset="utf-8">
    <title>{{ $t[$doc->tipo] }} {{ $doc->numero ? $doc->numero.'/'.$doc->serie : '' }}</title>
    @include('pdf.fat.estilos')
</head>
<body>
    @if($doc->rascunho())
        <div class="marca">{{ $t['rascunho'] }}</div>
    @elseif($doc->anulado())
        <div class="marca">{{ $t['anulado'] }}</div>
    @endif

    @include('pdf.fat.cabecalho', ['paraNome' => $doc->cliente_nome, 'paraMorada' => $doc->cliente_morada])

    <p class="via">{{ $doc->rascunho() ? $t['rascunho'] : $t[$via] }}</p>
    <p class="titulo">{{ $t[$doc->tipo] }} {{ $t['n'] }} {{ $doc->numero ? $doc->numero.'/'.$doc->serie : '—' }}</p>
    <div class="regua"></div>

    <table class="campos">
        <tr>
            <td><span class="rotulo">{{ $t['v_nuit'] }}</span>{{ $doc->cliente_nuit ?: '—' }}</td>
            <td><span class="rotulo">{{ $t['requisicao'] }}</span>{{ $doc->requisicao ?: '—' }}</td>
            <td><span class="rotulo">{{ $t['moeda'] }}</span>{{ $doc->moeda }}</td>
            <td><span class="rotulo">{{ $t['cambio'] }}</span>{{ $doc->moeda === 'MZN' ? '—' : rtrim(rtrim($n($doc->cambio, 4), '0'), '.,') }}</td>
            <td><span class="rotulo">{{ $t['data'] }}</span>{{ $doc->data->format('Y-m-d') }}</td>
        </tr>
        <tr>
            <td><span class="rotulo">{{ $t['vencimento'] }}</span>{{ $doc->vencimento?->format('Y-m-d') ?? '—' }}</td>
            <td colspan="2"><span class="rotulo">{{ $t['condicao'] }}</span>{{ $doc->condicao_pagamento ?: '—' }}</td>
            <td colspan="2">
                @if($origem && $origem->numero)
                    <span class="rotulo">{{ $t['origem'] }}</span>{{ $origem->numero }}/{{ $origem->serie }}
                @endif
            </td>
        </tr>
    </table>

    <table class="linhas">
        <thead>
            <tr>
                <th style="width:11%">{{ $t['item'] }}</th>
                <th>{{ $t['descricao'] }}</th>
                <th class="d" style="width:9%">{{ $t['qtd'] }}</th>
                <th style="width:5%;padding-left:6px">{{ $t['un'] }}</th>
                <th class="d" style="width:12%">{{ $t['preco'] }}</th>
                @if($temDesconto)<th class="d" style="width:7%">{{ $t['desc'] }}</th>@endif
                <th class="d" style="width:7%">{{ $t['iva'] }}</th>
                <th class="d" style="width:13%">{{ $t['valor'] }}</th>
            </tr>
        </thead>
        <tbody>
            @foreach($linhas as $l)
                <tr>
                    <td>{{ $l->codigo }}</td>
                    <td>{{ $l->descricao }}</td>
                    <td class="d nowrap">{{ $n($l->quantidade) }}</td>
                    <td style="padding-left:6px">{{ $l->unidade }}</td>
                    <td class="d nowrap">{{ $n($l->preco) }}</td>
                    @if($temDesconto)<td class="d nowrap">{{ $n($l->desconto_pct) }}</td>@endif
                    <td class="d nowrap">{{ $n($l->taxa_iva) }}</td>
                    <td class="d nowrap">{{ $n($l->valor) }}</td>
                </tr>
                @foreach(array_filter(array_map('trim', preg_split('/\R/', (string) $l->detalhes))) as $detalhe)
                    <tr class="detalhe">
                        <td></td>
                        <td colspan="{{ $temDesconto ? 7 : 6 }}">{{ $detalhe }}</td>
                    </tr>
                @endforeach
            @endforeach
        </tbody>
    </table>

    @if($doc->anulado())
        <div class="anulacao">{{ str_replace([':data', ':motivo'], [$doc->anulado_em?->format('Y-m-d'), $doc->motivo_anulacao], $t['motivo_anulacao']) }}</div>
    @endif

    <table class="fundo">
        <tr>
            <td style="width:56%;padding-right:22px">
                <p class="processado">{{ $t['processado'] }}</p>
                <p class="impostos-titulo">{{ $t['impostos'] }}</p>
                <table class="impostos">
                    <thead>
                        <tr>
                            <th>{{ $t['taxa'] }}</th>
                            <th class="d">{{ $t['incidencia'] }}</th>
                            <th class="d">{{ $t['total_imposto'] }}</th>
                            <th style="padding-left:10px">{{ $t['isencao'] }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($calculo['impostos'] as $g)
                            <tr>
                                <td>IVA ({{ $n($g['taxa']) }})</td>
                                <td class="d">{{ $n($g['incidencia']) }}</td>
                                <td class="d">{{ $n($g['iva']) }}</td>
                                <td style="padding-left:10px">{{ $g['motivo'] }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>

                @if(filled($fat['banco']))
                    <div class="banco">
                        <strong>{{ $t['banco'] }}:</strong>
                        @foreach(array_filter(array_map('trim', preg_split('/\R/', (string) $fat['banco']))) as $linha)
                            {{ $linha }}<br>
                        @endforeach
                    </div>
                @endif

                @if(filled($doc->notas))
                    <div class="notas">{!! nl2br(e($doc->notas)) !!}</div>
                @endif
            </td>
            <td style="width:44%">
                <table class="totais">
                    <tr><td>{{ $t['mercadoria'] }}</td><td class="d">{{ $n($doc->subtotal) }}</td></tr>
                    <tr><td>{{ $t['descontos'] }}</td><td class="d">{{ $n($doc->desconto) }}</td></tr>
                    <tr><td>{{ $t['iva_total'] }}</td><td class="d">{{ $n($doc->iva) }}</td></tr>
                    <tr class="total"><td>{{ $t['total'] }} ( {{ $moeda }} )</td><td class="d">{{ $n($doc->total) }}</td></tr>
                    @if($doc->moeda !== 'MZN')
                        <tr class="total-mt"><td>{{ $t['total'] }} ( MT )</td><td class="d">{{ $n($doc->total_mzn) }}</td></tr>
                    @endif
                </table>
            </td>
        </tr>
    </table>

    @if(filled($fat['rodape']))
        <p class="rodape">{{ $fat['rodape'] }}</p>
    @endif
</body>
</html>
