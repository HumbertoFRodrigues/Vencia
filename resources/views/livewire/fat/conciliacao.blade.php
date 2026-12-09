@php
    use App\Livewire\Fat\Conciliacao;
    use App\Models\FatDocumento;
    use App\Services\FatPdf;

    $fmt = fn ($v) => number_format((float) $v, 2, ',', '.');
    $percentagem = $faturado > 0 ? min(100, round($recebido / $faturado * 100)) : 0;
@endphp
<div class="pilha fat-pagina">
    <x-ui.page-header eyebrow="Pagas e por pagar" title="Conciliação">
        <x-slot:actions>
            @include('livewire.fat.partials.imprimir-baixar', ['url' => $urlPdf])
            <x-ui.button icon="download" wire:click="exportar">Exportar para Excel</x-ui.button>
            <a class="btn btn--primary btn--md" href="{{ route('fat.recibos.novo') }}" wire:navigate><x-ui.icon name="receipt" size="15" class="btn__icon" /> Registar recebimento</a>
        </x-slot:actions>
    </x-ui.page-header>

    <div class="filtros">
        <div class="field__select-wrap" style="min-width:120px">
            <select class="field__select" wire:model.live="ano" aria-label="Ano">
                <option value="todos">Todos os anos</option>
                @foreach($anos as $a)<option value="{{ $a }}">{{ $a }}</option>@endforeach
            </select>
            <x-ui.icon name="chevron-down" size="15" color="var(--text-faint)" class="field__select-chevron" />
        </div>
        <div class="field__select-wrap" style="min-width:150px">
            <select class="field__select" wire:model.live="mes" aria-label="Mês">
                <option value="">Todos os meses</option>
                @foreach(Conciliacao::MESES as $n => $nomeMes)<option value="{{ $n }}">{{ $nomeMes }}</option>@endforeach
            </select>
            <x-ui.icon name="chevron-down" size="15" color="var(--text-faint)" class="field__select-chevron" />
        </div>
        <div class="field__select-wrap" style="flex:1;min-width:200px;max-width:360px">
            <select class="field__select" wire:model.live="cliente" aria-label="Cliente">
                <option value="">Todos os clientes</option>
                @foreach($clientes as $cl)<option value="{{ $cl->id }}">{{ $cl->nome }}</option>@endforeach
            </select>
            <x-ui.icon name="chevron-down" size="15" color="var(--text-faint)" class="field__select-chevron" />
        </div>
    </div>

    <div class="tile-grid">
        <x-ui.stat-card label="Faturado" :value="$fmt($faturado).' MT'" icon="file-text" :footnote="$contagens['todas'].' '.($contagens['todas'] === 1 ? 'fatura' : 'faturas')" />
        <x-ui.stat-card label="Recebido" :value="$fmt($recebido).' MT'" icon="banknote" tone="in" :footnote="$percentagem.'% do faturado'" />
        <x-ui.stat-card label="Por receber" :value="$fmt($emFalta).' MT'" icon="hand-coins" :tone="$emFalta > 0 ? 'out' : 'neutral'" :footnote="$contagens['abertas'].' em aberto'.($contagens['vencidas'] ? ', '.$contagens['vencidas'].' já '.($contagens['vencidas'] === 1 ? 'vencida' : 'vencidas') : '')" />
    </div>

    <div class="fat-progresso" role="img" aria-label="{{ $percentagem }}% do faturado já foi recebido">
        <span style="width:{{ $percentagem }}%"></span>
    </div>

    @if($semBordero > 0)
        <x-ui.alert-banner tone="warning" title="{{ $semBordero }} {{ $semBordero === 1 ? 'recibo ainda não tem' : 'recibos ainda não têm' }} o borderô guardado">
            Para conferir com o extrato do banco, convém cada recebimento ter o seu talão.
            <a href="{{ route('fat.recibos', ['tab' => 'sem_bordero']) }}" wire:navigate>Ver esses recibos</a>
        </x-ui.alert-banner>
    @endif

    <x-ui.tabs :active="$tab" :tabs="[
        ['id' => 'todas', 'label' => 'Todas', 'count' => $contagens['todas']],
        ['id' => 'abertas', 'label' => 'Por receber', 'count' => $contagens['abertas']],
        ['id' => 'parciais', 'label' => 'Parciais', 'count' => $contagens['parciais']],
        ['id' => 'vencidas', 'label' => 'Vencidas', 'count' => $contagens['vencidas']],
        ['id' => 'pagas', 'label' => 'Pagas', 'count' => $contagens['pagas']],
    ]" />

    <x-ui.card :padding="0">
        <x-ui.data-table class="tabela-cartoes"
            :columns="[['header' => 'Fatura'], ['header' => 'Data'], ['header' => 'Cliente'], ['header' => 'Total', 'align' => 'right'], ['header' => 'Recebido', 'align' => 'right'], ['header' => 'Falta', 'align' => 'right'], ['header' => 'Situação'], ['header' => 'Recibos']]"
            :empty="$lista->isEmpty()"
        >
            @foreach($lista as $f)
                @php
                    [$rotulo, $tom] = FatDocumento::SITUACOES[$f->situacao()];
                    $mf = FatPdf::moeda($f->moeda);
                    $recibos = Conciliacao::recibosDe($f);
                @endphp
                <tr data-clickable wire:key="cc-{{ $f->id }}" onclick="Livewire.navigate('{{ route('fat.documentos.ver', $f) }}')">
                    <td data-rotulo="Fatura"><span class="num" style="color:var(--text-strong);font-weight:var(--weight-medium)">{{ $f->referencia() }}</span></td>
                    <td data-rotulo="Data"><span class="num" style="font-size:var(--text-xs)">{{ $f->data->format('d/m/Y') }}</span></td>
                    <td data-rotulo="Cliente"><span style="color:var(--text-strong)">{{ $f->cliente_nome }}</span></td>
                    <td data-rotulo="Total" class="u-text-right"><span class="num">{{ $fmt($f->total) }} {{ $mf }}</span></td>
                    <td data-rotulo="Recebido" class="u-text-right"><span class="num" style="color:var(--money-in)">{{ $fmt($f->liquidado) }}</span></td>
                    <td data-rotulo="Falta" class="u-text-right"><span class="num" style="{{ $f->emAberto() > 0 ? 'color:var(--text-strong);font-weight:var(--weight-medium)' : 'color:var(--text-faint)' }}">{{ $f->emAberto() > 0 ? $fmt($f->emAberto()) : '—' }}</span></td>
                    <td data-rotulo="Situação"><x-ui.tag :tone="$tom">{{ $rotulo }}</x-ui.tag></td>
                    <td data-rotulo="Recibos" onclick="event.stopPropagation()">
                        @forelse($recibos as $lq)
                            <a class="fat-recibo-ref" href="{{ route('fat.documentos.ver', $lq->recibo) }}" wire:navigate title="{{ $lq->recibo->temComprovativo() ? 'Com borderô guardado' : 'Sem borderô' }}">
                                <span class="fat-ponto {{ $lq->recibo->temComprovativo() ? 'fat-ponto--ok' : 'fat-ponto--falta' }}" aria-hidden="true"></span>{{ $lq->recibo->referencia() }}
                            </a>
                        @empty
                            @if($f->emAberto() > 0)
                                <a class="link-like" href="{{ route('fat.recibos.novo', ['cliente' => $f->fat_cliente_id, 'fatura' => $f->id]) }}" wire:navigate>Receber</a>
                            @endif
                        @endforelse
                    </td>
                </tr>
            @endforeach
            <x-slot:emptyState>
                <x-ui.empty-state icon="search-x" title="Sem faturas neste filtro" description="Muda o ano, o mês ou o cliente. Só entram faturas já emitidas." />
            </x-slot:emptyState>
        </x-ui.data-table>
        <x-ui.pagination :paginator="$lista" />
    </x-ui.card>

    <p class="pessoal-muted"><span class="fat-ponto fat-ponto--ok" aria-hidden="true"></span> recibo com borderô guardado &nbsp; <span class="fat-ponto fat-ponto--falta" aria-hidden="true"></span> recibo sem borderô. Os totais em MT usam o câmbio com que cada fatura foi emitida.</p>
</div>
