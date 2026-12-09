@php
    $fmt = fn ($v) => number_format((float) $v, 2, ',', '.');
    $abrev = function (float $v): string {
        $a = abs($v);
        return match (true) {
            $a >= 1_000_000 => str_replace('.', ',', rtrim(rtrim(number_format($v / 1_000_000, 1, '.', ''), '0'), '.')).' M',
            $a >= 1_000 => number_format($v / 1_000, 0, ',', '.').' mil',
            default => number_format($v, 0, ',', '.'),
        };
    };
    $temSerie = $faturadoAno > 0 || $recebidoAno > 0;
    $maxFaixa = max(1, ...array_column($antiguidade, 'valor'));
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

    <x-ui.card :title="'Faturado e recebido em '.$anoVisto" :subtitle="$temSerie ? 'Faturado '.$fmt($faturadoAno).' MT · Recebido '.$fmt($recebidoAno).' MT' : 'Mês a mês, em meticais'">
        <x-slot:action>
            <div class="fat-grafico-accoes">
                <div class="chart-legend" aria-hidden="true">
                    <span class="chart-legend__item"><span class="chart-legend__swatch chart-legend__swatch--fat"></span>Faturado</span>
                    <span class="chart-legend__item"><span class="chart-legend__swatch chart-legend__swatch--in"></span>Recebido</span>
                </div>
                <x-ui.month-nav :label="'Ano '.$anoVisto" :atual="$esteAno" anterior="mudarAno(-1)" seguinte="mudarAno(1)" hoje="irParaEsteAno" hoje-label="Este ano" />
            </div>
        </x-slot:action>

        @if(! $temSerie)
            <x-ui.empty-state icon="chart-line" :title="'Sem faturas em '.$anoVisto" description="Assim que emitires faturas e registares recebimentos, aqui vês a evolução mês a mês." />
        @else
            <div class="bar-chart" role="img" aria-label="Faturado e recebido por mês em {{ $anoVisto }}, em meticais. Passa o rato ou toca num mês para ver os valores.">
                <div class="bar-chart__grid" aria-hidden="true">
                    @foreach([1, 0.5, 0] as $f)
                        <div class="bar-chart__gridline" style="bottom:{{ $f * 100 }}%"><span>{{ $abrev($maxSerie * $f) }}</span></div>
                    @endforeach
                </div>
                <div class="bar-chart__cols">
                    @foreach($serie as $m)
                        <div class="bar-chart__col {{ $m['futuro'] ? 'bar-chart__col--futuro' : '' }}" tabindex="{{ $m['futuro'] ? '-1' : '0' }}">
                            <div class="bar-chart__bars">
                                <span class="bar-chart__bar bar-chart__bar--fat" style="height:{{ $m['faturado'] > 0 ? max(1, $m['faturado'] / $maxSerie * 100) : 0 }}%"></span>
                                <span class="bar-chart__bar bar-chart__bar--in" style="height:{{ $m['recebido'] > 0 ? max(1, $m['recebido'] / $maxSerie * 100) : 0 }}%"></span>
                            </div>
                            <span class="bar-chart__x">{{ $m['label'] }}</span>
                            @unless($m['futuro'])
                                <span class="bar-chart__tip" role="tooltip">
                                    <strong>{{ ucfirst($m['mes']->locale('pt_PT')->translatedFormat('F')) }}</strong>
                                    <span><i class="chart-legend__swatch chart-legend__swatch--fat"></i>Faturado <b class="num">{{ $fmt($m['faturado']) }} MT</b></span>
                                    <span><i class="chart-legend__swatch chart-legend__swatch--in"></i>Recebido <b class="num">{{ $fmt($m['recebido']) }} MT</b></span>
                                </span>
                            @endunless
                        </div>
                    @endforeach
                </div>
            </div>
        @endif
    </x-ui.card>

    <div class="fat-duas-colunas">
        <x-ui.card title="Por receber, por antiguidade" :subtitle="$nAbertas ? $fmt($porReceber).' MT em '.$nAbertas.' '.($nAbertas === 1 ? 'fatura' : 'faturas') : 'Nada em aberto'">
            <x-slot:action>
                <a class="btn btn--secondary btn--sm" href="{{ route('fat.em-aberto') }}" wire:navigate>Ver lista <x-ui.icon name="arrow-right" size="15" class="btn__icon" /></a>
            </x-slot:action>
            @if(! $nAbertas)
                <x-ui.empty-state icon="circle-check" title="Está tudo recebido" description="Não há faturas emitidas à espera de pagamento." />
            @else
                <ul class="fat-barras">
                    @foreach($antiguidade as $faixa)
                        <li class="fat-barras__item">
                            <div class="fat-barras__topo">
                                <span class="fat-barras__nome">{{ $faixa['rotulo'] }}</span>
                                <span class="fat-barras__valor num">{{ $fmt($faixa['valor']) }} MT</span>
                            </div>
                            <div class="fat-barras__trilho"><span class="fat-barras__barra fat-barras__barra--{{ $faixa['tom'] }}" style="width:{{ $faixa['valor'] > 0 ? max(2, $faixa['valor'] / $maxFaixa * 100) : 0 }}%"></span></div>
                            <span class="fat-barras__nota">{{ $faixa['n'] }} {{ $faixa['n'] === 1 ? 'fatura' : 'faturas' }}</span>
                        </li>
                    @endforeach
                </ul>
            @endif
        </x-ui.card>

        <x-ui.card :title="'Clientes que mais faturaram em '.$anoVisto" subtitle="Faturas emitidas, em meticais">
            @if($topClientes->isEmpty())
                <x-ui.empty-state icon="users" :title="'Sem faturas em '.$anoVisto" description="Os cinco clientes com mais valor faturado aparecem aqui." />
            @else
                <ul class="fat-barras">
                    @foreach($topClientes as $c)
                        <li class="fat-barras__item">
                            <div class="fat-barras__topo">
                                <span class="fat-barras__nome">{{ $c['nome'] }}</span>
                                <span class="fat-barras__valor num">{{ $fmt($c['valor']) }} MT</span>
                            </div>
                            <div class="fat-barras__trilho"><span class="fat-barras__barra" style="width:{{ max(2, $c['valor'] / $topClientes->first()['valor'] * 100) }}%"></span></div>
                            <span class="fat-barras__nota">{{ $c['n'] }} {{ $c['n'] === 1 ? 'fatura' : 'faturas' }} · {{ $totalClientes > 0 ? round($c['valor'] / $totalClientes * 100) : 0 }}% do faturado</span>
                        </li>
                    @endforeach
                </ul>
            @endif
        </x-ui.card>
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
