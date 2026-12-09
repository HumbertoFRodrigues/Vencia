@php
    $n = $this->numeros;
@endphp
<div class="pilha">
    <x-ui.page-header eyebrow="Administração da plataforma" title="Visão geral" />

    <div class="stats-4">
        <x-ui.stat-card label="Contas" :value="$n['contas']" :footnote="$n['novas'].($n['novas'] === 1 ? ' nova' : ' novas').' nos últimos 30 dias'" icon="briefcase" />
        <x-ui.stat-card label="A pagar" :value="$n['pagantes']" :footnote="$n['teste'].' em período de teste'" icon="credit-card" tone="in" />
        <x-ui.stat-card label="Receita este mês" :value="$n['receitaMes']" :currency="$faturacao->moeda()" icon="banknote" tone="in" />
        <x-ui.stat-card label="Faturas por confirmar" :value="$n['emAnalise']" :footnote="$n['utilizadores'].($n['utilizadores'] === 1 ? ' utilizador' : ' utilizadores').' no total'" icon="hourglass" :tone="$n['emAnalise'] > 0 ? 'out' : 'neutral'" />
    </div>

    @php
        $estado = $this->estado;
        $problemas = collect($estado)->where('ok', false)->count();
    @endphp
    <x-ui.card title="Estado do sistema" :subtitle="$problemas === 0 ? 'Tudo a funcionar.' : $problemas.($problemas === 1 ? ' ponto precisa' : ' pontos precisam').' de atenção.'">
        <ul class="lista-simples">
            @foreach($estado as $linha)
                <li>
                    <x-ui.icon :name="$linha['ok'] ? 'circle-check' : 'triangle-alert'" size="18" :color="$linha['ok'] ? 'var(--money-in)' : 'var(--status-due-fg)'" />
                    <div class="lista-simples__corpo">
                        <span class="lista-simples__titulo">{{ $linha['titulo'] }}</span>
                        <span class="lista-simples__meta" style="white-space:normal">{{ $linha['detalhe'] }}</span>
                    </div>
                    @if(! empty($linha['accao']))
                        <div class="lista-simples__accoes">
                            <x-ui.button size="sm" variant="primary" wire:click="{{ $linha['accao']['metodo'] }}" wire:confirm="Actualizar a base de dados agora? Faz primeiro uma cópia de segurança em Plataforma.">{{ $linha['accao']['texto'] }}</x-ui.button>
                        </div>
                    @endif
                </li>
            @endforeach
        </ul>
    </x-ui.card>

    <div class="grelha-2">
        <x-ui.card title="Pagamentos por confirmar">
            <x-slot:action><a href="{{ route('admin.faturas') }}" wire:navigate class="btn btn--ghost btn--sm">Ver todos</a></x-slot:action>
            @if($this->porConfirmar->isEmpty())
                <x-ui.empty-state icon="circle-check" title="Nada por confirmar" />
            @else
                <ul class="lista-simples">
                    @foreach($this->porConfirmar as $f)
                        <li>
                            <div class="lista-simples__corpo">
                                <span class="lista-simples__titulo">{{ $f->conta->nome }}</span>
                                <span class="lista-simples__meta">{{ $f->referenciaInterna() }} · {{ $f->plano->nome }} · {{ $faturacao->valor($f) }} · ref. {{ $f->referencia ?: '—' }}</span>
                            </div>
                        </li>
                    @endforeach
                </ul>
            @endif
        </x-ui.card>

        <x-ui.card title="Contas mais recentes">
            <x-slot:action><a href="{{ route('admin.contas') }}" wire:navigate class="btn btn--ghost btn--sm">Todas</a></x-slot:action>
            <ul class="lista-simples">
                @foreach($this->recentes as $c)
                    <li>
                        <div class="lista-simples__corpo">
                            <a class="lista-simples__titulo" href="{{ route('admin.contas.show', $c) }}" wire:navigate>{{ $c->nome }}</a>
                            <span class="lista-simples__meta">{{ $c->created_at->format('d/m/Y') }} · {{ $c->membros_count }} {{ $c->membros_count === 1 ? 'membro' : 'membros' }}</span>
                        </div>
                        <x-ui.tag :tone="$c->em_teste ? 'info' : ($c->planoEfectivo()->gratuito() ? 'neutral' : 'success')">{{ $c->planoEfectivo()->nome }}{{ $c->em_teste ? ' (teste)' : '' }}</x-ui.tag>
                    </li>
                @endforeach
            </ul>
        </x-ui.card>
    </div>
</div>
