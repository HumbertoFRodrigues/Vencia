{{-- "Imprimir" and "Descarregar" for one of our PDFs. Expects $url (the PDF, opened inline) and, optionally,
     $formato: "icones" for a table row, "sm" or "md" (default) for buttons; $nome for the screen-reader label. --}}
@php
    $formato = $formato ?? 'md';
    $nome = $nome ?? 'o documento';
    $baixar = $url.(str_contains($url, '?') ? '&' : '?').'descarregar=1';
@endphp
@if($formato === 'icones')
    <button type="button" class="icon-btn icon-btn--ghost icon-btn--sm" onclick="venciaImprimir(@js($url))" title="Imprimir" aria-label="Imprimir {{ $nome }}"><x-ui.icon name="printer" size="15" /></button>
    <a class="icon-btn icon-btn--ghost icon-btn--sm" href="{{ $baixar }}" title="Descarregar o PDF" aria-label="Descarregar {{ $nome }}"><x-ui.icon name="download" size="15" /></a>
@else
    <button type="button" class="btn btn--secondary btn--{{ $formato }}" onclick="venciaImprimir(@js($url))"><x-ui.icon name="printer" size="15" class="btn__icon" /> Imprimir</button>
    <a class="btn btn--secondary btn--{{ $formato }}" href="{{ $baixar }}"><x-ui.icon name="download" size="15" class="btn__icon" /> Descarregar</a>
@endif
