<?php

namespace App\Http\Middleware;

use App\Support\ContaActual;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Keeps each type of conta in its own Empresa area. An invoicing conta
 * (Conta::faturacao()) opening a subscriptions page is sent to its invoicing
 * panel; the invoicing pages do not exist for any other conta. Runs after
 * DefinirConta. Usage: AreaDaConta::class.':faturacao' or ':assinaturas'.
 */
class AreaDaConta
{
    public function handle(Request $request, Closure $next, string $area): Response
    {
        $faturacao = (bool) ContaActual::get()?->faturacao();

        if ($area === 'faturacao' && ! $faturacao) {
            abort(404);
        }

        if ($area === 'assinaturas' && $faturacao) {
            return redirect()->route('fat.painel');
        }

        return $next($request);
    }
}
