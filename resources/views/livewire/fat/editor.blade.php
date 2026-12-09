@php
    use App\Models\FatDocumento;
    use App\Services\FatPdf;

    $editavel = $this->editavel;
    $fmt = fn ($v) => number_format((float) $v, 2, ',', '.');
    $moedaDoc = FatPdf::moeda($moeda);
    $listaRota = match ($tipo) {
        FatDocumento::PROFORMA => 'fat.proformas',
        FatDocumento::RECIBO => 'fat.recibos',
        default => 'fat.faturas',
    };
    $nomeTipo = FatDocumento::TIPOS[$tipo][0];
    $feminino = $tipo !== FatDocumento::RECIBO;
@endphp
<div class="pilha fat-pagina">
    <x-ui.page-header :title="$titulo" :back="FatDocumento::TIPOS[$tipo][1]" :back-href="route($listaRota)">
        <x-slot:actions>
            @if($editavel)
                @if($doc)
                    <x-ui.button variant="ghost" icon="trash-2" wire:click="apagarRascunho" wire:confirm="Apagar este rascunho? Não pode ser desfeito.">Apagar</x-ui.button>
                @endif
                <x-ui.button icon="search" wire:click="preVisualizar">Pré-visualizar</x-ui.button>
                <x-ui.button icon="check" wire:click="guardar">Guardar rascunho</x-ui.button>
                <x-ui.button variant="primary" icon="send" wire:click="emitir"
                    wire:confirm="Emitir {{ $feminino ? 'esta' : 'este' }} {{ mb_strtolower($nomeTipo) }}? Recebe o número seguinte e deixa de poder ser {{ $feminino ? 'alterada' : 'alterado' }}.">Emitir</x-ui.button>
            @else
                <x-ui.button variant="primary" icon="search" wire:click="preVisualizar">Ver</x-ui.button>
                @if($doc->emitido())
                    <button type="button" class="btn btn--secondary btn--md" onclick="venciaImprimir(@js(route('fat.documentos.pdf', $doc)))"><x-ui.icon name="printer" size="15" class="btn__icon" /> Imprimir</button>
                @endif
                <a class="btn btn--secondary btn--md" href="{{ route('fat.documentos.pdf', $doc) }}" target="_blank" rel="noopener"><x-ui.icon name="file-text" size="15" class="btn__icon" /> PDF original</a>
                <a class="btn btn--secondary btn--md" href="{{ route('fat.documentos.pdf', [$doc, 'via' => 'duplicado']) }}" target="_blank" rel="noopener">Duplicado</a>
                @if($doc->emitido())
                    <x-ui.button icon="mail" wire:click="abrirEmail">Enviar por email</x-ui.button>
                @endif
                @if($doc->tipo === FatDocumento::FATURA && $doc->emitido() && $doc->emAberto() > 0)
                    <a class="btn btn--secondary btn--md" href="{{ route('fat.recibos.novo', ['cliente' => $doc->fat_cliente_id, 'fatura' => $doc->id]) }}" wire:navigate><x-ui.icon name="receipt" size="15" class="btn__icon" /> Registar recebimento</a>
                @endif
                @if($doc->tipo === FatDocumento::PROFORMA && $doc->emitido())
                    <x-ui.button icon="file-text" wire:click="copiar(true)">Passar a fatura</x-ui.button>
                @endif
                @if($doc->tipo !== FatDocumento::RECIBO)
                    <x-ui.button variant="ghost" icon="plus" wire:click="copiar">Copiar</x-ui.button>
                @endif
                @if($doc->emitido())
                    @can('gerir-negocio')
                        <x-ui.button variant="ghost" icon="ban" wire:click="$set('dialogoAnular', true)">Anular</x-ui.button>
                    @endcan
                @endif
            @endif
        </x-slot:actions>
    </x-ui.page-header>

    @error('geral')
        <x-ui.alert-banner tone="danger" title="Não foi possível continuar">{{ $message }}</x-ui.alert-banner>
    @enderror

    @if($editavel)
        {{-- ============ Draft: the form ============
             Line values and totals are worked out in the browser while typing
             (venciaNumeros, layouts/app), with no request per field: several
             requests in flight could bring an older value back. The server
             recalculates everything on save and on issue, and that is what counts. --}}
        <div class="pilha" x-data="{
            ...window.venciaNumeros,
            valor(l) { const b = this.r2(this.num(l.quantidade) * this.num(l.preco)); return this.r2(b * (1 - Math.min(100, Math.max(0, this.num(l.desconto_pct))) / 100)); },
            get t() {
                let sub = 0, desc = 0; const g = {};
                for (const l of ($wire.linhas || [])) { const b = this.r2(this.num(l.quantidade) * this.num(l.preco)); const v = this.valor(l); sub += b; desc += b - v; const k = this.num(l.taxa_iva); g[k] = (g[k] || 0) + v; }
                let iva = 0; for (const k in g) iva += this.r2(this.r2(g[k]) * k / 100);
                return { sub: this.r2(sub), desc: this.r2(desc), iva: this.r2(iva), total: this.r2(this.r2(sub - desc) + iva) };
            },
            get mt() { const c = this.num($wire.cambio); return $wire.moeda === 'MZN' || c <= 0 ? null : this.r2(this.t.total * c); },
        }">
            <div class="grelha-2 grelha-2--colunas">
                <x-ui.card title="Cliente">
                    <x-slot:action>
                        <x-ui.button size="sm" icon="plus" wire:click="abrirNovoCliente">Novo cliente</x-ui.button>
                    </x-slot:action>
                    <div class="pilha pilha--12">
                        <div class="field">
                            <label class="field__label" for="fat-cliente">A quem se destina</label>
                            <div class="field__select-wrap">
                                <select id="fat-cliente" class="field__select" wire:model="clienteId">
                                    <option value="">Escolher cliente…</option>
                                    @foreach($clientes as $cl)
                                        <option value="{{ $cl->id }}">{{ $cl->nome }}{{ $cl->nuit ? ' · NUIT '.$cl->nuit : '' }}</option>
                                    @endforeach
                                </select>
                                <x-ui.icon name="chevron-down" size="15" color="var(--text-faint)" class="field__select-chevron" />
                            </div>
                            @error('clienteId')<span class="field__hint field__hint--error">{{ $message }}</span>@enderror
                        </div>
                        @if($clientes->isEmpty())
                            <p class="pessoal-muted">Ainda não há clientes. Cria o primeiro em "Novo cliente".</p>
                        @endif
                        <x-ui.input label="Requisição do cliente (opcional)" wire:model="requisicao" placeholder="N.º da ordem de compra ou referência" :error="$errors->first('requisicao')" />
                    </div>
                </x-ui.card>

                <x-ui.card :title="'Dados d'.($feminino ? 'a ' : 'o ').mb_strtolower($nomeTipo)">
                    <div class="pilha pilha--12">
                        <div class="grelha-campos">
                            <x-ui.input label="Data" type="date" wire:model="data" :error="$errors->first('data')" />
                            <x-ui.input label="Vencimento (opcional)" type="date" wire:model="vencimento" :error="$errors->first('vencimento')" />
                        </div>
                        <div class="grelha-campos">
                            <x-ui.select label="Moeda" wire:model.live="moeda" :options="collect(FatDocumento::MOEDAS)->map(fn ($n, $k) => ['value' => $k, 'label' => $n])->values()->all()" />
                            @if($moeda !== 'MZN')
                                <x-ui.input label="Câmbio (MT por 1 {{ $moeda }})" wire:model="cambio" inputmode="decimal" placeholder="64,20" :error="$errors->first('cambio')" />
                            @endif
                        </div>
                        <x-ui.input label="Condição de pagamento" wire:model="condicao" placeholder="Pronto pagamento" :error="$errors->first('condicao')" />
                    </div>
                </x-ui.card>
            </div>

            <x-ui.card title="Linhas" subtitle="O que está a ser faturado. Escolhe do catálogo ou escreve à mão.">
                <div class="fat-linhas">
                    <div class="fat-linha fat-linha--cab" aria-hidden="true">
                        <span>Código</span><span>Descrição</span><span class="u-text-right">Qtd.</span><span>Un</span>
                        <span class="u-text-right">Preço unit.</span><span class="u-text-right">Desc. %</span><span class="u-text-right">IVA %</span>
                        <span class="u-text-right">Valor</span><span></span>
                    </div>
                    @foreach($linhas as $i => $l)
                        @php
                            $erroLinha = collect(['descricao', 'quantidade', 'preco', 'desconto_pct', 'taxa_iva', 'codigo', 'detalhes'])->map(fn ($campo) => $errors->first("linhas.$i.$campo"))->filter()->first();
                        @endphp
                        <div class="fat-linha-bloco" wire:key="linha-{{ $i }}-{{ count($linhas) }}">
                            <div class="fat-linha">
                                <label class="fat-cel"><span class="fat-cel__rotulo">Código</span>
                                    <x-ui.input size="sm" wire:model="linhas.{{ $i }}.codigo" aria-label="Código" />
                                </label>
                                <label class="fat-cel fat-cel--larga"><span class="fat-cel__rotulo">Descrição</span>
                                    <x-ui.input size="sm" wire:model="linhas.{{ $i }}.descricao" aria-label="Descrição" placeholder="Descrição do serviço" />
                                </label>
                                <label class="fat-cel"><span class="fat-cel__rotulo">Qtd.</span>
                                    <x-ui.input size="sm" wire:model="linhas.{{ $i }}.quantidade" inputmode="decimal" aria-label="Quantidade" style="text-align:right" />
                                </label>
                                <label class="fat-cel"><span class="fat-cel__rotulo">Un</span>
                                    <x-ui.input size="sm" wire:model="linhas.{{ $i }}.unidade" aria-label="Unidade" />
                                </label>
                                <label class="fat-cel"><span class="fat-cel__rotulo">Preço unit.</span>
                                    <x-ui.input size="sm" wire:model="linhas.{{ $i }}.preco" inputmode="decimal" aria-label="Preço unitário" placeholder="0,00" style="text-align:right" />
                                </label>
                                <label class="fat-cel"><span class="fat-cel__rotulo">Desc. %</span>
                                    <x-ui.input size="sm" wire:model="linhas.{{ $i }}.desconto_pct" inputmode="decimal" aria-label="Desconto em percentagem" style="text-align:right" />
                                </label>
                                <label class="fat-cel"><span class="fat-cel__rotulo">IVA %</span>
                                    <x-ui.input size="sm" wire:model="linhas.{{ $i }}.taxa_iva" inputmode="decimal" aria-label="Taxa de IVA" style="text-align:right" />
                                </label>
                                <div class="fat-cel fat-cel--valor"><span class="fat-cel__rotulo">Valor</span>
                                    <span class="num" x-text="fmt(valor($wire.linhas[{{ $i }}] || {}))">—</span>
                                </div>
                                <div class="fat-cel fat-cel--accao">
                                    <x-ui.icon-button size="sm" icon="trash-2" label="Remover esta linha" wire:click="removerLinha({{ $i }})" />
                                </div>
                            </div>
                            <div class="fat-linha-extra">
                                <textarea class="field__textarea" rows="1" wire:model="linhas.{{ $i }}.detalhes"
                                    x-init="$nextTick(() => { $el.style.height = $el.scrollHeight + 2 + 'px' })" x-on:input="$el.style.height = 'auto'; $el.style.height = $el.scrollHeight + 2 + 'px'"
                                    aria-label="Detalhes da linha" placeholder="Detalhes por baixo da descrição (opcional): contentores, BL, n.º do trabalho… uma linha por cada"></textarea>
                                <div x-show="num(($wire.linhas[{{ $i }}] || {}).taxa_iva) === 0" x-cloak>
                                    <x-ui.input size="sm" wire:model="linhas.{{ $i }}.motivo_isencao" aria-label="Motivo de isenção de IVA" placeholder="Motivo da isenção de IVA (ex.: exportação de serviços)" />
                                </div>
                                @if($erroLinha)<span class="field__hint field__hint--error">{{ $erroLinha }}</span>@endif
                            </div>
                        </div>
                    @endforeach
                </div>

                <div class="fat-linhas__rodape">
                    @if($artigos->isNotEmpty())
                        <div class="field__select-wrap" style="min-width:min(320px,100%)">
                            <select class="field__select" wire:model.live="artigoEscolhido" aria-label="Acrescentar serviço do catálogo">
                                <option value="">+ Acrescentar serviço do catálogo…</option>
                                @foreach($artigos as $a)
                                    <option value="{{ $a->id }}">{{ $a->codigo ? $a->codigo.' · ' : '' }}{{ \Illuminate\Support\Str::limit($a->descricao, 60) }} — {{ $fmt($a->preco) }}</option>
                                @endforeach
                            </select>
                            <x-ui.icon name="chevron-down" size="15" color="var(--text-faint)" class="field__select-chevron" />
                        </div>
                    @else
                        <span class="pessoal-muted">Guarda os serviços que faturas sempre em <a href="{{ route('fat.artigos') }}" wire:navigate>Serviços</a> para os escolheres aqui.</span>
                    @endif
                    <x-ui.button size="sm" icon="plus" wire:click="adicionarLinha">Linha em branco</x-ui.button>
                </div>
            </x-ui.card>

            <div class="grelha-2 grelha-2--colunas">
                <x-ui.card title="Observações" subtitle="Aparecem no documento, por baixo dos dados bancários.">
                    <x-ui.textarea wire:model="notas" rows="4" aria-label="Observações" placeholder="Opcional" :error="$errors->first('notas')"></x-ui.textarea>
                </x-ui.card>

                <x-ui.card title="Totais">
                    <table class="fat-totais">
                        <tr><td>Mercadoria/Serviços</td><td class="num" x-text="fmt(t.sub)"></td></tr>
                        <tr><td>Descontos</td><td class="num" x-text="fmt(t.desc)"></td></tr>
                        <tr><td>IVA</td><td class="num" x-text="fmt(t.iva)"></td></tr>
                        <tr class="fat-totais__total"><td>Total ({{ $moedaDoc }})</td><td class="num" x-text="fmt(t.total)"></td></tr>
                        @if($moeda !== 'MZN')
                            <tr class="fat-totais__mt"><td>Total (MT)</td><td class="num" x-text="mt === null ? 'indica o câmbio' : fmt(mt)"></td></tr>
                        @endif
                    </table>
                    <div class="linha-accoes" style="margin-top:14px">
                        <x-ui.button size="sm" icon="check" wire:click="guardar">Guardar rascunho</x-ui.button>
                        <x-ui.button size="sm" variant="primary" icon="send" wire:click="emitir"
                            wire:confirm="Emitir {{ $feminino ? 'esta' : 'este' }} {{ mb_strtolower($nomeTipo) }}? Recebe o número seguinte e deixa de poder ser {{ $feminino ? 'alterada' : 'alterado' }}.">Emitir</x-ui.button>
                    </div>
                </x-ui.card>
            </div>
        </div>
    @else
        {{-- ============ Issued or cancelled: read only ============ --}}
        @php
            [$rotulo, $tom] = FatDocumento::SITUACOES[$doc->situacao()];
            $m = FatPdf::moeda($doc->moeda);
        @endphp

        @if($doc->anulado())
            <x-ui.alert-banner tone="danger" title="Documento anulado a {{ $doc->anulado_em?->format('d/m/Y') }}">Motivo: {{ $doc->motivo_anulacao }}. O número {{ $doc->numero }}/{{ $doc->serie }} fica registado e não volta a ser usado.</x-ui.alert-banner>
        @endif

        @if($doc->enviado_em)
            <p class="pessoal-muted"><x-ui.icon name="mail" size="14" style="vertical-align:-2px" /> Enviado por email para {{ $doc->enviado_para }} a {{ $doc->enviado_em->format('d/m/Y H:i') }}.</p>
        @endif

        <div class="fat-resumo">
            <div class="fat-resumo__item fat-resumo__item--largo">
                <span class="fat-resumo__rotulo">Cliente</span>
                <span class="fat-resumo__valor">{{ $doc->cliente_nome }}</span>
                <span class="fat-resumo__nota">{{ $doc->cliente_nuit ? 'NUIT '.$doc->cliente_nuit : 'Sem NUIT' }}</span>
            </div>
            <div class="fat-resumo__item">
                <span class="fat-resumo__rotulo">Data</span>
                <span class="fat-resumo__valor num">{{ $doc->data->format('d/m/Y') }}</span>
                <span class="fat-resumo__nota">{{ $doc->vencimento ? 'vence a '.$doc->vencimento->format('d/m/Y') : ($doc->meio_pagamento ?: ($doc->condicao_pagamento ?: ' ')) }}</span>
            </div>
            <div class="fat-resumo__item">
                <span class="fat-resumo__rotulo">Total</span>
                <span class="fat-resumo__valor num">{{ $fmt($doc->total) }} {{ $m }}</span>
                <span class="fat-resumo__nota">{{ $doc->moeda !== 'MZN' ? $fmt($doc->total_mzn).' MT ao câmbio '.rtrim(rtrim(number_format((float) $doc->cambio, 4, ',', '.'), '0'), ',') : ' ' }}</span>
            </div>
            <div class="fat-resumo__item">
                @if($doc->tipo === FatDocumento::FATURA && $doc->emitido())
                    <span class="fat-resumo__rotulo">Por receber</span>
                    <span class="fat-resumo__valor num">{{ $fmt($doc->emAberto()) }} {{ $m }}</span>
                @else
                    <span class="fat-resumo__rotulo">Situação</span>
                    <span class="fat-resumo__valor">{{ $doc->emitido_em ? 'Emitido a '.$doc->emitido_em->format('d/m/Y') : '—' }}</span>
                @endif
                <span class="fat-resumo__nota"><x-ui.tag :tone="$tom">{{ $rotulo }}</x-ui.tag></span>
            </div>
        </div>

        @if($doc->tipo === FatDocumento::RECIBO)
            <x-ui.card title="Faturas pagas por este recibo" :padding="0">
                <x-ui.data-table class="tabela-cartoes" :columns="[['header' => 'Fatura'], ['header' => 'Data'], ['header' => 'Valor da fatura', 'align' => 'right'], ['header' => 'Recebido ('.$m.')', 'align' => 'right'], ['header' => 'Ficou em aberto', 'align' => 'right']]">
                    @foreach($liquidacoes as $lq)
                        <tr data-clickable wire:key="lq-{{ $lq->id }}" onclick="Livewire.navigate('{{ route('fat.documentos.ver', $lq->fatura) }}')">
                            <td data-rotulo="Fatura"><span class="num" style="color:var(--text-strong)">{{ $lq->fatura->referencia() }}</span></td>
                            <td data-rotulo="Data"><span class="num" style="font-size:var(--text-xs)">{{ $lq->fatura->data->format('d/m/Y') }}</span></td>
                            <td data-rotulo="Valor da fatura" class="u-text-right"><span class="num">{{ $fmt($lq->fatura->total) }} {{ FatPdf::moeda($lq->fatura->moeda) }}</span></td>
                            <td data-rotulo="Recebido" class="u-text-right"><span class="num" style="color:var(--text-strong)">{{ $fmt($lq->valor) }}</span></td>
                            <td data-rotulo="Ficou em aberto" class="u-text-right"><span class="num">{{ $fmt($lq->aberto_depois) }} {{ FatPdf::moeda($lq->fatura->moeda) }}</span></td>
                        </tr>
                    @endforeach
                </x-ui.data-table>
            </x-ui.card>
            <x-ui.card title="Borderô" subtitle="O talão ou comprovativo do banco que prova este recebimento. Só a tua equipa o vê; não vai no PDF do recibo.">
                @if($doc->temComprovativo())
                    <div class="fat-bordero">
                        <x-ui.icon name="file-text" size="20" color="var(--money-in)" />
                        <div class="lista-simples__corpo">
                            <span class="lista-simples__titulo">{{ $doc->comprovativo_nome }}</span>
                            <span class="lista-simples__meta">Guardado com este recibo</span>
                        </div>
                        <div class="lista-simples__accoes">
                            <a class="btn btn--secondary btn--sm" href="{{ route('fat.documentos.bordero', $doc) }}" target="_blank" rel="noopener">Abrir</a>
                            <label class="btn btn--ghost btn--sm" style="cursor:pointer">Substituir
                                <input type="file" wire:model="novoComprovativo" accept="image/png,image/jpeg,image/webp,application/pdf" hidden>
                            </label>
                            @can('gerir-negocio')
                                <x-ui.icon-button size="sm" icon="trash-2" label="Remover o borderô" wire:click="removerComprovativo" wire:confirm="Remover o borderô deste recibo?" />
                            @endcan
                        </div>
                    </div>
                @else
                    <div class="fat-bordero">
                        <x-ui.icon name="triangle-alert" size="20" color="var(--status-due-fg)" />
                        <div class="lista-simples__corpo">
                            <span class="lista-simples__titulo">Ainda sem borderô</span>
                            <span class="lista-simples__meta">Fotografia ou PDF do talão, até 4 MB.</span>
                        </div>
                        <label class="btn btn--primary btn--sm" style="cursor:pointer"><x-ui.icon name="upload" size="15" class="btn__icon" /> Carregar borderô
                            <input type="file" wire:model="novoComprovativo" accept="image/png,image/jpeg,image/webp,application/pdf" hidden>
                        </label>
                    </div>
                @endif
                @error('novoComprovativo')<span class="field__hint field__hint--error">{{ $message }}</span>@enderror
            </x-ui.card>
            @if($doc->referencia_pagamento || $doc->notas)
                <x-ui.card title="Pagamento">
                    <p class="pessoal-muted">{{ $doc->meio_pagamento }}{{ $doc->referencia_pagamento ? ' · referência '.$doc->referencia_pagamento : '' }}</p>
                    @if($doc->notas)<p class="pessoal-muted" style="margin-top:6px">{!! nl2br(e($doc->notas)) !!}</p>@endif
                </x-ui.card>
            @endif
        @else
            <x-ui.card title="Linhas" :padding="0">
                <x-ui.data-table class="tabela-cartoes" :columns="[['header' => 'Código'], ['header' => 'Descrição'], ['header' => 'Qtd.', 'align' => 'right'], ['header' => 'Preço unit.', 'align' => 'right'], ['header' => 'Desc. %', 'align' => 'right'], ['header' => 'IVA %', 'align' => 'right'], ['header' => 'Valor', 'align' => 'right']]">
                    @foreach($doc->linhas as $ln)
                        <tr wire:key="ln-{{ $ln->id }}">
                            <td data-rotulo="Código"><span class="num" style="font-size:var(--text-xs)">{{ $ln->codigo }}</span></td>
                            <td data-rotulo="Descrição">
                                <span style="color:var(--text-strong)">{{ $ln->descricao }}</span>
                                @if($ln->detalhes)<span style="display:block;font-size:var(--text-xs);color:var(--text-muted);white-space:pre-line">{{ $ln->detalhes }}</span>@endif
                                @if($ln->motivo_isencao)<span style="display:block;font-size:var(--text-xs);color:var(--text-muted)">Isento: {{ $ln->motivo_isencao }}</span>@endif
                            </td>
                            <td data-rotulo="Qtd." class="u-text-right"><span class="num">{{ $fmt($ln->quantidade) }} {{ $ln->unidade }}</span></td>
                            <td data-rotulo="Preço unit." class="u-text-right"><span class="num">{{ $fmt($ln->preco) }}</span></td>
                            <td data-rotulo="Desc. %" class="u-text-right"><span class="num">{{ $fmt($ln->desconto_pct) }}</span></td>
                            <td data-rotulo="IVA %" class="u-text-right"><span class="num">{{ $fmt($ln->taxa_iva) }}</span></td>
                            <td data-rotulo="Valor" class="u-text-right"><span class="num" style="color:var(--text-strong)">{{ $fmt($ln->valor) }}</span></td>
                        </tr>
                    @endforeach
                </x-ui.data-table>
            </x-ui.card>

            <div class="grelha-2 grelha-2--colunas">
                <div class="pilha">
                    @if($doc->requisicao || $doc->condicao_pagamento || $doc->notas || $doc->origem_id)
                        <x-ui.card title="Outros dados">
                            <ul class="lista-simples">
                                @if($doc->requisicao)<li><span class="lista-simples__meta">Requisição</span> <span>{{ $doc->requisicao }}</span></li>@endif
                                @if($doc->condicao_pagamento)<li><span class="lista-simples__meta">Condição de pagamento</span> <span>{{ $doc->condicao_pagamento }}</span></li>@endif
                                @if($doc->origem)<li><span class="lista-simples__meta">Feita a partir de</span> <a href="{{ route('fat.documentos.ver', $doc->origem) }}" wire:navigate>{{ $doc->origem->referencia() }}</a></li>@endif
                                @if($doc->notas)<li><span class="lista-simples__meta">Observações</span> <span style="white-space:pre-line">{{ $doc->notas }}</span></li>@endif
                            </ul>
                        </x-ui.card>
                    @endif

                    @if($recebimentos->isNotEmpty())
                        <x-ui.card title="Recebimentos">
                            <ul class="lista-simples">
                                @foreach($recebimentos as $rb)
                                    <li wire:key="rb-{{ $rb->id }}">
                                        <div class="lista-simples__corpo">
                                            <a class="lista-simples__titulo" href="{{ route('fat.documentos.ver', $rb->recibo) }}" wire:navigate>{{ $rb->recibo->referencia() }}</a>
                                            <span class="lista-simples__meta">{{ $rb->recibo->data->format('d/m/Y') }}{{ $rb->recibo->meio_pagamento ? ' · '.$rb->recibo->meio_pagamento : '' }}</span>
                                        </div>
                                        <span class="num">{{ $fmt($rb->valor_documento) }} {{ $m }}</span>
                                    </li>
                                @endforeach
                            </ul>
                        </x-ui.card>
                    @endif
                </div>

                <x-ui.card title="Totais">
                    <table class="fat-totais">
                        <tr><td>Mercadoria/Serviços</td><td class="num">{{ $fmt($doc->subtotal) }}</td></tr>
                        <tr><td>Descontos</td><td class="num">{{ $fmt($doc->desconto) }}</td></tr>
                        <tr><td>IVA</td><td class="num">{{ $fmt($doc->iva) }}</td></tr>
                        <tr class="fat-totais__total"><td>Total ({{ $m }})</td><td class="num">{{ $fmt($doc->total) }}</td></tr>
                        @if($doc->moeda !== 'MZN')
                            <tr class="fat-totais__mt"><td>Total (MT)</td><td class="num">{{ $fmt($doc->total_mzn) }}</td></tr>
                        @endif
                    </table>
                </x-ui.card>
            </div>
        @endif
    @endif

    @if($descarregarAoAbrir && $doc)
        {{-- First screen after issuing: the PDF is saved to the computer or phone by itself, once. --}}
        <div wire:ignore hidden x-data x-init="setTimeout(() => { const a = document.createElement('a'); a.href = @js(route('fat.documentos.pdf', [$doc, 'descarregar' => 1])); a.download = ''; document.body.appendChild(a); a.click(); a.remove(); }, 500)"></div>
    @endif

    @if($dialogoPrevia && $doc)
        <x-ui.dialog :title="$doc->rascunho() ? 'Pré-visualização (rascunho)' : $doc->referencia()" :description="$doc->rascunho() ? 'Assim vai sair. Ainda sem número: só o recebe ao emitir.' : null" width="900" class="fat-previa" wire:click="$set('dialogoPrevia', false)">
            <x-slot:close><x-ui.icon-button icon="x" label="Fechar" wire:click="$set('dialogoPrevia', false)" /></x-slot:close>
            <iframe class="fat-previa__folha" title="Pré-visualização do documento" src="{{ route('fat.documentos.previa', $doc) }}?v={{ $previaVersao }}"></iframe>
            <x-slot:footer>
                <a class="btn btn--secondary btn--sm" href="{{ route('fat.documentos.pdf', $doc) }}" target="_blank" rel="noopener"><x-ui.icon name="file-text" size="15" class="btn__icon" /> Abrir em PDF</a>
                <a class="btn btn--secondary btn--sm" href="{{ route('fat.documentos.pdf', [$doc, 'descarregar' => 1]) }}"><x-ui.icon name="download" size="15" class="btn__icon" /> Descarregar</a>
                <x-ui.button size="sm" variant="primary" wire:click="$set('dialogoPrevia', false)">Fechar</x-ui.button>
            </x-slot:footer>
        </x-ui.dialog>
    @endif

    @if($dialogoEmail && $doc)
        <x-ui.dialog :title="'Enviar '.$doc->referencia().' por email'" description="O cliente recebe a mensagem com o PDF em anexo, em nome da tua empresa. As respostas vão para o email da empresa (Configurações)." width="560" wire:click="$set('dialogoEmail', false)">
            <x-slot:close><x-ui.icon-button icon="x" label="Fechar" wire:click="$set('dialogoEmail', false)" /></x-slot:close>
            <form wire:submit="enviarEmail" class="pilha pilha--12">
                <x-ui.alert-banner tone="info" title="Em fase beta">O email sai pelo servidor da Vencia com o nome da tua empresa. Alguns serviços (Outlook, Hotmail) podem pô-lo no Spam: confirma com o cliente na primeira vez.</x-ui.alert-banner>
                <x-ui.input label="Para" type="email" wire:model="emailPara" placeholder="email do cliente" :error="$errors->first('emailPara')" />
                @if(blank($doc->cliente?->email))
                    <label style="display:flex;gap:8px;align-items:center;font-size:var(--text-sm)"><input type="checkbox" wire:model="emailGuardarNoCliente"> Guardar este email na ficha do cliente</label>
                @endif
                <x-ui.input label="Assunto" wire:model="emailAssunto" :error="$errors->first('emailAssunto')" />
                <x-ui.textarea label="Mensagem" wire:model="emailMensagem" rows="7" :error="$errors->first('emailMensagem')"></x-ui.textarea>
                <p class="field__hint" style="margin:0">Anexo: {{ \App\Services\FatPdf::nomeFicheiro($doc) }}</p>
                <div class="linha-accoes">
                    <x-ui.button size="sm" variant="ghost" wire:click="$set('dialogoEmail', false)">Cancelar</x-ui.button>
                    <x-ui.button type="submit" size="sm" variant="primary" icon="send" wire:loading.attr="disabled" wire:target="enviarEmail">
                        <span wire:loading.remove wire:target="enviarEmail">Enviar</span>
                        <span wire:loading wire:target="enviarEmail">A enviar…</span>
                    </x-ui.button>
                </div>
            </form>
        </x-ui.dialog>
    @endif

    @if($dialogoCliente)
        <x-ui.dialog title="Novo cliente" description="Fica guardado para os próximos documentos." width="480" wire:click="$set('dialogoCliente', false)">
            <x-slot:close><x-ui.icon-button icon="x" label="Fechar" wire:click="$set('dialogoCliente', false)" /></x-slot:close>
            <form wire:submit="criarCliente" class="pilha pilha--12">
                <x-ui.input label="Nome" wire:model="novoClienteNome" :error="$errors->first('novoClienteNome')" autofocus />
                <x-ui.input label="NUIT" wire:model="novoClienteNuit" inputmode="numeric" :error="$errors->first('novoClienteNuit')" />
                <x-ui.textarea label="Morada" wire:model="novoClienteMorada" rows="3" hint="Uma linha por cada linha da morada, como deve aparecer no documento." :error="$errors->first('novoClienteMorada')"></x-ui.textarea>
                <div class="linha-accoes">
                    <x-ui.button size="sm" variant="ghost" wire:click="$set('dialogoCliente', false)">Cancelar</x-ui.button>
                    <x-ui.button type="submit" size="sm" variant="primary">Criar cliente</x-ui.button>
                </div>
            </form>
        </x-ui.dialog>
    @endif

    @if($dialogoAnular)
        <x-ui.dialog :title="'Anular '.($doc?->referencia() ?? '')" description="O documento fica marcado como anulado e o número não volta a ser usado. Não pode ser desfeito." width="480" wire:click="$set('dialogoAnular', false)">
            <x-slot:close><x-ui.icon-button icon="x" label="Fechar" wire:click="$set('dialogoAnular', false)" /></x-slot:close>
            <form wire:submit="anular" class="pilha pilha--12">
                <x-ui.textarea label="Motivo da anulação" wire:model="motivoAnulacao" rows="3" placeholder="Ex.: valor errado, emitida de novo com o n.º seguinte" :error="$errors->first('motivoAnulacao')"></x-ui.textarea>
                <div class="linha-accoes">
                    <x-ui.button size="sm" variant="ghost" wire:click="$set('dialogoAnular', false)">Não anular</x-ui.button>
                    <x-ui.button type="submit" size="sm" variant="primary">Anular documento</x-ui.button>
                </div>
            </form>
        </x-ui.dialog>
    @endif
</div>
