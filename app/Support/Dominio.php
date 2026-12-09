<?php

namespace App\Support;

use App\Models\Configuracao;
use App\Models\Conta;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * A conta's own domain (contas.dominio): the company opens the app at its
 * address, e.g. faturas.empresa.co.mz, and sees its own name and logo.
 *
 * The domain only reaches this app after it is pointed at the server and
 * added there (an alias/addon domain with its certificate), so a conta that
 * merely types a domain here gains nothing until the server answers for it.
 */
class Dominio
{
    /** "https://WWW.Empresa.co.mz/entrar" becomes "empresa.co.mz". */
    public static function normalizar(string $valor): string
    {
        $host = mb_strtolower(trim($valor));
        $host = preg_replace('#^[a-z][a-z0-9+.-]*://#', '', $host);
        $host = preg_replace('#[/?\#].*$#', '', $host);
        $host = preg_replace('#:\d+$#', '', $host);
        $host = rtrim($host, '.');

        return preg_replace('#^www\.#', '', $host);
    }

    /** A real host name with at least one dot: not an IP address, not "localhost". */
    public static function valido(string $host): bool
    {
        return strlen($host) <= 190
            && ! filter_var($host, FILTER_VALIDATE_IP)
            && (bool) preg_match('/^(?=.{4,190}$)([a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,24}$/', $host);
    }

    /** The platform's own host (from APP_URL), without "www.". */
    public static function principal(): string
    {
        return self::normalizar((string) (parse_url((string) config('app.url'), PHP_URL_HOST) ?: ''));
    }

    /** True for the platform's address and anything under it: those can never belong to a conta. */
    public static function daPlataforma(string $host): bool
    {
        $principal = self::principal();

        return $principal !== '' && ($host === $principal || str_ends_with($host, '.'.$principal));
    }

    /** What /dominio-ok answers for a host: proves the domain reaches this very app. */
    public static function token(string $host): string
    {
        return substr(hash_hmac('sha256', self::normalizar($host), (string) config('app.key')), 0, 32);
    }

    /** The conta this request's host belongs to, when it is not the platform's own address. */
    public static function resolver(Request $request): ?Conta
    {
        $host = self::normalizar($request->getHost());

        if ($host === '' || self::daPlataforma($host) || ! self::valido($host)) {
            return null;
        }

        try {
            $id = Cache::remember('dominio:'.$host, 300, fn () => (int) Conta::query()->where('dominio', $host)->value('id'));

            return $id ? Conta::query()->find($id) : null;
        } catch (Throwable) {
            // Before the column exists (an update not applied yet) there are simply no domains.
            return null;
        }
    }

    public static function esquecer(?string $host): void
    {
        if ($host) {
            Cache::forget('dominio:'.$host);
        }
    }

    /** The conta of the domain being visited (set by the DominioDaConta middleware), or null. */
    public static function conta(): ?Conta
    {
        return app()->bound('conta.dominio') ? app('conta.dominio') : null;
    }

    /** Name and logo to show on the sign-in pages of a conta's domain. */
    public static function marca(): ?array
    {
        if (! $conta = self::conta()) {
            return null;
        }

        $empresa = Configuracao::withoutGlobalScope('conta')->where('conta_id', $conta->id)->where('chave', 'empresa')->value('valor') ?? [];
        $logo = $empresa['logo_path'] ?? null;

        return [
            'nome' => (string) ($empresa['nome'] ?? $conta->nome),
            'logo' => $logo && Storage::disk('public')->exists($logo) ? Storage::disk('public')->url($logo) : null,
        ];
    }
}
