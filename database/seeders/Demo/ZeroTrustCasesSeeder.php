<?php

declare(strict_types=1);

namespace Database\Seeders\Demo;

use App\Domain\Pix\MedSituation;
use App\Domain\Pix\PixKey;
use App\Domain\Pix\PixKeyType;
use App\Domain\Pix\PixLimitPeriod;
use App\Domain\Pix\PixOrigin;
use App\Exceptions\Fraud\OperationHeldException;
use App\Models\Business;
use App\Models\PixKeyRegistration;
use App\Models\PixPayment;
use App\Models\User;
use App\Models\Wallet;
use App\Services\Accounts\OpenAccount;
use App\Services\Bank\RecentConfirmation;
use App\Services\Pix\PixDirectoryService;
use App\Services\Pix\PixKeyService;
use App\Services\Pix\PixLimitService;
use App\Services\Pix\PixMedService;
use App\Services\Pix\PixPaymentService;
use App\Services\Wallet\WalletService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use RuntimeException;

/**
 * Uma transferência em conferência, um Pix contestado em análise e um já devolvido em parte, que deixa o destino marcado.
 * Vem depois dos mais antigos, pela ordem do nome, e só abre conta nova: o número das contas dos outros não muda. Quem
 * recebe é empresa, porque o limite dela é o mesmo de dia e de noite. A senha de todos é "password".
 */
final class ZeroTrustCasesSeeder extends Seeder
{
    public function __construct(
        private readonly OpenAccount $openAccount,
        private readonly WalletService $walletService,
        private readonly PixKeyService $keys,
        private readonly PixDirectoryService $directory,
        private readonly PixLimitService $limits,
        private readonly PixPaymentService $payments,
        private readonly PixMedService $contests,
    ) {}

    public function run(): void
    {
        // O aumento de limite espera um dia: pedido há dois, já vale.
        Carbon::setTestNow(now()->subDays(2));
        $joel = $this->person('Joel Antunes', 'analisepix@example.com', '618.033.989-90', '(11) 97777-0062', 2000000);
        $this->limits->change($joel, PixLimitPeriod::Business, 2000000, $this->confirmation());
        Carbon::setTestNow();

        $iris = $this->person('Íris Falcão', 'emconferencia@example.com', '618.033.988-09', '(11) 97777-0061', 2000000);
        $nina = $this->person('Nina Couto', 'contestou@example.com', '618.033.990-23', '(11) 97777-0063', 500000);
        $renovation = $this->person('Casa Nova Reformas Ltda', 'contestada@example.com', '61.803.398/0001-99', '(11) 97777-0064', 50000);
        $prizes = $this->person('Prêmios Já Ltda', 'golpe@example.com', '27.182.818/0001-29', '(11) 97777-0065', 0);

        $scam = $this->pix($nina, $prizes, 80000, 'Taxa do prêmio');
        $this->walletService->transfer($prizes, $renovation, 60000, 'demo-risco-gasto', $this->confirmation());
        $case = $this->contests->open($nina, $scam, MedSituation::Scam, 'Ligaram dizendo que eu tinha ganhado um prêmio e pediram um Pix para liberar.', $this->holderOf($nina));
        $this->contests->accept($case, 'Mesmo relato em dois atendimentos, e a conta esvaziou no mesmo dia.', User::query()->where('email', 'operadora@example.com')->sole(), $this->confirmation());

        $this->contests->open($nina, $this->pix($nina, $renovation, 90000, 'Sinal da obra'), MedSituation::Coercion, 'Disseram que a obra só começaria com o Pix feito na hora, na frente deles.', $this->holderOf($nina));
        $this->pix($nina, $renovation, 30000, 'Material da obra');
        $this->holdTransfer($iris, $renovation);
    }

    private function holdTransfer(Wallet $from, Wallet $to): void
    {
        config(['fraud.screening' => true]);

        try {
            $this->walletService->transfer($from, $to, 300000, 'demo-risco-segurada', $this->confirmation());
        } catch (OperationHeldException) {
            return;
        } finally {
            config(['fraud.screening' => false]);
        }

        throw new RuntimeException('A transferência do seed deveria ficar em conferência.');
    }

    private function pix(Wallet $from, Wallet $to, int $cents, string $message): PixPayment
    {
        $key = PixKey::fromStored(PixKeyRegistration::query()->where('wallet_id', $to->id)->sole()->key);

        return $this->payments->send($from, $key, $this->directory->find($key)?->registrationId, $cents, PixOrigin::Key, "demo-risco-{$message}", $this->confirmation(), $message);
    }

    private function confirmation(): RecentConfirmation
    {
        return RecentConfirmation::from(now()->getTimestamp()) ?? throw new RuntimeException('A confirmação do seed venceu.');
    }

    private function holderOf(Wallet $wallet): User
    {
        return User::query()->where('business_id', $wallet->business_id)->sole();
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

        if ($cents > 0) {
            $this->walletService->deposit($wallet, $cents, "demo-abertura-{$user->id}", 'Depósito de abertura');
        }

        return $wallet;
    }
}
