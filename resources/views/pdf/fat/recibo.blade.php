{{-- Receipt: what a client paid and which invoices it settles (App\Services\FatPdf::documento). --}}
@php
    $moeda = \App\Services\FatPdf::moeda($doc->moeda);
@endphp
<!DOCTYPE html>
<html lang="{{ $idioma }}">
<head>
    <meta charset="utf-8">
    <title>{{ $t['RC'] }} {{ $doc->numero }}/{{ $doc->serie }}</title>
    @include('pdf.fat.estilos')
</head>
<body>
    @if($doc->anulado())
        <div class="marca">{{ $t['anulado'] }}</div>
    @endif

    @include('pdf.fat.cabecalho', ['paraNome' => $doc->cliente_nome, 'paraMorada' => $doc->cliente_morada])

    <p class="via">{{ $t[$via] }}</p>
    <p class="titulo">{{ $t['RC'] }} {{ $t['n'] }} {{ $doc->numero }}/{{ $doc->serie }}</p>
    <div class="regua"></div>

    <table class="campos">
        <tr>
            <td><span class="rotulo">{{ $t['v_nuit'] }}</span>{{ $doc->cliente_nuit ?: '—' }}</td>
            <td><span class="rotulo">{{ $t['data'] }}</span>{{ $doc->data->format('Y-m-d') }}</td>
            <td><span class="rotulo">{{ $t['moeda'] }}</span>{{ $doc->moeda }}</td>
            <td><span class="rotulo">{{ $t['meio'] }}</span>{{ $doc->meio_pagamento ? ($t['meios'][$doc->meio_pagamento] ?? $doc->meio_pagamento) : '—' }}</td>
            <td><span class="rotulo">{{ $t['referencia'] }}</span>{{ $doc->referencia_pagamento ?: '—' }}</td>
        </tr>
    </table>

    <p class="frase">{{ $t['recebemos'] }} <strong>{{ $n($doc->total) }} {{ $moeda }}</strong>. {{ $t['para_pagamento'] }}</p>

    <table class="linhas">
        <thead>
            <tr>
                <th>{{ $t['doc'] }}</th>
                <th>{{ $t['data'] }}</th>
                <th class="d">{{ $t['valor_doc'] }}</th>
                <th class="d">{{ $t['recebido'] }} ( {{ $moeda }} )</th>
                <th class="d">{{ $t['aberto'] }}</th>
            </tr>
        </thead>
        <tbody>
            @foreach($liquidacoes as $l)
                @php
                    $f = $l->fatura;
                    $moedaFatura = \App\Services\FatPdf::moeda($f->moeda);
                @endphp
                <tr>
                    <td>{{ $f->tipo }} {{ $f->numero }}/{{ $f->serie }}</td>
                    <td>{{ $f->data->format('Y-m-d') }}</td>
                    <td class="d nowrap">{{ $n($f->total) }} {{ $moedaFatura }}</td>
                    <td class="d nowrap">{{ $n($l->valor) }}</td>
                    <td class="d nowrap">{{ $n($l->aberto_depois) }} {{ $moedaFatura }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    @if($doc->anulado())
        <div class="anulacao">{{ str_replace([':data', ':motivo'], [$doc->anulado_em?->format('Y-m-d'), $doc->motivo_anulacao], $t['motivo_anulacao']) }}</div>
    @endif

    <table class="fundo">
        <tr>
            <td style="width:50%;padding-right:22px">
                @if(filled($doc->notas))
                    <div class="notas" style="margin-top:0">{!! nl2br(e($doc->notas)) !!}</div>
                @endif
                <p style="margin-top:44px;font-size:10px">{{ $t['cumprimentos'] }}</p>
            </td>
            <td style="width:50%">
                <table class="recebido">
                    <tr class="grande"><td>{{ $t['total_recebido'] }} ( {{ $moeda }} )</td><td class="d">{{ $n($doc->total) }}</td></tr>
                    @if($doc->moeda !== 'MZN')
                        <tr><td>{{ $t['total_recebido'] }} ( MT )</td><td class="d">{{ $n($doc->total_mzn) }}</td></tr>
                    @endif
                </table>
            </td>
        </tr>
    </table>

    <p class="rodape">{{ $t['processado'] }}</p>
</body>
</html>
