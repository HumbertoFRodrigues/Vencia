@php
    $fmt = fn ($v) => number_format((float) $v, 2, ',', '.');
@endphp
<div class="pilha fat-pagina">
    <x-ui.page-header :eyebrow="$total.' '.($total === 1 ? 'cliente' : 'clientes')" title="Clientes">
        <x-slot:actions>
            <x-ui.button variant="primary" icon="plus" wire:click="novo">Novo cliente</x-ui.button>
        </x-slot:actions>
    </x-ui.page-header>

    <div class="filtros">
        <x-ui.search-input width="300" wire:model.live.debounce.300ms="q" placeholder="Nome, NUIT ou email" :shortcut="null" />
    </div>

    <x-ui.card :padding="0">
        <x-ui.data-table class="tabela-cartoes"
            :columns="[['header' => 'Cliente'], ['header' => 'NUIT'], ['header' => 'Contacto'], ['header' => 'Faturas', 'align' => 'right'], ['header' => 'Por receber (MT)', 'align' => 'right'], ['header' => '']]"
            :empty="$clientes->isEmpty()"
        >
            @foreach($clientes as $cl)
                @php
                    $deve = (float) ($emAberto[$cl->id] ?? 0);
                @endphp
                <tr data-clickable wire:key="cl-{{ $cl->id }}" wire:click="editar({{ $cl->id }})" style="{{ $cl->activo ? '' : 'opacity:.55' }}">
                    <td data-rotulo="Cliente">
                        <span style="display:flex;flex-direction:column;min-width:0">
                            <span style="color:var(--text-strong);font-weight:var(--weight-medium)">{{ $cl->nome }}{{ $cl->activo ? '' : ' (desactivado)' }}</span>
                            @if($cl->morada)<span style="font-size:var(--text-xs);color:var(--text-muted)">{{ \Illuminate\Support\Str::limit(preg_replace('/\s*\R\s*/', ', ', $cl->morada), 70) }}</span>@endif
                        </span>
                    </td>
                    <td data-rotulo="NUIT"><span class="num" style="font-size:var(--text-xs)">{{ $cl->nuit ?: '—' }}</span></td>
                    <td data-rotulo="Contacto"><span style="font-size:var(--text-xs);color:var(--text-muted)">{{ $cl->email ?: ($cl->telefone ?: '—') }}</span></td>
                    <td data-rotulo="Faturas" class="u-text-right"><span class="num">{{ $cl->n_faturas }}</span></td>
                    <td data-rotulo="Por receber (MT)" class="u-text-right"><span class="num" style="{{ $deve > 0 ? 'color:var(--text-strong)' : 'color:var(--text-faint)' }}">{{ $deve > 0 ? $fmt($deve) : '—' }}</span></td>
                    <td data-rotulo="" class="u-text-right" onclick="event.stopPropagation()" style="white-space:nowrap">
                        <a class="icon-btn icon-btn--ghost icon-btn--sm" href="{{ route('fat.faturas.nova', ['cliente' => $cl->id]) }}" wire:navigate title="Nova fatura para este cliente" aria-label="Nova fatura para {{ $cl->nome }}"><x-ui.icon name="plus" size="15" /></a>
                        <a class="icon-btn icon-btn--ghost icon-btn--sm" href="{{ route('fat.clientes.extrato', $cl) }}" target="_blank" rel="noopener" title="Extrato de valores em aberto (PDF)" aria-label="Extrato de {{ $cl->nome }}"><x-ui.icon name="file-text" size="15" /></a>
                        @include('livewire.fat.partials.imprimir-baixar', ['url' => route('fat.clientes.extrato', $cl), 'formato' => 'icones', 'nome' => 'o extrato de '.$cl->nome])
                    </td>
                </tr>
            @endforeach
            <x-slot:emptyState>
                @if(trim($q) !== '')
                    <x-ui.empty-state icon="search-x" title="Sem resultados" description="Nenhum cliente corresponde à pesquisa." />
                @else
                    <x-ui.empty-state icon="users" title="Ainda não há clientes" description="Cria o cliente uma vez; o nome, o NUIT e a morada passam para cada documento.">
                        <x-slot:action><x-ui.button variant="primary" size="sm" icon="plus" wire:click="novo">Novo cliente</x-ui.button></x-slot:action>
                    </x-ui.empty-state>
                @endif
            </x-slot:emptyState>
        </x-ui.data-table>
        <x-ui.pagination :paginator="$clientes" />
    </x-ui.card>

    @if($aberto)
        <x-ui.dialog :title="$editandoId ? 'Editar cliente' : 'Novo cliente'" width="520" wire:click="$set('aberto', false)">
            <x-slot:close><x-ui.icon-button icon="x" label="Fechar" wire:click="$set('aberto', false)" /></x-slot:close>
            <form wire:submit="guardar" class="pilha pilha--12">
                <x-ui.input label="Nome" wire:model="nome" :error="$errors->first('nome')" />
                <div class="grelha-campos">
                    <x-ui.input label="NUIT" wire:model="nuit" inputmode="numeric" :error="$errors->first('nuit')" />
                    <x-ui.input label="Telefone" wire:model="telefone" :error="$errors->first('telefone')" />
                </div>
                <x-ui.textarea label="Morada" wire:model="morada" rows="3" hint="Uma linha por cada linha da morada, como deve aparecer no documento." :error="$errors->first('morada')"></x-ui.textarea>
                <x-ui.input label="Email" type="email" wire:model="email" :error="$errors->first('email')" />
                <x-ui.textarea label="Notas internas" wire:model="notas" rows="2" hint="Só para a tua equipa; não aparecem nos documentos." :error="$errors->first('notas')"></x-ui.textarea>
                @if($editandoId)
                    <label style="display:flex;gap:8px;align-items:center;font-size:var(--text-sm)"><input type="checkbox" wire:model="activo"> Activo (aparece ao criar documentos)</label>
                @endif
                <div class="linha-accoes" style="justify-content:space-between">
                    <span>
                        @if($editandoId)
                            <x-ui.button size="sm" variant="ghost" icon="trash-2" wire:click="apagar({{ $editandoId }})" wire:confirm="Apagar este cliente? Se já tiver documentos, fica só desactivado.">Apagar</x-ui.button>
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
