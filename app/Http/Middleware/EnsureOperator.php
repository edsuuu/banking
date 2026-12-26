<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class EnsureOperator
{
    /**
     * 404, e não 403: quem não é operador não fica sabendo que a tela existe. Vale só para abrir a página; quem protege
     * cada ação é o ActsAsOperator, dentro do componente.
     *
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless($request->user()?->isOperator() === true, 404);

        return $next($request);
    }
}
