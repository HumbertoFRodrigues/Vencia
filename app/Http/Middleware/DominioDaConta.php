<?php

namespace App\Http\Middleware;

use App\Support\Dominio;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;
use Symfony\Component\HttpFoundation\Response;

/**
 * When the visit comes through a conta's own domain, remembers that conta for
 * the request and builds every link on that same domain, so the person stays
 * on their company's address. Visits to the platform's address pass untouched.
 */
class DominioDaConta
{
    public function handle(Request $request, Closure $next): Response
    {
        // Nothing carries over from an earlier request handled by the same process.
        app()->forgetInstance('conta.dominio');

        if ($conta = Dominio::resolver($request)) {
            app()->instance('conta.dominio', $conta);
            URL::forceRootUrl($request->getSchemeAndHttpHost().$request->getBaseUrl());
            URL::forceScheme($request->isSecure() ? 'https' : 'http');
        }

        return $next($request);
    }
}
