<?php

namespace App\Providers;

use App\Contracts\GatewayPagamento;
use App\Enums\Papel;
use App\Http\Middleware\AreaDaConta;
use App\Http\Middleware\DefinirConta;
use App\Mail\TransporteBrevo;
use App\Mail\TransportePhpMail;
use App\Models\Configuracao;
use App\Models\FatDocumento;
use App\Models\Fatura;
use App\Models\User;
use App\Services\FinancasPessoais;
use App\Services\Pagamentos\GatewayManual;
use App\Services\Pagamentos\GatewayMpesa;
use App\Services\Pagamentos\MpesaConfig;
use App\Services\Totais;
use App\Support\ContaActual;
use Illuminate\Auth\Middleware\EnsureEmailIsVerified;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;
use Livewire\Livewire;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // One per request (and per test): the conta never leaks from one request into the next.
        $this->app->scoped(ContaActual::class);

        // Plan invoices: paid by hand, plus "Pagar já com M-Pesa" once it is switched on with its keys (Admin → Plataforma or .env).
        $this->app->bind(GatewayPagamento::class, fn () => MpesaConfig::activo()
            ? $this->app->make(GatewayMpesa::class)
            : $this->app->make(GatewayManual::class));
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Links in emails (password reset, reminders) are built from APP_URL,
        // never from the request's Host header, and always https in production.
        if ($this->app->isProduction() && config('app.url')) {
            URL::forceRootUrl(config('app.url'));

            if (str_starts_with((string) config('app.url'), 'https://')) {
                URL::forceScheme('https');
            }
        }

        // Coarse per-IP backstop for the login/forgot-password/reset-password
        // forms (see routes/web.php's `throttle:login` middleware). The
        // precise per-email+IP throttle that actually produces the friendly
        // pt-PT message lives in LoginController — this is just a wider net
        // against raw request flooding from a single IP across many emails.
        RateLimiter::for('login', function (Request $request) {
            return Limit::perMinute(20)->by($request->ip());
        });

        // Sign-ups: a handful per IP per hour is plenty for people, useless for bots.
        RateLimiter::for('registo', function (Request $request) {
            return Limit::perHour(5)->by($request->ip());
        });

        $this->definirPermissoes();

        // "Função mail() do servidor" in Admin → Plataforma: sends with no SMTP account.
        Mail::extend('phpmail', fn () => new TransportePhpMail);
        Mail::extend('brevo', fn (array $config) => new TransporteBrevo((string) ($config['key'] ?? '')));

        // Livewire's update requests re-run these from the page's route, so a blocked user or a suspended conta is stopped there too.
        Livewire::addPersistentMiddleware([DefinirConta::class, EnsureEmailIsVerified::class, AreaDaConta::class]);

        // Sidebar nav items + "a vencer"/"a receber" badges, shared with every
        // page rendered through layouts.app. Kept as a lightweight composer
        // (not a Livewire component) so the shell never re-renders on inner
        // Livewire interactions.
        View::composer('layouts.app', function ($view): void {
            $painel = match (true) {
                request()->routeIs('pessoal.*') => 'pessoal',
                request()->routeIs('admin.*') => 'admin',
                default => 'empresa',
            };

            if ($painel === 'admin') {
                $definitions = [
                    ['id' => 'visao', 'label' => 'Visão geral', 'icon' => 'layout-dashboard', 'route' => 'admin.visao'],
                    ['grupo' => 'Clientes da plataforma', 'id' => 'contas', 'label' => 'Contas', 'icon' => 'briefcase', 'route' => 'admin.contas'],
                    ['grupo' => 'Clientes da plataforma', 'id' => 'utilizadores', 'label' => 'Utilizadores', 'icon' => 'users', 'route' => 'admin.utilizadores'],
                    ['grupo' => 'Negócio', 'id' => 'faturas', 'label' => 'Faturação', 'icon' => 'banknote', 'route' => 'admin.faturas', 'badge' => Fatura::query()->where('estado', Fatura::EM_ANALISE)->count()],
                    ['grupo' => 'Negócio', 'id' => 'planos', 'label' => 'Planos', 'icon' => 'package', 'route' => 'admin.planos'],
                    ['grupo' => 'Sistema', 'id' => 'plataforma', 'label' => 'Plataforma', 'icon' => 'settings', 'route' => 'admin.plataforma'],
                    ['grupo' => 'Sistema', 'id' => 'actividade', 'label' => 'Actividade', 'icon' => 'history', 'route' => 'admin.actividade'],
                ];
            } elseif ($painel === 'pessoal') {
                $definitions = [
                    ['grupo' => 'O teu dinheiro', 'id' => 'resumo', 'label' => 'Resumo', 'icon' => 'layout-dashboard', 'route' => 'pessoal.resumo', 'badge' => app(FinancasPessoais::class)->nAtrasoHoje()],
                    ['grupo' => 'O teu dinheiro', 'id' => 'movimentos', 'label' => 'Movimentos', 'icon' => 'list', 'route' => 'pessoal.movimentos'],
                    ['grupo' => 'O teu dinheiro', 'id' => 'fixos', 'label' => 'Fixos mensais', 'icon' => 'repeat', 'route' => 'pessoal.fixos'],
                    ['grupo' => 'Planear', 'id' => 'orcamentos', 'label' => 'Orçamentos', 'icon' => 'target', 'route' => 'pessoal.orcamentos'],
                    ['grupo' => 'Planear', 'id' => 'saldos', 'label' => 'Saldos e metas', 'icon' => 'piggy-bank', 'route' => 'pessoal.saldos'],
                    ['grupo' => 'Planear', 'id' => 'analise', 'label' => 'Análise', 'icon' => 'chart-line', 'route' => 'pessoal.analise'],
                ];
            } elseif (ContaActual::get()?->faturacao()) {
                // An invoicing conta: its own Empresa menu (App\Livewire\Fat).
                $definitions = [
                    ['grupo' => 'Dia a dia', 'id' => 'fat-painel', 'label' => 'Painel', 'icon' => 'layout-dashboard', 'route' => 'fat.painel'],
                    ['grupo' => 'Dia a dia', 'id' => 'fat-faturas', 'label' => 'Faturas', 'icon' => 'file-text', 'route' => 'fat.faturas'],
                    ['grupo' => 'Dia a dia', 'id' => 'fat-proformas', 'label' => 'Pro formas', 'icon' => 'file-spreadsheet', 'route' => 'fat.proformas'],
                    ['grupo' => 'Dia a dia', 'id' => 'fat-recibos', 'label' => 'Recibos', 'icon' => 'receipt', 'route' => 'fat.recibos'],
                    ['grupo' => 'Dia a dia', 'id' => 'fat-em-aberto', 'label' => 'Por receber', 'icon' => 'hand-coins', 'route' => 'fat.em-aberto'],
                    ['grupo' => 'Dia a dia', 'id' => 'fat-conciliacao', 'label' => 'Conciliação', 'icon' => 'circle-check', 'route' => 'fat.conciliacao'],
                    ['grupo' => 'Cadastros', 'id' => 'fat-clientes', 'label' => 'Clientes', 'icon' => 'users', 'route' => 'fat.clientes'],
                    ['grupo' => 'Cadastros', 'id' => 'fat-artigos', 'label' => 'Serviços', 'icon' => 'package', 'route' => 'fat.artigos'],
                    ['grupo' => 'A tua empresa', 'id' => 'equipa', 'label' => 'Equipa', 'icon' => 'user-plus', 'route' => 'conta.equipa', 'can' => 'gerir-conta'],
                    ['grupo' => 'A tua empresa', 'id' => 'plano', 'label' => 'Plano', 'icon' => 'credit-card', 'route' => 'conta.plano', 'can' => 'gerir-conta'],
                    ['grupo' => 'A tua empresa', 'id' => 'fat-configuracoes', 'label' => 'Configurações', 'icon' => 'settings', 'route' => 'fat.configuracoes', 'can' => 'gerir-negocio'],
                ];
                $definitions = array_values(array_filter($definitions, fn (array $item) => ! isset($item['can']) || Gate::allows($item['can'])));
            } else {
                $totais = app(Totais::class)->calcular();

                $definitions = [
                    ['grupo' => 'Dia a dia', 'id' => 'dashboard', 'label' => 'Dashboard', 'icon' => 'layout-dashboard', 'route' => 'dashboard'],
                    ['grupo' => 'Dia a dia', 'id' => 'clientes', 'label' => 'Clientes', 'icon' => 'users', 'route' => 'clientes.index'],
                    ['grupo' => 'Dia a dia', 'id' => 'servicos', 'label' => 'Serviços', 'icon' => 'package', 'route' => 'servicos.index'],
                    ['grupo' => 'Dia a dia', 'id' => 'vencimentos', 'label' => 'Vencimentos', 'icon' => 'calendar-clock', 'route' => 'vencimentos.index', 'badge' => $totais['aVencer']],
                    ['grupo' => 'Dia a dia', 'id' => 'pagamentos', 'label' => 'Pagamentos', 'icon' => 'banknote', 'route' => 'pagamentos.index', 'badge' => $totais['nAReceber']],
                    ['grupo' => 'Análise', 'id' => 'financas', 'label' => 'Finanças', 'icon' => 'chart-line', 'route' => 'financas.index', 'can' => 'gerir-negocio'],
                    ['grupo' => 'Análise', 'id' => 'historico', 'label' => 'Histórico', 'icon' => 'history', 'route' => 'historico.index', 'can' => 'gerir-negocio'],
                    ['grupo' => 'A tua empresa', 'id' => 'equipa', 'label' => 'Equipa', 'icon' => 'user-plus', 'route' => 'conta.equipa', 'can' => 'gerir-conta'],
                    ['grupo' => 'A tua empresa', 'id' => 'plano', 'label' => 'Plano', 'icon' => 'credit-card', 'route' => 'conta.plano', 'can' => 'gerir-conta'],
                    ['grupo' => 'A tua empresa', 'id' => 'configuracoes', 'label' => 'Configurações', 'icon' => 'settings', 'route' => 'configuracoes.index', 'can' => 'gerir-negocio'],
                ];
                $definitions = array_values(array_filter($definitions, fn (array $item) => ! isset($item['can']) || Gate::allows($item['can'])));
            }

            $navActive = null;
            $navItems = array_map(function (array $item) use (&$navActive): array {
                $item['href'] = Route::has($item['route']) ? route($item['route']) : '#';

                // "fat.faturas" also lights up for "fat.faturas.nova".
                if (Route::has($item['route']) && request()->routeIs($item['route'], $item['route'].'.*')) {
                    $navActive = $item['id'];
                }

                return $item;
            }, $definitions);

            // An open document lights up the list of its own type.
            $aberto = request()->route('documento');
            if ($aberto instanceof FatDocumento) {
                $navActive = ['FA' => 'fat-faturas', 'PF' => 'fat-proformas', 'RC' => 'fat-recibos'][$aberto->tipo] ?? $navActive;
            }

            // An invoicing conta works under its own logo (Configurações → Logótipo) in its Empresa area.
            $marcaLogo = null;
            if ($painel === 'empresa' && ContaActual::get()?->faturacao()) {
                $logo = Configuracao::obter('empresa', [])['logo_path'] ?? null;
                $marcaLogo = $logo && Storage::disk('public')->exists($logo) ? Storage::disk('public')->url($logo) : null;
            }

            $view->with([
                'marcaLogo' => $marcaLogo,
                'marcaNome' => $marcaLogo ? (string) ContaActual::get()->nome : 'Vencia',
                'navItems' => $navItems,
                'navActive' => $navActive,
                'contaFaturacao' => (bool) ContaActual::get()?->faturacao(),
                'painel' => $painel,
                'avisoPlano' => $painel === 'empresa' ? $this->avisoPlano() : null,
            ]);
        });
    }

    /**
     * Who may do what inside a conta (see App\Enums\Papel), plus the
     * platform's super-admin. Used by routes (`can:`), Livewire actions and
     * the menu above.
     */
    /**
     * A thin bar for the dono in the last days of a trial or paid plan, so the
     * end never comes as a surprise (the emails can land in spam).
     *
     * @return array{texto: string, tom: string}|null
     */
    private function avisoPlano(): ?array
    {
        $conta = ContaActual::get();
        if (! $conta || ! $conta->plano_ate || $conta->planoExpirado() || ! Gate::allows('gerir-conta')) {
            return null;
        }

        $dias = (int) Carbon::today()->diffInDays($conta->plano_ate, false);
        if ($dias > 5) {
            return null;
        }

        $quando = match ($dias) {
            0 => 'hoje',
            1 => 'amanhã',
            default => 'em '.$dias.' dias ('.$conta->plano_ate->format('d/m').')',
        };

        return [
            'texto' => $conta->em_teste
                ? 'O teu período de teste do '.$conta->planoEfectivo()->nome.' acaba '.$quando.'. Depois a conta passa para o Grátis (os dados ficam guardados).'
                : 'O teu plano '.$conta->planoEfectivo()->nome.' termina '.$quando.'. Renova para continuar sem interrupção.',
            'tom' => $dias <= 1 ? 'warning' : 'info',
        ];
    }

    private function definirPermissoes(): void
    {
        Gate::define('super-admin', fn (User $user) => $user->super_admin);
        Gate::define('gerir-conta', fn (User $user) => ContaActual::papel() === Papel::Dono);
        Gate::define('gerir-negocio', fn (User $user) => (bool) ContaActual::papel()?->podeGerirNegocio());
        Gate::define('retirar', fn (User $user) => ContaActual::papel() === Papel::Dono);
    }
}
