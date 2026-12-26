<?php

declare(strict_types=1);

namespace Database\Seeders\Demo;

use App\Domain\Cards\InvoiceStatus;
use App\Events\BusinessDayStarted;
use App\Listeners\CardsDailyRoutine;
use App\Models\Business;
use App\Models\Card;
use App\Models\CardPurchase;
use App\Models\User;
use App\Models\Wallet;
use App\Services\Accounts\OpenAccount;
use App\Services\Bank\RecentConfirmation;
use App\Services\Cards\CardInvoiceService;
use App\Services\Cards\CardPurchaseService;
use App\Services\Cards\CardRefundService;
use App\Services\Cards\CardService;
use App\Services\Wallet\WalletService;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use RuntimeException;

/**
 * Cartões com dois meses e meio de uso: um em dia, um com fatura vencida e um com crédito. Vem depois dos
 * mais antigos, pela ordem do nome, e só abre conta nova: o número das contas dos outros não muda. A senha de todos é "password".
 */
final class ZeroInterestCardsSeeder extends Seeder
{
    private const int DAYS = 80;

    public function __construct(
        private readonly OpenAccount $openAccount,
        private readonly WalletService $walletService,
        private readonly CardService $cards,
        private readonly CardPurchaseService $purchases,
        private readonly CardRefundService $refunds,
        private readonly CardInvoiceService $invoices,
        private readonly CardsDailyRoutine $routine,
    ) {}

    public function run(): void
    {
        // A fatura destes cartões fechou há poucos dias, seja qual for o dia de hoje: a tela não muda com a data.
        config(['cards.closing_day' => min(28, CarbonImmutable::today()->subDays(3)->day)]);
        Carbon::setTestNow(CarbonImmutable::today()->subDays(self::DAYS)->setTime(9, 0));

        $gil = $this->card('Gil Barbosa', 'cartao@example.com', '112.358.132-07', '(11) 97777-0051', 300000);
        $vera = $this->card('Vera Pires', 'faturavencida@example.com', '112.358.133-98', '(11) 97777-0052', 5000);
        $hugo = $this->card('Hugo Matos', 'creditocartao@example.com', '112.358.134-79', '(11) 97777-0053', 200000);

        $this->liveUntilToday([
            75 => fn () => $this->buy($gil, 'Mercado da Vila', 30000, 3),
            60 => fn () => $this->payClosed($gil),
            50 => function () use ($vera, $hugo): void {
                $this->buy($vera, 'Livraria Aurora', 18990, 1);
                $this->buy($hugo, 'Loja do Bairro', 20000, 1);
            },
            30 => function () use ($gil, $hugo): void {
                $this->payClosed($gil);
                $this->payClosed($hugo);
            },
            20 => fn () => $this->refund($this->buy($gil, 'Passagens Rota Sul', 45000, 6), 15000),
            5 => fn () => $this->authorize($vera, 'Farmácia Central', 4500, 1),
            2 => function () use ($gil): void {
                $this->authorize($gil, 'Eletro Norte', 600000, 12);
                $this->purchases->cancel($this->authorize($gil, 'Padaria do Largo', 2350, 1));
                $this->buy($gil, 'Posto Avenida', 21080, 1);
            },
            1 => function () use ($gil, $hugo): void {
                $this->authorize($gil, 'Hotel Beira-Mar', 82000, 2);
                $this->refund(CardPurchase::query()->where('card_id', $hugo->id)->sole(), 20000);
            },
        ]);
    }

    /**
     * @param  array<int, Closure(): mixed>  $events  o que acontece, por quantos dias atrás
     */
    private function liveUntilToday(array $events): void
    {
        $start = CarbonImmutable::today();

        for ($day = 0; $day <= self::DAYS; $day++) {
            Carbon::setTestNow($start->addDays($day)->setTime(11, 0));
            $this->routine->handle(new BusinessDayStarted(CarbonImmutable::today()));
            ($events[self::DAYS - $day] ?? fn () => null)();
        }

        Carbon::setTestNow();
    }

    private function authorize(Card $card, string $merchantName, int $cents, int $installments): CardPurchase
    {
        return $this->purchases->authorize($card, $merchantName, $cents, $installments, "demo-{$merchantName}");
    }

    private function buy(Card $card, string $merchantName, int $cents, int $installments): CardPurchase
    {
        $purchase = $this->authorize($card, $merchantName, $cents, $installments);
        $this->purchases->capture($purchase);

        return $purchase->refresh();
    }

    private function refund(CardPurchase $purchase, int $cents): void
    {
        $this->refunds->refund($purchase, $cents, "demo-estorno-{$purchase->id}");
    }

    private function payClosed(Card $card): void
    {
        $confirmation = RecentConfirmation::from(now()->getTimestamp()) ?? throw new RuntimeException('A confirmação do seed venceu.');

        $this->invoices->pay($card->invoices()->where('status', InvoiceStatus::Closed)->sole(), $confirmation);
    }

    private function card(string $name, string $email, string $document, string $phone, int $cents): Card
    {
        $user = User::factory()->create([
            'business_id' => Business::query()->create(['trading_name' => $name])->id,
            'name' => $name,
            'email' => $email,
            'document' => $document,
            'phone' => $phone,
        ]);

        return $this->cards->order($this->open($user, $cents), $user);
    }

    private function open(User $user, int $cents): Wallet
    {
        $wallet = $this->openAccount->open($user, [
            'zip_code' => '01310-100',
            'street' => 'Avenida Paulista',
            'number' => (string) (1000 + $user->id),
            'neighborhood' => 'Bela Vista',
            'city' => 'São Paulo',
            'state' => 'SP',
        ]);
        $this->walletService->deposit($wallet, $cents, "demo-abertura-{$user->id}", 'Depósito de abertura');

        return $wallet;
    }
}
