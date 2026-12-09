@php
    use App\Models\FatDocumento;
    use Illuminate\Support\Facades\Storage;

    $logoActual = ($empresa['logo_path'] ?? null) ? Storage::disk('public')->url($empresa['logo_path']) : null;
@endphp
<div class="pilha fat-pagina">
    <x-ui.page-header :eyebrow="\App\Support\ContaActual::get()?->nome" title="Configurações" />

    <div class="grelha-2 grelha-2--colunas">
        <div class="pilha">
            <x-ui.card title="A empresa" subtitle="Aparece no topo de todos os documentos, por baixo do logótipo.">
                <form wire:submit="guardarEmpresa" class="pilha pilha--12">
                    <x-ui.input label="Nome da empresa" wire:model="nome" :error="$errors->first('nome')" />
                    <div class="grelha-campos">
                        <x-ui.input label="NUIT" wire:model="nuit" inputmode="numeric" :error="$errors->first('nuit')" />
                        <x-ui.input label="Email da empresa" type="email" wire:model="email" hint="Quando um documento é enviado por email, as respostas do cliente chegam aqui." :error="$errors->first('email')" />
                    </div>
                    <x-ui.textarea label="Morada" wire:model="morada" rows="3" hint="Uma linha por cada linha, como deve sair no documento." :error="$errors->first('morada')"></x-ui.textarea>
                    <x-ui.textarea label="Contactos" wire:model="contactos" rows="2" placeholder="email@empresa.co.mz&#10;Contacto: +258 84 000 0000" hint="Email e telefones que os clientes vêem no documento." :error="$errors->first('contactos')"></x-ui.textarea>
                    <div>
                        <label style="cursor:pointer;display:inline-block">
                            <input type="file" wire:model="novoLogo" accept="image/png,image/jpeg,image/webp,image/gif" style="display:none" />
                            <x-ui.logo-slot :size="64" :src="$novoLogo ? $novoLogo->temporaryUrl() : $logoActual" label="Logótipo" hint="PNG ou JPG até 2 MB. Quanto maior a imagem, mais nítido fica impresso." />
                        </label>
                        @if($errors->first('novoLogo'))
                            <div class="field__hint field__hint--error" style="margin-top:4px">{{ $errors->first('novoLogo') }}</div>
                        @endif
                    </div>
                    <div class="linha-accoes"><x-ui.button type="submit" size="sm" variant="primary">Guardar</x-ui.button></div>
                </form>
            </x-ui.card>

            <x-ui.card title="Numeração de {{ $ano }}" subtitle="Cada tipo de documento tem a sua sequência, que recomeça em 1 todos os anos. Se já emitiste documentos este ano noutro programa, indica aqui de onde continua.">
                <div class="pilha pilha--12">
                    @foreach(FatDocumento::TIPOS as $t => [$singular, $plural])
                        <div wire:key="num-{{ $t }}">
                            <form wire:submit="guardarNumero('{{ $t }}')" style="display:flex;gap:8px;align-items:flex-start;flex-wrap:wrap">
                                <div style="flex:1;min-width:200px">
                                    <x-ui.input :label="'Próxim'.($t === FatDocumento::RECIBO ? 'o ' : 'a ').mb_strtolower($singular)" wire:model="proximos.{{ $t }}" inputmode="numeric" :suffix="'/ '.$ano" :error="$errors->first('proximos.'.$t)"
                                        :hint="isset($emitidos[$t]) ? 'Última emitida: n.º '.$emitidos[$t].'/'.$ano : 'Ainda nenhuma emitida este ano.'" />
                                </div>
                                <div style="padding-top:23px"><x-ui.button type="submit">Definir</x-ui.button></div>
                            </form>
                        </div>
                    @endforeach
                    <p class="field__hint" style="margin:0">Só é possível avançar a numeração: um número já usado nunca volta a ser dado.</p>
                </div>
            </x-ui.card>
        </div>

        <x-ui.card title="Documentos" subtitle="Como saem as faturas, pro formas e recibos, e o que vem preenchido num documento novo.">
            <form wire:submit="guardarDocumentos" class="pilha pilha--12">
                <x-ui.select label="Idioma dos documentos" wire:model="idioma" :options="[['value' => 'pt', 'label' => 'Português (Fatura, Recibo)'], ['value' => 'en', 'label' => 'Inglês (Invoice, Receipt)']]" hint="Só muda o PDF que o cliente recebe. A aplicação continua em português." />
                <div class="grelha-campos">
                    <x-ui.select label="Moeda habitual" wire:model.live="moeda" :options="collect(FatDocumento::MOEDAS)->map(fn ($n, $k) => ['value' => $k, 'label' => $n])->values()->all()" />
                    @if($moeda !== 'MZN')
                        <x-ui.input label="Câmbio habitual (MT por 1 {{ $moeda }})" wire:model="cambio" inputmode="decimal" placeholder="64,20" hint="Pode ser mudado em cada documento." :error="$errors->first('cambio')" />
                    @endif
                </div>
                <div class="grelha-campos">
                    <x-ui.input label="IVA habitual" wire:model="taxaIva" inputmode="decimal" suffix="%" :error="$errors->first('taxaIva')" />
                    <x-ui.input label="Condição de pagamento" wire:model="condicao" placeholder="Pronto pagamento" :error="$errors->first('condicao')" />
                </div>
                <x-ui.textarea label="Dados bancários" wire:model="banco" rows="4" placeholder="Conta 000000000 | NIB 0000 0000 0000 0000 0000 0 — BANCO (USD)&#10;Conta 000000000 | NIB 0000 0000 0000 0000 0000 0 — BANCO (MZN)" hint="Impressos em cada fatura e pro forma. Uma conta por linha." :error="$errors->first('banco')"></x-ui.textarea>
                <x-ui.input label="Rodapé (opcional)" wire:model="rodape" placeholder="Ex.: Obrigado pela preferência" :error="$errors->first('rodape')" />
                <div class="linha-accoes"><x-ui.button type="submit" size="sm" variant="primary">Guardar</x-ui.button></div>
            </form>
        </x-ui.card>
    </div>
</div>
