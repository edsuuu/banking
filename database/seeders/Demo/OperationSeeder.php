<?php

declare(strict_types=1);

namespace Database\Seeders\Demo;

use App\Domain\Blocks\BlockType;
use App\Models\Business;
use App\Models\User;
use App\Models\Wallet;
use App\Services\Accounts\OpenAccount;
use App\Services\Bank\RecentConfirmation;
use App\Services\Blocks\AccountBlockService;
use App\Services\Wallet\WalletService;
use Illuminate\Database\Seeder;
use RuntimeException;

/**
 * Uma conta para cada tipo de bloqueio, e uma já desbloqueada. A senha de todos é "password".
 */
final class OperationSeeder extends Seeder
{
    public function __construct(
        private readonly OpenAccount $openAccount,
        private readonly WalletService $walletService,
        private readonly AccountBlockService $blocks,
    ) {}

    public function run(): void
    {
        $operator = User::query()->where('email', 'operadora@example.com')->sole();
        $confirmation = RecentConfirmation::from(now()->getTimestamp()) ?? throw new RuntimeException('A confirmação do seed venceu.');

        $celia = $this->person('Célia Bastos', 'bloqueiosaida@example.com', '321.654.987-91', '(11) 97777-0041', 125000);
        $davi = $this->person('Davi Nunes', 'bloqueiovalor@example.com', '321.654.988-72', '(11) 97777-0042', 25000);
        $elisa = $this->person('Elisa Rocha', 'bloqueiototal@example.com', '321.654.989-53', '(11) 97777-0043', 80000);

        $this->blocks->block($celia, BlockType::Outbound, 'security_check', 'Três transferências iguais em cinco minutos, para conta nova.', null, $operator, $confirmation);
        $this->blocks->block($davi, BlockType::Amount, 'court_order', 'Ofício de exemplo número 12, da vara cível.', 40000, $operator, $confirmation);
        $released = $this->blocks->block($elisa, BlockType::Outbound, 'document_check', 'Endereço do cadastro não confere com o comprovante.', null, $operator, $confirmation);
        $this->blocks->release($released, 'Comprovante novo conferido com a titular.', $operator, $confirmation);
        $this->blocks->block($elisa, BlockType::Total, 'holder_request', 'Titular avisou que perdeu o celular e pediu para parar tudo.', null, $operator, $confirmation);
    }

    private function person(string $name, string $email, string $document, string $phone, int $cents): Wallet
    {
        $user = User::factory()->create([
            'business_id' => Business::query()->create(['trading_name' => $name])->id,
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
        $this->walletService->deposit($wallet, $cents, "demo-abertura-{$user->id}", 'Depósito de abertura');

        return $wallet;
    }
}
