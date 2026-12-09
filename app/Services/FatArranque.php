<?php

namespace App\Services;

use App\Models\Configuracao;
use App\Models\Conta;
use App\Models\FatArtigo;
use App\Models\FatCliente;
use App\Models\FatDocumento;
use App\Models\Plano;
use App\Models\User;
use App\Support\ContaActual;
use finfo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Sets up an invoicing conta in one go, for the super-admin: the owner (a
 * new user with a one-time password, or an existing one), the conta of type
 * "faturacao" on Pro with no end date and, when a starter pack is given, the
 * company data, logo, clients, catalogue and where each numbering continues.
 * The owner then only changes their password and email in O meu perfil.
 *
 * The starter pack is JSON (see chaves()); it never lives in the repository.
 */
class FatArranque
{
    /** The keys a starter pack may carry, as shown in the admin dialog. */
    public static function chaves(): string
    {
        return '{"fat": {"nuit", "morada", "contactos", "banco", "moeda", "cambio", "taxa_iva", "idioma", "condicao_pagamento", "rodape"}, '
            .'"logo": {"nome", "base64"}, "clientes": [{"nome", "nuit", "morada", "email", "telefone"}], '
            .'"artigos": [{"codigo", "descricao", "unidade", "preco", "taxa_iva"}], "numeracao": {"FA", "PF", "RC"}}';
    }

    /**
     * @param  array<string, mixed>  $pacote  the decoded starter pack (may be empty)
     * @return array{conta: Conta, user: User, password: ?string} password is null when the user already existed
     */
    public function criar(string $empresa, string $emailDono, string $nomeDono, array $pacote = [], ?string $passwordInicial = null): array
    {
        $pacote = $this->validar($pacote);

        return DB::transaction(function () use ($empresa, $emailDono, $nomeDono, $pacote, $passwordInicial): array {
            $user = User::query()->where('email', $emailDono)->first();
            $password = null;

            if (! $user) {
                // The one the super-admin chose, or a generated one. An existing user always keeps theirs.
                $password = filled($passwordInicial) ? $passwordInicial : Str::password(14, symbols: false);
                $user = User::create(['name' => $nomeDono ?: $empresa, 'email' => $emailDono, 'password' => $password]);
                // Created by the super-admin for a known person: no confirmation email to wait for.
                $user->forceFill(['email_verified_at' => Carbon::now()])->save();
            }

            $conta = app(PrepararConta::class)->criar($user, $empresa, Plano::query()->where('slug', 'fat-pro')->first() ?? Plano::query()->where('slug', 'pro')->first());
            $conta->forceFill(['tipo' => Conta::TIPO_FATURACAO])->save();

            ContaActual::usar($conta, function () use ($conta, $empresa, $pacote): void {
                $dados = Configuracao::obter('empresa', []);
                $dados['nome'] = $empresa;

                if ($logo = $pacote['logo'] ?? null) {
                    $caminho = 'contas/'.$conta->id.'/logos/'.Str::random(20).'.'.$logo['extensao'];
                    Storage::disk('public')->put($caminho, $logo['bytes']);
                    $dados['logo_path'] = $caminho;
                }
                Configuracao::query()->updateOrCreate(['chave' => 'empresa'], ['valor' => $dados]);

                if ($pacote['fat'] ?? []) {
                    Configuracao::query()->updateOrCreate(['chave' => 'fat'], ['valor' => $pacote['fat']]);
                }
                foreach ($pacote['clientes'] ?? [] as $c) {
                    FatCliente::create($c);
                }
                foreach ($pacote['artigos'] ?? [] as $a) {
                    FatArtigo::create($a);
                }
                foreach ($pacote['numeracao'] ?? [] as $tipo => $proximo) {
                    app(FatDocumentos::class)->definirProximoNumero($tipo, (int) Carbon::today()->year, (int) $proximo);
                }
            });

            return ['conta' => $conta, 'user' => $user, 'password' => $password];
        });
    }

