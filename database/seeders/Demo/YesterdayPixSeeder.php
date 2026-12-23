<?php

declare(strict_types=1);

namespace Database\Seeders\Demo;

use App\Domain\Pix\PixKey;
use App\Domain\Pix\PixKeyType;
use App\Domain\Pix\PixOrigin;
use App\Models\Business;
use App\Models\User;
use App\Models\Wallet;
use App\Services\Accounts\OpenAccount;
use App\Services\Bank\RecentConfirmation;
use App\Services\Pix\PixDirectoryService;
use App\Services\Pix\PixKeyService;
use App\Services\Pix\PixPaymentService;
use App\Services\Pix\PixRefundService;
use App\Services\Wallet\WalletService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use RuntimeException;

/**
 * Pix prontos para os testes de navegador e os prints, feitos ontem à tarde, longe do limite de hoje. Os seeders
 * rodam em ordem de nome, e este vem por último para não mudar o número das contas dos outros.
 */
final class YesterdayPixSeeder extends Seeder
{
    public function __construct(
        private readonly OpenAccount $openAccount,
        private readonly WalletService $walletService,
        private readonly PixKeyService $keys,
        private readonly PixDirectoryService $directory,
        private readonly PixPaymentService $payments,
        private readonly PixRefundService $refunds,
    ) {}

    public function run(): void
    {
        Carbon::setTestNow(Carbon::now()->subDay()->setTime(14, 20));

        $teo = $this->person('Téo Barros', 'teo@example.com', '147.258.369-82', '(11) 97777-0031');
        $iara = $this->person('Iara Lopes', 'iara@example.com', '258.369.147-37', '(11) 97777-0032');
        $long = $this->person('Maria Aparecida dos Santos Figueiredo de Albuquerque Cavalcanti Neta', 'neta@example.com', '369.147.258-37', '(11) 97777-0033');
        $this->person('Otto Lins', 'sempix@example.com', '741.852.963-55', '(11) 97777-0034');

        foreach ([$teo, $iara, $long] as $wallet) {
            $this->walletService->deposit($wallet, 300000, 'demo-pix', 'Depósito inicial de exemplo');
            $this->keys->register($wallet, PixKeyType::Email);
        }

        $this->keys->register($teo, PixKeyType::Cpf);
        $this->keys->register($teo, PixKeyType::Random);

        foreach (range(1, 5) as $sequence) {
            $this->send($iara, 'teo@example.com', 1990 * $sequence, "iara-{$sequence}");
        }

        $payer = $this->directory->external('+5521966660001') ?? throw new RuntimeException('O banco de fora está sem a Beatriz.');
        $fromOutside = $this->payments->receive($teo, $payer, 18000, 'demo-fora');
        $this->refunds->refund($teo, $fromOutside, 3000, 'demo-devolucao', $this->confirmation(), 'Cobrei a mais');
        $this->send($teo, 'neta@example.com', 4550, 'teo-1');
        $this->send($long, 'teo@example.com', 25000, 'neta-1');

        Carbon::setTestNow();
    }

    private function send(Wallet $wallet, string $email, int $cents, string $operationKey): void
    {
        $key = PixKey::fromStored($email);

        $this->payments->send($wallet, $key, $this->directory->find($key)?->registrationId, $cents, PixOrigin::Key, $operationKey, $this->confirmation(), 'Racha do almoço');
    }

    private function confirmation(): RecentConfirmation
    {
        return RecentConfirmation::from(now()->getTimestamp()) ?? throw new RuntimeException('A confirmação do seed venceu.');
    }

    private function person(string $name, string $email, string $document, string $phone): Wallet
    {
        $user = User::factory()->create([
            'business_id' => Business::query()->create(['trading_name' => $name])->id,
            'name' => $name,
            'email' => $email,
            'document' => $document,
            'phone' => $phone,
        ]);

        return $this->openAccount->open($user, [
            'zip_code' => '01310-100',
            'street' => 'Avenida Paulista',
            'number' => (string) (1000 + $user->id),
            'neighborhood' => 'Bela Vista',
            'city' => 'São Paulo',
            'state' => 'SP',
        ]);
    }
}
