<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class EnsureAccountIsOpen
{
    /**
     * Só leva a pessoa para a abertura. Quem protege o dinheiro é MovesMoney::account(), dentro da ação:
     * o Livewire não reaplica este middleware no pedido de atualização.
     *
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if (is_null($request->user()?->openWallet())) {
            return redirect()->route('account.open');
        }

        return $next($request);
    }
}
