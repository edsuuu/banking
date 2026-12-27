<?php

declare(strict_types=1);

namespace Tests\Unit\Domain\Ledger;

use App\Domain\Ledger\AccountKind;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class AccountKindTest extends TestCase
{
    #[DataProvider('chart')]
    public function test_reads_the_kind_from_the_code(string $code, AccountKind $kind, bool $allowsNegative): void
    {
        $this->assertSame($kind, AccountKind::fromCode($code));
        $this->assertSame($allowsNegative, $kind->allowsNegative());
    }

    /**
     * @return array<string, array{string, AccountKind, bool}>
     */
    public static function chart(): array
    {
        return [
            'cliente' => ['customer:7', AccountKind::Customer, false],
            'retido' => ['held:7', AccountKind::Held, false],
            'a liberar' => ['pending:7', AccountKind::Pending, false],
            'liquidação' => ['settlement', AccountKind::Settlement, true],
            'empréstimos' => ['loans_receivable', AccountKind::LoansReceivable, true],
            'fundo comum' => ['consortium_fund:3', AccountKind::ConsortiumFund, false],
            'reserva' => ['consortium_reserve:3', AccountKind::ConsortiumReserve, false],
            'adiantamento' => ['consortium_receivable:3', AccountKind::ConsortiumReceivable, true],
            'cartão' => ['card_receivable:3', AccountKind::CardReceivable, true],
            'crédito provisório' => ['disputes_provisional', AccountKind::DisputesProvisional, true],
            'custo do banco' => ['dispute_losses', AccountKind::DisputeLosses, true],
        ];
    }

    #[DataProvider('strangeCodes')]
    public function test_refuses_a_code_outside_the_chart(string $code): void
    {
        $this->expectException(InvalidArgumentException::class);

        AccountKind::fromCode($code);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function strangeCodes(): array
    {
        return [
            'vazio' => [''],
            'desconhecido' => ['caixinha'],
            'cliente sem dono' => ['customer'],
            'cliente com dono vazio' => ['customer:'],
            'dono que não é número' => ['customer:abc'],
            'dono zero' => ['customer:0'],
            'interna com dono' => ['settlement:1'],
        ];
    }
}
