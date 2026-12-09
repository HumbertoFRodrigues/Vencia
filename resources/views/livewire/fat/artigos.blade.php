@php
    $fmt = fn ($v) => number_format((float) $v, 2, ',', '.');
@endphp
<div class="pilha fat-pagina">
    <x-ui.page-header :eyebrow="$total.' '.($total === 1 ? 'serviço' : 'serviços')" title="Serviços">
        <x-slot:actions>
            <x-ui.button variant="primary" icon="plus" wire:click="novo">Novo serviço</x-ui.button>
        </x-slot:actions>
    </x-ui.page-header>

    <div class="filtros">
        <x-ui.search-input width="300" wire:model.live.debounce.300ms="q" placeholder="Código ou descrição" :shortcut="null" />
    </div>

    <x-ui.card :padding="0">
        <x-ui.data-table class="tabela-cartoes"
            :columns="[['header' => 'Código'], ['header' => 'Descrição'], ['header' => 'Un'], ['header' => 'Preço ('.$moeda.')', 'align' => 'right'], ['header' => 'IVA %', 'align' => 'right']]"
            :empty="$artigos->isEmpty()"
        >
            @foreach($artigos as $a)
                <tr data-clickable wire:key="art-{{ $a->id }}" wire:click="editar({{ $a->id }})" style="{{ $a->activo ? '' : 'opacity:.55' }}">
                    <td data-rotulo="Código"><span class="num" style="font-size:var(--text-xs)">{{ $a->codigo ?: '—' }}</span></td>
                    <td data-rotulo="Descrição"><span style="color:var(--text-strong)">{{ $a->descricao }}{{ $a->activo ? '' : ' (desactivado)' }}</span></td>
                    <td data-rotulo="Unidade">{{ $a->unidade }}</td>
                    <td data-rotulo="Preço" class="u-text-right"><span class="num" style="color:var(--text-strong)">{{ $fmt($a->preco) }}</span></td>
                    <td data-rotulo="IVA %" class="u-text-right"><span class="num">{{ rtrim(rtrim(number_format((float) $a->taxa_iva, 2, ',', '.'), '0'), ',') }}</span></td>
                </tr>
            @endforeach
            <x-slot:emptyState>
                @if(trim($q) !== '')
                    <x-ui.empty-state icon="search-x" title="Sem resultados" description="Nenhum serviço corresponde à pesquisa." />
                @else
                    <x-ui.empty-state icon="package" title="Ainda não há serviços" description="Guarda aqui o que faturas sempre: ao escolher numa fatura, a descrição, o preço e o IVA ficam preenchidos.">
                        <x-slot:action><x-ui.button variant="primary" size="sm" icon="plus" wire:click="novo">Novo serviço</x-ui.button></x-slot:action>
                    </x-ui.empty-state>
                @endif
            </x-slot:emptyState>
        </x-ui.data-table>
        <x-ui.pagination :paginator="$artigos" />
    </x-ui.card>

    @if($aberto)
        <x-ui.dialog :title="$editandoId ? 'Editar serviço' : 'Novo serviço'" width="520" wire:click="$set('aberto', false)">
            <x-slot:close><x-ui.icon-button icon="x" label="Fechar" wire:click="$set('aberto', false)" /></x-slot:close>
            <form wire:submit="guardar" class="pilha pilha--12">
                <div class="grelha-campos">
                    <x-ui.input label="Código (opcional)" wire:model="codigo" placeholder="INS-001" :error="$errors->first('codigo')" />
                    <x-ui.input label="Unidade" wire:model="unidade" placeholder="UN" :error="$errors->first('unidade')" />
                </div>
                <x-ui.input label="Descrição" wire:model="descricao" placeholder="Inspection and Sampling Copper Concentrate" :error="$errors->first('descricao')" />
                <div class="grelha-campos">
                    <x-ui.input label="Preço habitual" wire:model="preco" inputmode="decimal" :suffix="$moeda" hint="Pode ser mudado em cada fatura." :error="$errors->first('preco')" />
                    <x-ui.input label="IVA" wire:model="taxaIva" inputmode="decimal" suffix="%" hint="0 = isento." :error="$errors->first('taxaIva')" />
                </div>
                @if($editandoId)
                    <label style="display:flex;gap:8px;align-items:center;font-size:var(--text-sm)"><input type="checkbox" wire:model="activo"> Activo (aparece ao criar documentos)</label>
                @endif
                <div class="linha-accoes" style="justify-content:space-between">
                    <span>
                        @if($editandoId)
                            <x-ui.button size="sm" variant="ghost" icon="trash-2" wire:click="apagar({{ $editandoId }})" wire:confirm="Apagar este serviço do catálogo? Os documentos já emitidos não mudam.">Apagar</x-ui.button>
                        @endif
                    </span>
                    <span style="display:flex;gap:8px">
                        <x-ui.button size="sm" variant="ghost" wire:click="$set('aberto', false)">Cancelar</x-ui.button>
                        <x-ui.button type="submit" size="sm" variant="primary">Guardar</x-ui.button>
                    </span>
                </div>
            </form>
        </x-ui.dialog>
    @endif
</div>
