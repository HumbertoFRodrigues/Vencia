@php
    use App\Models\FatDocumento;
    use App\Services\FatPdf;

    $fmt = fn ($v) => number_format((float) $v, 2, ',', '.');
    $faturas = $this->faturas;
    $m = FatPdf::moeda($moeda);
    $comDivida = $clientes->filter(fn ($c) => in_array($c->id, $devedores, true));
    $semDivida = $clientes->reject(fn ($c) => in_array($c->id, $devedores, true));
@endphp
<div class="pilha fat-pagina" x-data="{
    ...window.venciaNumeros,
    get total() { let s = 0; for (const v of Object.values($wire.valores || {})) s += this.num(v); return this.r2(s); },
}">
    <x-ui.page-header title="Registar recebimento" back="Recibos" :back-href="route('fat.recibos')" />

    <div class="grelha-2 grelha-2--colunas">
        <x-ui.card title="Quem pagou">
            <div class="pilha pilha--12">
                <div class="field">
                    <label class="field__label" for="rc-cliente">Cliente</label>
                    <div class="field__select-wrap">
                        <select id="rc-cliente" class="field__select" wire:model.live="clienteId">
                            <option value="">Escolher cliente…</option>
                            @if($comDivida->isNotEmpty())
                                <optgroup label="Com faturas por receber">
                                    @foreach($comDivida as $cl)<option value="{{ $cl->id }}">{{ $cl->nome }}</option>@endforeach
                                </optgroup>
                            @endif
                            @if($semDivida->isNotEmpty())
                                <optgroup label="Sem faturas em aberto">
                                    @foreach($semDivida as $cl)<option value="{{ $cl->id }}">{{ $cl->nome }}</option>@endforeach
                                </optgroup>
                            @endif
                        </select>
                        <x-ui.icon name="chevron-down" size="15" color="var(--text-faint)" class="field__select-chevron" />
                    </div>
                    @error('clienteId')<span class="field__hint field__hint--error">{{ $message }}</span>@enderror
                </div>
                <div class="grelha-campos">
                    <x-ui.input label="Data do recebimento" type="date" wire:model="data" :error="$errors->first('data')" />
                    <x-ui.select label="Meio de pagamento" wire:model="meio" :options="\App\Livewire\Fat\ReciboNovo::MEIOS" />
                </div>
                <x-ui.input label="Referência (opcional)" wire:model="referencia" placeholder="N.º da transferência, do cheque ou do talão" :error="$errors->first('referencia')" />
            </div>
        </x-ui.card>

        <x-ui.card title="Em que moeda foi recebido">
            <div class="pilha pilha--12">
                <div class="grelha-campos">
                    <x-ui.select label="Moeda" wire:model.live="moeda" :options="collect(FatDocumento::MOEDAS)->map(fn ($n, $k) => ['value' => $k, 'label' => $n])->values()->all()" />
                    @if($moeda !== 'MZN')
                        <x-ui.input label="Câmbio (MT por 1 {{ $moeda }})" wire:model.live.debounce.500ms="cambio" inputmode="decimal" placeholder="64,20" :error="$errors->first('cambio')" />
                    @endif
                </div>
                <p class="pessoal-muted">Uma fatura noutra moeda é abatida pelo equivalente em meticais, ao câmbio com que foi emitida.</p>
                <x-ui.textarea label="Observações (opcional)" wire:model="notas" rows="2" :error="$errors->first('notas')"></x-ui.textarea>
                <div class="field">
                    <label class="field__label" for="rc-bordero">Borderô / comprovativo do banco (opcional)</label>
                    <input id="rc-bordero" type="file" class="fat-ficheiro" wire:model="comprovativo" accept="image/png,image/jpeg,image/webp,application/pdf">
                    <span class="field__hint {{ $errors->has('comprovativo') ? 'field__hint--error' : '' }}">{{ $errors->first('comprovativo') ?: 'Fotografia ou PDF do talão, até 4 MB. Fica guardado com o recibo e também pode ser acrescentado depois.' }}</span>
                </div>
            </div>
        </x-ui.card>
    </div>

    <x-ui.card title="Faturas a pagar" :subtitle="$clienteId === '' ? 'Escolhe o cliente para ver as faturas por receber.' : 'Escreve quanto foi recebido para cada fatura. Um valor menor do que o que falta deixa a fatura parcialmente paga.'" :padding="0">
        @if($faturas->isNotEmpty())
            <x-slot:action>
                <x-ui.button size="sm" icon="check" wire:click="tudoEmTodas">Recebeu tudo</x-ui.button>
            </x-slot:action>
        @endif
        <x-ui.data-table class="tabela-cartoes"
            :columns="[['header' => 'Fatura'], ['header' => 'Data'], ['header' => 'Total', 'align' => 'right'], ['header' => 'Falta receber', 'align' => 'right'], ['header' => 'Falta em '.$m, 'align' => 'right'], ['header' => 'Recebido agora ('.$m.')', 'align' => 'right']]"
            :empty="$faturas->isEmpty()"
        >
            @foreach($faturas as $f)
                @php
                    $mf = FatPdf::moeda($f->moeda);
                @endphp
                <tr wire:key="rcf-{{ $f->id }}">
                    <td data-rotulo="Fatura"><a href="{{ route('fat.documentos.ver', $f) }}" wire:navigate class="num" style="color:var(--text-strong)">{{ $f->referencia() }}</a></td>
                    <td data-rotulo="Data"><span class="num" style="font-size:var(--text-xs)">{{ $f->data->format('d/m/Y') }}</span></td>
                    <td data-rotulo="Total" class="u-text-right"><span class="num">{{ $fmt($f->total) }} {{ $mf }}</span></td>
                    <td data-rotulo="Falta receber" class="u-text-right"><span class="num">{{ $fmt($f->emAberto()) }} {{ $mf }}</span></td>
                    <td data-rotulo="Falta na moeda do recibo" class="u-text-right"><span class="num" style="color:var(--text-strong)">{{ $this->emAbertoAqui($f) > 0 ? $fmt($this->emAbertoAqui($f)) : '—' }}</span></td>
                    <td data-rotulo="Recebido agora" class="u-text-right">
                        <span style="display:inline-flex;gap:6px;align-items:center;justify-content:flex-end">
                            <span style="width:130px"><x-ui.input size="sm" wire:model="valores.{{ $f->id }}" inputmode="decimal" placeholder="0,00" aria-label="Valor recebido para {{ $f->referencia() }}" style="text-align:right" /></span>
                            <x-ui.button size="sm" variant="ghost" wire:click="tudo({{ $f->id }})">Tudo</x-ui.button>
                        </span>
                    </td>
                </tr>
            @endforeach
            <x-slot:emptyState>
                <x-ui.empty-state icon="receipt" :title="$clienteId === '' ? 'Escolhe o cliente' : 'Este cliente não tem faturas por receber'" :description="$clienteId === '' ? 'As faturas emitidas e ainda não pagas aparecem aqui.' : 'Só faturas já emitidas podem ser recebidas.'" />
            </x-slot:emptyState>
        </x-ui.data-table>
    </x-ui.card>

    @error('valores')
        <x-ui.alert-banner tone="danger" title="Não foi possível emitir o recibo">{{ $message }}</x-ui.alert-banner>
    @enderror

    <div class="fat-barra-total">
        <div>
            <span class="fat-barra-total__rotulo">Total recebido</span>
            <span class="fat-barra-total__valor num"><span x-text="fmt(total)">{{ $fmt($this->total) }}</span> {{ $m }}</span>
        </div>
        <x-ui.button variant="primary" icon="send" wire:click="emitir" x-bind:disabled="total <= 0"
            wire:confirm="Emitir o recibo? Recebe o número seguinte e as faturas ficam abatidas.">Emitir recibo</x-ui.button>
    </div>
</div>
