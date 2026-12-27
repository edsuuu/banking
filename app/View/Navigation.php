<?php

declare(strict_types=1);

namespace App\View;

use Illuminate\Support\Facades\Route;

final class Navigation
{
    /**
     * [rota, nome, ícone, o que dá para fazer]. O item só aparece quando a rota existe: cada fase entra no menu
     * ao criar a rota dela em routes/bank.
     */
    private const array BANK = [
        ['account.index', 'Conta', 'account_balance', 'Agência, número e saldo, com o que está retido à parte.'],
        ['statement.index', 'Extrato', 'receipt_long', 'Cada lançamento com o saldo depois dele, por período e tipo.'],
        ['transfer.index', 'Transferir', 'swap_horiz', 'Para outra conta, vendo o nome de quem recebe antes de enviar.'],
        ['pix.index', 'Pix', 'qr_code_2', 'Chaves, copia e cola, limites e devolução.'],
        ['withdrawals.index', 'Saques', 'outbound', 'O valor fica retido até o saque sair ou voltar.'],
        ['cards.index', 'Cartão', 'credit_card', 'Limite, compras, faturas e bloqueio do cartão simulado.'],
        ['refunds.index', 'Reembolsos', 'currency_exchange', 'O que voltou e o que pode voltar: Pix, compras e contestações.'],
        ['loans.index', 'Empréstimos', 'request_quote', 'Price e SAC, parcela a parcela, com atraso e encargos.'],
        ['debts.index', 'Dívidas', 'handshake', 'Acordo com desconto, e o que acontece quando ele quebra.'],
        ['consortium.index', 'Consórcio', 'groups', 'Cota, lance e assembleia com sorteio conferível.'],
        ['parameters.index', 'Parâmetros', 'tune', 'Taxas, limites e prazos, cada um com a fonte.'],
    ];

    private const array SHOP = [
        ['dashboard', 'Painel da loja', 'grid_view', ''],
        ['products.index', 'Produtos', 'inventory_2', ''],
        ['coupons.index', 'Cupons', 'sell', ''],
        ['customers.index', 'Clientes', 'group', ''],
        ['invoices.index', 'Cobranças', 'description', ''],
        ['links.index', 'Links', 'link', ''],
        ['webhooks.index', 'Webhooks', 'webhook', ''],
    ];

    private const array OPERATION = [
        ['operator.dashboard', 'Painel', 'monitoring', ''],
        ['operator.reviews.index', 'Análises', 'policy', ''],
        ['operator.contestations.index', 'Contestações', 'gavel', ''],
        ['operator.accounts.index', 'Contas', 'manage_accounts', ''],
        ['operator.audit', 'Auditoria', 'fact_check', ''],
        ['operator.health', 'Saúde', 'monitor_heart', ''],
    ];

    /** Quatro e o "Mais": com seis, os nomes se encostam em 375 px. */
    private const int BAR_SIZE = 4;

    private const array BAR = ['account.index', 'statement.index', 'transfer.index', 'pix.index'];

    /**
     * @return list<array{route: string, label: string, icon: string, description: string, url: string, isActive: bool}>
     */
    public function bank(): array
    {
        return $this->links(self::BANK);
    }

    /**
     * @return list<array{route: string, label: string, icon: string, description: string, url: string, isActive: bool}>
     */
    public function shop(): array
    {
        return $this->links(self::SHOP);
    }

    /**
     * @return list<array{route: string, label: string, icon: string, description: string, url: string, isActive: bool}>
     */
    public function operation(): array
    {
        return $this->links(self::OPERATION);
    }

    /**
     * @return list<array{route: string, label: string, icon: string, description: string, url: string, isActive: bool}>
     */
    public function bar(): array
    {
        return array_values(array_filter($this->bank(), fn (array $link): bool => in_array($link['route'], self::BAR, true)));
    }

    /**
     * @return list<array{route: string, label: string, icon: string, description: string, url: string, isActive: bool}>
     */
    public function operationBar(): array
    {
        return array_slice($this->operation(), 0, self::BAR_SIZE);
    }

    /**
     * @param  list<array{string, string, string, string}>  $items
     * @return list<array{route: string, label: string, icon: string, description: string, url: string, isActive: bool}>
     */
    private function links(array $items): array
    {
        $links = [];

        foreach ($items as [$route, $label, $icon, $description]) {
            if (! Route::has($route)) {
                continue;
            }

            $links[] = [
                'route' => $route,
                'label' => $label,
                'icon' => $icon,
                'description' => $description,
                'url' => route($route),
                'isActive' => request()->routeIs(str_replace('.index', '.*', $route)) || ($route === 'statement.index' && request()->routeIs('receipt.*')),
            ];
        }

        return $links;
    }
}
