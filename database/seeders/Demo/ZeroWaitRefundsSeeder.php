<?php

declare(strict_types=1);

namespace Database\Seeders\Demo;

use App\Domain\Cards\DisputeReason;
use App\Domain\Pix\MedSituation;
use App\Domain\Pix\PixKey;
use App\Domain\Pix\PixKeyType;
use App\Domain\Pix\PixOrigin;
use App\Models\Business;
use App\Models\Card;
use App\Models\CardPurchase;
use App\Models\PixKeyRegistration;
use App\Models\PixPayment;
use App\Models\User;
use App\Models\Wallet;
use App\Services\Accounts\OpenAccount;
use App\Services\Bank\RecentConfirmation;
use App\Services\Cards\CardDisputeService;
use App\Services\Cards\CardPurchaseService;
use App\Services\Cards\CardRefundService;
use App\Services\Cards\CardService;
use App\Services\Pix\PixDirectoryService;
use App\Services\Pix\PixKeyService;
use App\Services\Pix\PixMedService;
use App\Services\Pix\PixPaymentService;
use App\Services\Pix\PixRefundService;
use App\Services\Wallet\WalletService;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use RuntimeException;

/**
 * Uma pessoa com todo tipo de reembolso: Pix devolvido, Pix contestado, compra cancelada, estorno e compra contestada,
 * uma perdida e uma esperando o operador. É o último seeder da pasta, pela ordem do nome, e só abre conta nova: o
 * número das contas dos outros não muda. A senha de todos é "password".
 */
final class ZeroWaitRefundsSeeder extends Seeder
{
    public function __construct(
        private readonly OpenAccount $openAccount,
        private readonly WalletService $walletService,
        private readonly PixKeyService $keys,
        private readonly PixDirectoryService $directory,
        private readonly PixPaymentService $payments,
        private readonly PixRefundService $pixRefunds,
        private readonly PixMedService $contests,
        private readonly CardService $cards,
        private readonly CardPurchaseService $purchases,
        private readonly CardRefundService $cardRefunds,
        private readonly CardDisputeService $disputes,
    ) {}

    public function run(): void
    {
        // A fatura fecha depois de hoje, seja qual for o dia: tudo acontece na primeira, e a tela não muda com a data.
        config(['cards.closing_day' => min(28, CarbonImmutable::today()->addDays(10)->day)]);

        $this->daysAgo(12);
        $rosa = $this->person('Rosa Lemos', 'reembolsos@example.com', '141.421.356-51', '(11) 97777-0071', 200000);
        $fair = $this->person('Feira do Livro Ltda', 'feira@example.com', '14.142.135/0001-04', '(11) 97777-0072', 50000);
        $raffles = $this->person('Sorteios Relâmpago Ltda', 'sorteios@example.com', '17.320.508/0001-70', '(11) 97777-0073', 10000);
        $holder = User::query()->where('business_id', $rosa->business_id)->sole();
        $operator = User::query()->where('email', 'operadora@example.com')->sole();
        $card = $this->cards->order($rosa, $holder);

        $this->daysAgo(10);
        $this->buy($card, 'Livraria Aurora', 18990, 1);
        $shoes = $this->buy($card, 'Tênis do Porto', 35990, 1);
        $stove = $this->buy($card, 'Eletro Norte', 60000, 3);

        $this->daysAgo(9);
        $lost = $this->disputes->open($shoes, DisputeReason::NotRecognized, 35990, 'Não me lembro desta compra.', $holder);

        $this->daysAgo(8);
        $this->cardRefunds->refund($stove, 20000, 'demo-reembolsos-estorno');

        $this->daysAgo(6);
        $this->purchases->cancel($this->purchases->authorize($card, 'Hotel Beira-Mar', 42000, 1, 'demo-reembolsos-hotel'));
        $sofa = $this->buy($card, 'Móveis do Bairro', 25000, 1);
        $books = $this->pix($rosa, $fair, 12000, 'Coleção usada');

        $this->daysAgo(4);
        $this->disputes->reject($lost, 'A loja mandou o comprovante de entrega assinado pela titular.', $operator, $this->confirmation());

        $this->daysAgo(3);
        $this->disputes->open($sofa, DisputeReason::NotReceived, 25000, 'A poltrona era para chegar na terça e a loja não atende mais.', $holder);

        $this->daysAgo(2);
        $this->pixRefunds->refund($fair, $books, 5000, 'demo-reembolsos-devolucao', $this->confirmation());

        $this->daysAgo(1);
        $this->contests->open($rosa, $this->pix($rosa, $raffles, 8000, 'Bilhete premiado'), MedSituation::Scam, 'O sorteio não existe: o perfil sumiu depois do Pix.', $holder);

        Carbon::setTestNow();
    }

    private function daysAgo(int $days): void
    {
        Carbon::setTestNow();
        Carbon::setTestNow(CarbonImmutable::today()->subDays($days)->setTime(11, 0));
    }

    private function buy(Card $card, string $merchantName, int $cents, int $installments): CardPurchase
    {
        return $this->purchases->capture($this->purchases->authorize($card, $merchantName, $cents, $installments, "demo-reembolsos-{$merchantName}"));
    }

    private function pix(Wallet $from, Wallet $to, int $cents, string $message): PixPayment
    {
        $key = PixKey::fromStored(PixKeyRegistration::query()->where('wallet_id', $to->id)->sole()->key);

        return $this->payments->send($from, $key, $this->directory->find($key)?->registrationId, $cents, PixOrigin::Key, "demo-reembolsos-{$message}", $this->confirmation(), $message);
    }

    private function confirmation(): RecentConfirmation
    {
        return RecentConfirmation::from(now()->getTimestamp()) ?? throw new RuntimeException('A confirmação do seed venceu.');
    }

    private function person(string $name, string $email, string $document, string $phone, int $cents): Wallet
    {
        $user = User::factory()->create([
            'business_id' => Business::query()->create(['trading_name' => $name, 'legal_name' => $name])->id,
            'name' => $name,
            'email' => $email,
            'document' => $document,
            'phone' => $phone,
        ]);

        $wallet = $this->openAccount->open($user, [
            'zip_code' => '01310-100',
            'street' => 'Avenida Paulista',
            'number' => (string) (1000 + $user->id),
            'neighborhood' => 'Bela Vista',
            'city' => 'São Paulo',
            'state' => 'SP',
        ]);
        $this->keys->register($wallet, PixKeyType::Email);
        $this->walletService->deposit($wallet, $cents, "demo-abertura-{$user->id}", 'Depósito de abertura');

        return $wallet;
    }
}
