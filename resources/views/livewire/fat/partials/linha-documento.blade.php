{{-- One document as a table row (lists and the panel). Expects $d (FatDocumento). --}}
@php
    [$rotulo, $tom] = \App\Models\FatDocumento::SITUACOES[$d->situacao()];
    $moedaDoc = \App\Services\FatPdf::moeda($d->moeda);
@endphp
<tr data-clickable wire:key="doc-{{ $d->id }}" onclick="Livewire.navigate('{{ route('fat.documentos.ver', $d) }}')">
    <td data-rotulo="Documento">
        <span style="color:var(--text-strong);font-weight:var(--weight-medium)" class="num">{{ $d->referencia() }}</span>
    </td>
    <td data-rotulo="Data"><span class="num" style="font-size:var(--text-xs)">{{ $d->data->format('d/m/Y') }}</span></td>
    <td data-rotulo="Cliente">
        <span style="display:flex;flex-direction:column;min-width:0">
            <span style="color:var(--text-strong)">{{ $d->cliente_nome }}</span>
            @if($d->cliente_nuit)<span style="font-size:var(--text-xs);color:var(--text-muted)">NUIT {{ $d->cliente_nuit }}</span>@endif
        </span>
    </td>
    <td data-rotulo="Total" class="u-text-right">
        <span class="num" style="color:var(--text-strong)">{{ number_format((float) $d->total, 2, ',', '.') }} {{ $moedaDoc }}</span>
        @if($d->tipo === \App\Models\FatDocumento::FATURA && $d->emitido() && $d->emAberto() > 0 && (float) $d->liquidado > 0)
            <span style="display:block;font-size:var(--text-xs);color:var(--text-muted)" class="num">falta {{ number_format($d->emAberto(), 2, ',', '.') }}</span>
        @endif
    </td>
    <td data-rotulo="Situação"><x-ui.tag :tone="$tom">{{ $rotulo }}</x-ui.tag>
        @if($d->tipo === \App\Models\FatDocumento::RECIBO && $d->emitido())
            <x-ui.tag :tone="$d->temComprovativo() ? 'success' : 'warning'">{{ $d->temComprovativo() ? 'Com borderô' : 'Sem borderô' }}</x-ui.tag>
        @endif
    </td>
    <td data-rotulo="" class="u-text-right" onclick="event.stopPropagation()">
        @unless($d->rascunho())
            <a class="icon-btn icon-btn--ghost icon-btn--sm" href="{{ route('fat.documentos.pdf', $d) }}" target="_blank" rel="noopener" title="Abrir o PDF" aria-label="Abrir o PDF de {{ $d->referencia() }}">
                <x-ui.icon name="file-text" size="15" />
            </a>
            @include('livewire.fat.partials.imprimir-baixar', ['url' => route('fat.documentos.pdf', $d), 'formato' => 'icones', 'nome' => $d->referencia()])
        @endunless
    </td>
</tr>
