{{-- An internal listing in Portuguese (reconciliation, receivables), in the look of the other invoicing PDFs.
     Expects $titulo, $subtitulo, $colunas ([texto, 'd' when right-aligned]), $linhas (each a list of cells, or
     ['grupo' => texto] for a heading row), $totais ([rotulo, valor]) and $nota. See App\Services\FatPdf::relatorio. --}}
<!DOCTYPE html>
<html lang="pt">
<head>
    <meta charset="utf-8">
    <title>{{ $titulo }}</title>
    @include('pdf.fat.estilos')
    <style>
        .linhas td, .linhas th { font-size: 8px; }
        .grupo td { font-weight: bold; background: #f1f3f6; padding-top: 5px; padding-bottom: 5px; }
    </style>
</head>
<body>
    @include('pdf.fat.cabecalho', ['paraNome' => '', 'paraMorada' => '', 'semDestinatario' => true])

    <p class="via">&nbsp;</p>
    <p class="titulo">{{ $titulo }}</p>
    <div class="regua"></div>

    <table class="campos">
        <tr>
            <td colspan="4"><span class="rotulo">Período / filtro</span>{{ $subtitulo }}</td>
            <td><span class="rotulo">Emitido em</span>{{ now()->format('d/m/Y H:i') }}</td>
        </tr>
    </table>

    <table class="linhas">
        <thead>
            <tr>
                @foreach($colunas as [$texto, $classe])
                    <th class="{{ $classe }}">{{ $texto }}</th>
                @endforeach
            </tr>
        </thead>
        <tbody>
            @forelse($linhas as $linha)
                @if(isset($linha['grupo']))
                    <tr class="grupo"><td colspan="{{ count($colunas) }}">{{ $linha['grupo'] }}</td></tr>
                @else
                    <tr>
                        @foreach($linha as $i => $celula)
                            <td class="{{ $colunas[$i][1] }} {{ $colunas[$i][1] === 'd' ? 'nowrap' : '' }}">{{ $celula }}</td>
                        @endforeach
                    </tr>
                @endif
            @empty
                <tr><td colspan="{{ count($colunas) }}">Sem faturas para mostrar.</td></tr>
            @endforelse
        </tbody>
    </table>

    <table class="fundo">
        <tr>
            <td style="width:45%;vertical-align:top;font-size:8px;color:#5a5f6b">{{ $nota }}</td>
            <td style="width:55%">
                <table class="recebido">
                    @foreach($totais as $i => [$rotulo, $valor])
                        <tr class="{{ $i === count($totais) - 1 ? 'grande' : '' }}"><td>{{ $rotulo }}</td><td class="d">{{ $valor }}</td></tr>
                    @endforeach
                </table>
            </td>
        </tr>
    </table>

    <p class="rodape">Documento processado por computador</p>
</body>
</html>
