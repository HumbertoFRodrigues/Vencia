<div class="pilha">
    <x-ui.page-header eyebrow="Administração da plataforma" title="Contas">
        <x-slot:actions>
            <x-ui.button variant="primary" icon="plus" wire:click="abrirNova">Nova conta de faturação</x-ui.button>
        </x-slot:actions>
    </x-ui.page-header>

    @if($novaAberta)
        <x-ui.dialog :title="$criada ? 'Conta criada' : 'Nova conta de faturação'" :description="$criada ? null : 'Cria o utilizador dono e a conta já do tipo Faturação, no plano Pro sem data de fim. Com um pacote de arranque, fica também com os dados da empresa, logótipo, clientes e serviços.'" width="560" wire:click="$set('novaAberta', false)">
            <x-slot:close><x-ui.icon-button icon="x" label="Fechar" wire:click="$set('novaAberta', false)" /></x-slot:close>
            @if($criada)
                <div class="pilha pilha--12">
                    <x-ui.alert-banner tone="success" title="{{ $criada['conta'] }} está pronta a usar">
                        @if($criada['password'])
                            Entrega estes dados ao dono. A palavra-passe só aparece agora; ele muda-a (e o email, se quiser) em O meu perfil.
                        @else
                            O utilizador já existia: entra com a palavra-passe que já tem e encontra a conta nova em "Mudar de empresa".
                        @endif
                    </x-ui.alert-banner>
                    <div class="previa-email">
                        <div><span>Email</span> <strong>{{ $criada['email'] }}</strong></div>
                        @if($criada['password'])
                            <div><span>Palavra-passe</span> <strong class="num" data-password-nova>{{ $criada['password'] }}</strong></div>
                        @endif
                    </div>
                    <div class="linha-accoes">
                        <a class="btn btn--secondary btn--sm" href="{{ route('admin.contas.show', $criada['contaId']) }}" wire:navigate>Abrir a conta</a>
                        <x-ui.button size="sm" variant="primary" wire:click="$set('novaAberta', false)">Fechar</x-ui.button>
                    </div>
                </div>
            @else
                <form wire:submit="criarFaturacao" class="pilha pilha--12">
                    <x-ui.input label="Nome da empresa" wire:model="novaEmpresa" :error="$errors->first('novaEmpresa')" />
                    <div class="grelha-campos">
                        <x-ui.input label="Email do dono" type="email" wire:model="novaEmail" :error="$errors->first('novaEmail')" />
                        <x-ui.input label="Nome do dono (opcional)" wire:model="novaNome" :error="$errors->first('novaNome')" />
                    </div>
                    <x-ui.input label="Palavra-passe inicial (opcional)" wire:model="novaPassword" autocomplete="off" hint="Pelo menos 8 caracteres. Em branco, é criada uma ao acaso e mostrada no fim. Não se aplica a um utilizador que já exista." :error="$errors->first('novaPassword')" />
                    <x-ui.textarea label="Pacote de arranque (opcional)" wire:model="novaPacote" rows="4" placeholder='{"fat": {...}, "clientes": [...], "artigos": [...]}' hint="JSON com os dados da empresa, logótipo, clientes, serviços e numeração. Em branco, a conta nasce vazia e o dono preenche nas Configurações." :error="$errors->first('novaPacote')"></x-ui.textarea>
                    <div class="linha-accoes">
                        <x-ui.button size="sm" variant="ghost" wire:click="$set('novaAberta', false)">Cancelar</x-ui.button>
                        <x-ui.button type="submit" size="sm" variant="primary" wire:loading.attr="disabled" wire:target="criarFaturacao">Criar conta</x-ui.button>
                    </div>
                </form>
            @endif
        </x-ui.dialog>
    @endif

    <div class="filtros">
        <x-ui.search-input width="280" wire:model.live.debounce.300ms="q" placeholder="Nome da conta ou email de um membro" :shortcut="null" />
        <div style="min-width:180px">
            <x-ui.select wire:model.live="plano" :options="array_merge([['value' => '', 'label' => 'Todos os planos']], $planos->map(fn ($p) => ['value' => (string) $p->id, 'label' => $p->nome])->all())" />
        </div>
    </div>

    <x-ui.card :padding="0">
        <x-ui.data-table :columns="[['header' => 'Conta'], ['header' => 'Plano'], ['header' => 'Membros', 'align' => 'right'], ['header' => 'Clientes', 'align' => 'right'], ['header' => 'Serviços', 'align' => 'right'], ['header' => 'Criada']]" :empty="$this->contas->isEmpty()">
            <x-slot:emptyState><x-ui.empty-state icon="search-x" title="Nenhuma conta encontrada" /></x-slot:emptyState>
            @foreach($this->contas as $c)
                <tr wire:key="conta-{{ $c->id }}">
                    <td>
                        <a href="{{ route('admin.contas.show', $c) }}" wire:navigate style="font-weight:var(--weight-medium)">{{ $c->nome }}</a>
                        @if($c->suspensa())<x-ui.tag tone="danger">suspensa</x-ui.tag>@endif
                    </td>
                    <td>
                        {{ $c->planoEfectivo()->nome }}{{ $c->em_teste ? ' (teste)' : '' }}
                        @if($c->plano_ate)<span class="lista-simples__meta"> até {{ $c->plano_ate->format('d/m/Y') }}</span>@endif
                    </td>
                    <td class="u-text-right num">{{ $c->membros_count }}</td>
                    <td class="u-text-right num">{{ $c->clientes_count }}</td>
                    <td class="u-text-right num">{{ $c->servicos_count }}</td>
                    <td class="num">{{ $c->created_at->format('d/m/Y') }}</td>
                </tr>
            @endforeach
        </x-ui.data-table>
        <x-ui.pagination :paginator="$this->contas" />
    </x-ui.card>
</div>
