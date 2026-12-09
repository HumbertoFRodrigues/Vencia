@php
    use App\Models\FatDocumento;
    use App\Services\FatPdf;

    $fmt = fn ($v) => number_format((float) $v, 2, ',', '.');
@endphp
<div class="pilha fat-pagina">
    <x-ui.page-header :eyebrow="$nFaturas.' '.($nFaturas === 1 ? 'fatura em aberto' : 'faturas em aberto')" title="Por receber">
        <x-slot:actions>
            @include('livewire.fat.partials.imprimir-baixar', ['url' => route('fat.em-aberto.pdf')])
            <a class="btn btn--primary btn--md" href="{{ route('fat.recibos.novo') }}" wire:navigate><x-ui.icon name="receipt" size="15" class="btn__icon" /> Registar recebimento</a>
        </x-slot:actions>
    </x-ui.page-header>

    <div class="tile-grid">
        <x-ui.stat-card label="Total por receber" :value="$fmt($total).' MT'" icon="hand-coins" footnote="faturas noutras moedas ao câmbio de emissão" />
        <x-ui.stat-card label="Já vencido" :value="$fmt($vencido).' MT'" icon="circle-alert" :tone="$vencido > 0 ? 'out' : 'neutral'" />
        <x-ui.stat-card label="Clientes com dívida" :value="$grupos->count()" icon="users" />
    </div>

    @forelse($grupos as $g)
        <x-ui.card :title="$g['cliente']" :subtitle="$fmt($g['total']).' MT por receber'.($g['vencido'] > 0 ? ' · '.$fmt($g['vencido']).' MT já vencidos' : '')" :padding="0" wire:key="grupo-{{ $g['clienteId'] }}">
            <x-slot:action>
                <span style="display:flex;gap:8px;flex-wrap:wrap">
                    <a class="btn btn--secondary btn--sm" href="{{ route('fat.clientes.extrato', $g['clienteId']) }}" target="_blank" rel="noopener"><x-ui.icon name="file-text" size="15" class="btn__icon" /> Extrato</a>
                    @include('livewire.fat.partials.imprimir-baixar', ['url' => route('fat.clientes.extrato', $g['clienteId']), 'formato' => 'icones', 'nome' => 'o extrato de '.$g['cliente']])
                    <a class="btn btn--secondary btn--sm" href="{{ route('fat.recibos.novo', ['cliente' => $g['clienteId']]) }}" wire:navigate><x-ui.icon name="receipt" size="15" class="btn__icon" /> Receber</a>
                </span>
            </x-slot:action>
            <x-ui.data-table class="tabela-cartoes" :columns="[['header' => 'Fatura'], ['header' => 'Data'], ['header' => 'Vencimento'], ['header' => 'Total', 'align' => 'right'], ['header' => 'Falta receber', 'align' => 'right'], ['header' => 'Situação']]">
                @foreach($g['faturas'] as $f)
                    @php
                        [$rotulo, $tom] = FatDocumento::SITUACOES[$f->situacao()];
                        $mf = FatPdf::moeda($f->moeda);
                    @endphp
                    <tr data-clickable wire:key="ab-{{ $f->id }}" onclick="Livewire.navigate('{{ route('fat.documentos.ver', $f) }}')">
                        <td data-rotulo="Fatura"><span class="num" style="color:var(--text-strong);font-weight:var(--weight-medium)">{{ $f->referencia() }}</span></td>
                        <td data-rotulo="Data"><span class="num" style="font-size:var(--text-xs)">{{ $f->data->format('d/m/Y') }}</span></td>
                        <td data-rotulo="Vencimento"><span class="num" style="font-size:var(--text-xs)">{{ $f->vencimento?->format('d/m/Y') ?? '—' }}</span></td>
                        <td data-rotulo="Total" class="u-text-right"><span class="num">{{ $fmt($f->total) }} {{ $mf }}</span></td>
                        <td data-rotulo="Falta receber" class="u-text-right"><span class="num" style="color:var(--text-strong)">{{ $fmt($f->emAberto()) }} {{ $mf }}</span></td>
                        <td data-rotulo="Situação"><x-ui.tag :tone="$tom">{{ $rotulo }}</x-ui.tag></td>
                    </tr>
                @endforeach
            </x-ui.data-table>
        </x-ui.card>
    @empty
        <x-ui.card>
            <x-ui.empty-state icon="circle-check" title="Nada por receber" description="Todas as faturas emitidas estão pagas." />
        </x-ui.card>
    @endforelse
</div>