    /**
     * Keeps only what a starter pack is allowed to set, checked.
     *
     * @param  array<string, mixed>  $pacote
     * @return array<string, mixed>
     */
    private function validar(array $pacote): array
    {
        $v = Validator::make($pacote, [
            'fat' => ['nullable', 'array'],
            'fat.nuit' => ['nullable', 'string', 'max:30'],
            'fat.morada' => ['nullable', 'string', 'max:600'],
            'fat.contactos' => ['nullable', 'string', 'max:600'],
            'fat.banco' => ['nullable', 'string', 'max:1000'],
            'fat.moeda' => ['nullable', 'in:'.implode(',', array_keys(FatDocumento::MOEDAS))],
            'fat.cambio' => ['nullable', 'numeric', 'gt:0'],
            'fat.taxa_iva' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'fat.idioma' => ['nullable', 'in:pt,en'],
            'fat.condicao_pagamento' => ['nullable', 'string', 'max:120'],
            'fat.rodape' => ['nullable', 'string', 'max:300'],
            'logo' => ['nullable', 'array'],
            'logo.base64' => ['required_with:logo', 'string', 'max:2800000'],
            'clientes' => ['nullable', 'array', 'max:500'],
            'clientes.*.nome' => ['required', 'string', 'max:255'],
            'clientes.*.nuit' => ['nullable', 'string', 'max:30'],
            'clientes.*.morada' => ['nullable', 'string', 'max:1000'],
            'clientes.*.email' => ['nullable', 'email', 'max:255'],
            'clientes.*.telefone' => ['nullable', 'string', 'max:60'],
            'artigos' => ['nullable', 'array', 'max:1000'],
            'artigos.*.codigo' => ['nullable', 'string', 'max:40'],
            'artigos.*.descricao' => ['required', 'string', 'max:500'],
            'artigos.*.unidade' => ['nullable', 'string', 'max:10'],
            'artigos.*.preco' => ['required', 'numeric', 'min:0'],
            'artigos.*.taxa_iva' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'numeracao' => ['nullable', 'array'],
            'numeracao.*' => ['integer', 'min:1'],
        ]);

        if ($v->fails()) {
            throw new RuntimeException('O pacote de arranque tem um erro: '.$v->errors()->first());
        }

        $limpo = [];
        $so = fn (array $linha, array $chaves) => array_intersect_key($linha, array_flip($chaves));

        if (is_array($pacote['fat'] ?? null)) {
            $limpo['fat'] = array_map('strval', $so($pacote['fat'], ['nuit', 'morada', 'contactos', 'banco', 'moeda', 'cambio', 'taxa_iva', 'idioma', 'condicao_pagamento', 'rodape']));
        }
        $limpo['clientes'] = array_map(fn ($c) => $so((array) $c, ['nome', 'nuit', 'morada', 'email', 'telefone']), $pacote['clientes'] ?? []);
        $limpo['artigos'] = array_map(fn ($a) => array_filter($so((array) $a, ['codigo', 'descricao', 'unidade', 'preco', 'taxa_iva']), fn ($v) => $v !== null && $v !== '') + ['unidade' => 'UN', 'taxa_iva' => 16], $pacote['artigos'] ?? []);
        $limpo['numeracao'] = array_intersect_key((array) ($pacote['numeracao'] ?? []), FatDocumento::TIPOS);

        if (is_array($pacote['logo'] ?? null)) {
            $limpo['logo'] = $this->logo((string) $pacote['logo']['base64']);
        }

        return $limpo;
    }

    /**
     * A logo arrives as base64 text; it is kept only if its bytes really are a raster image.
     *
     * @return array{bytes: string, extensao: string}
     */
    private function logo(string $base64): array
    {
        $bytes = base64_decode(preg_replace('/^data:[^,]+,/', '', $base64), true);
        $tipo = $bytes === false ? null : (new finfo(FILEINFO_MIME_TYPE))->buffer($bytes);
        $extensao = ['image/png' => 'png', 'image/jpeg' => 'jpg', 'image/webp' => 'webp', 'image/gif' => 'gif'][$tipo] ?? null;

        if (! $extensao || strlen($bytes) > 2 * 1024 * 1024) {
            throw new RuntimeException('O logótipo do pacote de arranque tem de ser PNG, JPG, WebP ou GIF até 2 MB.');
        }

        return ['bytes' => $bytes, 'extensao' => $extensao];
    }
}
