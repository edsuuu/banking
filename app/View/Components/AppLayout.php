<?php

declare(strict_types=1);

namespace App\View\Components;

use App\Models\User;
use App\View\Navigation;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\Component;

final class AppLayout extends Component
{
    public function __construct(private readonly Navigation $navigation, public ?string $title = null) {}

    /**
     * @return list<string>
     */
    private function initials(User $user): array
    {
        $words = preg_split('/\s+/', mb_trim($user->name)) ?: [];

        return array_map(fn (string $word): string => mb_strtoupper(mb_substr($word, 0, 1)), array_slice($words, 0, 2));
    }

    /**
     * @param  list<array{route: string, label: string, icon: string, description: string, url: string, isActive: bool}>  $links
     */
    private function hasActive(array $links): bool
    {
        return in_array(true, array_column($links, 'isActive'), true);
    }

    public function render(): View
    {
        $user = Auth::user() ?? abort(401);
        $operationLinks = $user->isOperator() ? $this->navigation->operation() : [];
        // Operador sem conta aberta não tem o que fazer no banco nem na loja.
        $isOnlyOperator = $operationLinks !== [] && is_null($user->openWallet());
        $bankLinks = $isOnlyOperator ? [] : $this->navigation->bank();
        $shopLinks = $isOnlyOperator ? [] : $this->navigation->shop();
        $barLinks = $isOnlyOperator ? $this->navigation->operationBar() : $this->navigation->bar();

        return view('layouts.app', [
            'bankLinks' => $bankLinks,
            'shopLinks' => $shopLinks,
            'operationLinks' => $operationLinks,
            'isInShop' => $this->hasActive($shopLinks),
            'barLinks' => $barLinks,
            'isInMenu' => ! $this->hasActive($barLinks) && ($this->hasActive([...$bankLinks, ...$shopLinks, ...$operationLinks]) || request()->routeIs('settings.*')),
            'userName' => $user->name,
            'userInitials' => implode('', $this->initials($user)),
        ]);
    }
}
