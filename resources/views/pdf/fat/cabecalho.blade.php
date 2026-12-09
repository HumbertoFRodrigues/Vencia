{{-- Top of every invoicing PDF: the issuing company on the left, who it is addressed to on the right.
     Expects $empresa, $fat, $logo, $t and the addressee in $paraNome / $paraMorada. --}}
<table class="topo">
    <tr>
        <td class="emitente">
            @if($logo)
                <img src="{{ $logo }}" class="logo" alt="">
            @else
                <p class="empresa-nome">{{ $empresa['nome'] ?? '' }}</p>
            @endif
            @if($logo && ! empty($empresa['nome']))
                <p><strong>{{ $empresa['nome'] }}</strong></p>
            @endif
            @if(filled($fat['nuit']))
                <p>{{ $t['nuit'] }}: {{ $fat['nuit'] }}</p>
            @endif
            @foreach(array_filter(array_map('trim', preg_split('/\R/', (string) $fat['morada']))) as $linha)
                <p>{{ $linha }}</p>
            @endforeach
            @foreach(array_filter(array_map('trim', preg_split('/\R/', (string) $fat['contactos']))) as $linha)
                <p>{{ $linha }}</p>
            @endforeach
        </td>
        <td class="destinatario">
            @unless($semDestinatario ?? false)
            {{ $t['saudacao'] }}<br>
            <strong>{{ $paraNome }}</strong><br>
            @foreach(array_filter(array_map('trim', preg_split('/\R/', (string) $paraMorada))) as $linha)
                {{ $linha }}<br>
            @endforeach
            @endunless
        </td>
    </tr>
</table>
