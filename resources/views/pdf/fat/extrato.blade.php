{{-- A client's open invoices, with totals in meticais (App\Services\FatPdf::extrato). --}}
@php
    $totalMt = $faturas->sum(fn ($f) => (float) $f->total_mzn);
    $abertoMt = $faturas->sum(fn ($f) => round($f->emAberto() * (float) $f->cambio, 2));
@endphp
<!DOCTYPE html>
<html lang="{{ $idioma }}">
<head>
    <meta charset="utf-8">
    <title>{{ $t['extrato'] }} — {{ $cliente->nome }}</title>
    @include('pdf.fat.estilos')
</head>
<body>
    @include('pdf.fat.cabecalho', ['paraNome' => $cliente->nome, 'paraMorada' => $cliente->morada])

    <p class="via">&nbsp;</p>
    <p class="titulo">{{ $t['extrato'] }}</p>
    <div class="regua"></div>

    <table class="campos">
        <tr>
            <td><span class="rotulo">{{ $t['v_nuit'] }}</span>{{ $cliente->nuit ?: '—' }}</td>
            <td colspan="3"><span class="rotulo">{{ $t['data'] }}</span>{{ str_replace(':data', $ate->format('Y-m-d'), $t['extrato_ate']) }}</td>
            <td><span class="rotulo">{{ $t['moeda'] }}</span>{{ $t['valores_em'] }}</td>
        </tr>
    </table>

    <table class="linhas">
        <thead>
            <tr>
                <th>{{ $t['doc'] }}</th>
                <th>{{ $t['data'] }}</th>
                <th>{{ $t['vencimento'] }}</th>
                <th>{{ $t['moeda'] }}</th>
                <th class="d">{{ $t['cambio'] }}</th>
                <th class="d">{{ $t['valor_total'] }}</th>
                <th class="d">{{ $t['valor_aberto'] }}</th>
            </tr>
        </thead>
        <tbody>
            @forelse($faturas as $f)
                <tr>
                    <td>{{ $f->tipo }} {{ $f->numero }}/{{ $f->serie }}</td>
                    <td>{{ $f->data->format('Y-m-d') }}</td>
                    <td>{{ $f->vencimento?->format('Y-m-d') ?? '—' }}</td>
                    <td>{{ $f->moeda }}</td>
                    <td class="d">{{ $f->moeda === 'MZN' ? '—' : rtrim(rtrim($n($f->cambio, 4), '0'), '.,') }}</td>
                    <td class="d nowrap">{{ $n($f->total_mzn) }}</td>
                    <td class="d nowrap">{{ $n(round($f->emAberto() * (float) $f->cambio, 2)) }}</td>
                </tr>
            @empty
                <tr><td colspan="7">{{ $t['sem_abertos'] }}</td></tr>
            @endforelse
        </tbody>
    </table>

    <table class="fundo">
        <tr>
            <td style="width:50%"></td>
            <td style="width:50%">
                <table class="recebido">
                    <tr><td>{{ $t['valor_total'] }} ( MT )</td><td class="d">{{ $n($totalMt) }}</td></tr>
                    <tr class="grande"><td>{{ $t['valor_aberto'] }} ( MT )</td><td class="d">{{ $n($abertoMt) }}</td></tr>
                </table>
            </td>
        </tr>
    </table>

    <p class="rodape">{{ $t['processado'] }}</p>
</body>
</html>
