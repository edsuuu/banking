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
        $user = $request->user();

        if (is_null($user?->openWallet())) {
            return redirect()->route($user?->isOperator() === true ? 'operator.dashboard' : 'account.open');
        }

        return $next($request);
    }
}
