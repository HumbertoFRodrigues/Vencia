@php
    $fmt = fn ($v) => number_format((float) $v, 2, ',', '.');
@endphp
<div class="pilha fat-pagina">
    <x-ui.page-header :eyebrow="\App\Support\ContaActual::get()?->nome" title="Painel">
        <x-slot:actions>
            <a class="btn btn--secondary btn--md" href="{{ route('fat.recibos.novo') }}" wire:navigate><x-ui.icon name="receipt" size="15" class="btn__icon" /> Registar recebimento</a>
            <a class="btn btn--secondary btn--md" href="{{ route('fat.proformas.nova') }}" wire:navigate><x-ui.icon name="plus" size="15" class="btn__icon" /> Pro forma</a>
            <a class="btn btn--primary btn--md" href="{{ route('fat.faturas.nova') }}" wire:navigate><x-ui.icon name="plus" size="15" class="btn__icon" /> Nova fatura</a>
        </x-slot:actions>
    </x-ui.page-header>

    @if($faltaConfigurar)
        <x-ui.alert-banner tone="warning" title="Falta preencher os dados da empresa">
            O NUIT, a morada e os dados bancários aparecem em todas as faturas.
            @can('gerir-negocio')<a href="{{ route('fat.configuracoes') }}" wire:navigate>Abrir as Configurações</a>@endcan
        </x-ui.alert-banner>
    @endif

    <div class="tile-grid">
        <x-ui.stat-card label="Faturado este mês" :value="$fmt($faturadoMes).' MT'" icon="file-text" />
        <x-ui.stat-card label="Recebido este mês" :value="$fmt($recebidoMes).' MT'" icon="banknote" tone="in" />
        <x-ui.stat-card label="Por receber" :value="$fmt($porReceber).' MT'" icon="hand-coins" :footnote="$nAbertas.' '.($nAbertas === 1 ? 'fatura' : 'faturas').' em aberto'" />
        <x-ui.stat-card label="Faturas vencidas" :value="$vencidas" icon="circle-alert" :tone="$vencidas ? 'out' : 'neutral'" :footnote="$rascunhos ? $rascunhos.' '.($rascunhos === 1 ? 'rascunho por emitir' : 'rascunhos por emitir') : null" />
    </div>

    <x-ui.card title="Últimos documentos" :padding="0">
        <x-slot:action>
            <a class="btn btn--secondary btn--sm" href="{{ route('fat.faturas') }}" wire:navigate>Ver faturas <x-ui.icon name="arrow-right" size="15" class="btn__icon" /></a>
        </x-slot:action>
        <x-ui.data-table class="tabela-cartoes"
            :columns="[
                ['header' => 'Documento'], ['header' => 'Data'], ['header' => 'Cliente'],
                ['header' => 'Total', 'align' => 'right'], ['header' => 'Situação'], ['header' => ''],
            ]"
            :empty="$recentes->isEmpty()"
        >
            @foreach($recentes as $d)
                @include('livewire.fat.partials.linha-documento', ['d' => $d])
            @endforeach
            <x-slot:emptyState>
                <x-ui.empty-state icon="file-text" title="Ainda não há documentos" description="Começa por criar um cliente e emitir a primeira fatura.">
                    <x-slot:action>
                        <a class="btn btn--primary btn--sm" href="{{ route('fat.faturas.nova') }}" wire:navigate>Nova fatura</a>
                    </x-slot:action>
                </x-ui.empty-state>
            </x-slot:emptyState>
        </x-ui.data-table>
    </x-ui.card>
</div>
