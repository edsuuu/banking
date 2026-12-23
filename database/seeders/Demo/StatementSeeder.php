<?php

declare(strict_types=1);

namespace Database\Seeders\Demo;

use App\Models\Business;
use App\Models\User;
use App\Models\Wallet;
use App\Services\Accounts\OpenAccount;
use App\Services\Bank\RecentConfirmation;
use App\Services\Wallet\WalletService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use RuntimeException;

/**
 * Titulares inventados para os testes de navegador, os prints e os vídeos. Só o tools/e2e/servidor.sh roda esta
 * pasta, num banco temporário. A senha de todos é "password".
 */
final class StatementSeeder extends Seeder
{
    private int $sequence = 0;

    public function __construct(private readonly OpenAccount $openAccount, private readonly WalletService $walletService) {}

    public function run(): void
    {
        $today = Carbon::now();
        Carbon::setTestNow($today->copy()->subDays(29)->setTime(9, 12));

        $this->person('Nina Alves', 'vazia@example.com', '555.666.777-20', '(11) 97777-0011');
        $caio = $this->person('Caio Nunes', 'caio@example.com', '666.777.888-30', '(11) 97777-0012');
        $lia = $this->person('Lia Monteiro', 'lia@example.com', '777.888.999-41', '(11) 97777-0013');
        $maria = $this->person('Maria Aparecida dos Santos Figueiredo de Albuquerque Cavalcanti', 'cheia@example.com', '888.999.000-78', '(11) 97777-0014');

        $rui = $this->person('Rui Sales', 'tres@example.com', '999.000.111-12', '(11) 97777-0015');
        $this->holder('Bia Ramos', 'nova@example.com', '123.123.123-87', '(11) 97777-0016');

        $this->threeLines($rui, $caio);
        $this->month($lia, $caio, $this->person('Mercado da Vila', 'mercado@example.com', '321.321.321-78', '(11) 97777-0017'), $this->person('Aluguel Aurora', 'aluguel@example.com', '456.456.456-00', '(11) 97777-0018'));
        $this->crowded($maria, $caio);

        Carbon::setTestNow();
    }

    private function threeLines(Wallet $rui, Wallet $caio): void
    {
        foreach ([[90000, 'Freela de novembro'], [-25000, ''], [1550, 'Troco da feira']] as [$cents, $memo]) {
            $this->move($rui, $caio, $cents, $memo);
        }
    }

    private function month(Wallet $lia, Wallet $caio, Wallet $market, Wallet $rent): void
    {
        $lines = [
            [0, 482000, 'Salário', $caio],
            [2, -135000, '', $rent],
            [5, 21490, 'Reembolso de viagem', $caio],
            [4, -8950, '', $market],
            [6, -31275, '', $market],
            [3, 64000, 'Projeto de tradução', $caio],
            [0, -4590, '', $caio],
            [5, -72000, '', $market],
        ];

        foreach ($lines as [$days, $cents, $memo, $other]) {
            Carbon::setTestNow(Carbon::now()->addDays($days)->addMinutes(47));
            $this->move($lia, $other, $cents, $memo);
        }
    }

    private function crowded(Wallet $maria, Wallet $caio): void
    {
        Carbon::setTestNow(Carbon::now()->subDays(25)->setTime(8, 0));
        $this->move($maria, $caio, 123456789012, 'Depósito de abertura');

        foreach (range(1, 399) as $line) {
            Carbon::setTestNow(Carbon::now()->addMinutes(90));
            $this->move($maria, $caio, $line % 3 === 0 ? -(1000 + $line * 37) : 5000 + $line * 113, "Depósito número {$line}");
        }
    }

    private function move(Wallet $wallet, Wallet $other, int $cents, string $memo): void
    {
        $key = 'demo-'.++$this->sequence;

        if ($cents > 0) {
            $this->walletService->deposit($wallet, $cents, $key, $memo);

            return;
        }

        $confirmation = RecentConfirmation::from(now()->getTimestamp()) ?? throw new RuntimeException('A confirmação do seed venceu.');
        $this->walletService->transfer($wallet, $other, -$cents, $key, $confirmation);
    }

    private function person(string $name, string $email, string $document, string $phone): Wallet
    {
        $user = $this->holder($name, $email, $document, $phone);

        return $this->openAccount->open($user, [
            'zip_code' => '01310-100',
            'street' => 'Avenida Paulista',
            'number' => (string) (1000 + $user->id),
            'neighborhood' => 'Bela Vista',
            'city' => 'São Paulo',
            'state' => 'SP',
        ]);
    }

    private function holder(string $name, string $email, string $document, string $phone): User
    {
        return User::factory()->create([
            'business_id' => Business::query()->create(['trading_name' => $name])->id,
            'name' => $name,
            'email' => $email,
            'document' => $document,
            'phone' => $phone,
        ]);
    }
}
