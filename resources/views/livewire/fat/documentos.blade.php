@php
    use App\Models\FatDocumento;

    [$singular, $plural] = FatDocumento::TIPOS[$tipo];
    $novaRota = match ($tipo) {
        FatDocumento::FATURA => route('fat.faturas.nova'),
        FatDocumento::PROFORMA => route('fat.proformas.nova'),
        default => route('fat.recibos.novo'),
    };
    $novoTexto = match ($tipo) {
        FatDocumento::FATURA => 'Nova fatura',
        FatDocumento::PROFORMA => 'Nova pro forma',
        default => 'Registar recebimento',
    };
    $tabs = [['id' => 'todos', 'label' => 'Todos', 'count' => $contagens['todos']]];
    if ($tipo !== FatDocumento::RECIBO) {
        $tabs[] = ['id' => 'rascunho', 'label' => 'Rascunhos', 'count' => $contagens['rascunho']];
    }
    if ($tipo === FatDocumento::FATURA) {
        $tabs[] = ['id' => 'aberto', 'label' => 'Por receber', 'count' => $contagens['aberto']];
    }
    if ($tipo === FatDocumento::RECIBO) {
        $tabs[] = ['id' => 'sem_bordero', 'label' => 'Sem borderô', 'count' => $contagens['sem_bordero']];
    }
    $tabs[] = ['id' => 'anulado', 'label' => 'Anulados', 'count' => $contagens['anulado']];
@endphp
<div class="pilha fat-pagina">
    <x-ui.page-header :eyebrow="$contagens['todos'].' '.mb_strtolower($contagens['todos'] === 1 ? $singular : $plural)" :title="$plural">
        <x-slot:actions>
            <a class="btn btn--primary btn--md" href="{{ $novaRota }}" wire:navigate><x-ui.icon name="plus" size="15" class="btn__icon" /> {{ $novoTexto }}</a>
        </x-slot:actions>
    </x-ui.page-header>

    <div class="filtros">
        <x-ui.tabs style="flex:1;min-width:260px" :active="$tab" :tabs="$tabs" />
        <x-ui.search-input width="260" wire:model.live.debounce.300ms="q" placeholder="Número, cliente ou NUIT" :shortcut="null" />
    </div>

    <x-ui.card :padding="0">
        <x-ui.data-table class="tabela-cartoes"
            :columns="[
                ['header' => 'Documento'], ['header' => 'Data'], ['header' => 'Cliente'],
                ['header' => 'Total', 'align' => 'right'], ['header' => 'Situação'], ['header' => ''],
            ]"
            :empty="$lista->isEmpty()"
        >
            @foreach($lista as $d)
                @include('livewire.fat.partials.linha-documento', ['d' => $d])
            @endforeach
            <x-slot:emptyState>
                @if(trim($q) !== '' || $tab !== 'todos')
                    <x-ui.empty-state icon="search-x" title="Sem resultados" description="Nenhum documento corresponde ao filtro." />
                @else
                    <x-ui.empty-state icon="file-text" :title="'Ainda não há '.mb_strtolower($plural)" description="Os documentos emitidos ficam aqui, numerados por ordem.">
                        <x-slot:action>
                            <a class="btn btn--primary btn--sm" href="{{ $novaRota }}" wire:navigate>{{ $novoTexto }}</a>
                        </x-slot:action>
                    </x-ui.empty-state>
                @endif
            </x-slot:emptyState>
        </x-ui.data-table>
        <x-ui.pagination :paginator="$lista" />
    </x-ui.card>
</div>
