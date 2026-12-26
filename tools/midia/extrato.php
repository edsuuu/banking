<?php

declare(strict_types=1);

/*
 * Vive quatro meses de uma titular inventada pelos mesmos serviços da tela, num banco em memória, e grava o extrato dela
 * em site/assets/extrato.json e na folha de site/index.html.
 *   php tools/midia/extrato.php
 */

use App\Domain\Loans\AmortizationSystem;
use App\Domain\Money;
use App\Domain\Pix\PixKey;
use App\Domain\Pix\PixOrigin;
use App\Models\ConsortiumInstallment;
use App\Models\LedgerEntry;
use App\Models\Loan;
use App\Models\LoanInstallment;
use App\Models\Wallet;
use App\Services\Accounts\OpenAccount;
use App\Services\Bank\RecentConfirmation;
use App\Services\Consortium\AssemblyService;
use App\Services\Consortium\BidService;
use App\Services\Consortium\ConsortiumService;
use App\Services\Debts\AgreementService;
use App\Services\Debts\AgreementSimulator;
use App\Services\Ledger\LedgerAudit;
use App\Services\Loans\LoanService;
use App\Services\Pix\PixDirectoryService;
use App\Services\Pix\PixPaymentService;
use App\Services\Wallet\Queries\ReceiptService;
use App\Services\Wallet\WalletService;
use Carbon\CarbonImmutable;
use Database\Seeders\Concerns\LivesConsortiumGroups;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Str;

chdir(dirname(__DIR__, 2));
require 'vendor/autoload.php';

$environment = [
    'APP_KEY' => 'base64:'.base64_encode(random_bytes(32)), 'APP_ENV' => 'local', 'APP_LOCALE' => 'pt_BR',
    'APP_CONFIG_CACHE' => '/dev/null/config.php', 'APP_ROUTES_CACHE' => '/dev/null/routes.php',
    'DB_CONNECTION' => 'sqlite', 'DB_DATABASE' => ':memory:', 'DB_URL' => '', 'LOG_LEVEL' => 'emergency',
    'CACHE_STORE' => 'array', 'QUEUE_CONNECTION' => 'sync', 'BANKING_SIMULATOR' => 'true', 'BCRYPT_ROUNDS' => '4',
];

foreach ($environment as $name => $value) {
    putenv("{$name}={$value}");
    $_ENV[$name] = $_SERVER[$name] = $value;
}

(require 'bootstrap/app.php')->make(Kernel::class)->bootstrap();

final class StatementExport
{
    use LivesConsortiumGroups {
        __construct as private bootConsortium;
    }

    private const int QUOTAS = 24;

    public function __construct(
        OpenAccount $openAccount,
        WalletService $walletService,
        ConsortiumService $consortium,
        AssemblyService $assemblies,
        private readonly PixPaymentService $pix,
        private readonly PixDirectoryService $directory,
        private readonly LoanService $loans,
        private readonly AgreementSimulator $simulator,
        private readonly AgreementService $agreements,
        private readonly BidService $bids,
        private readonly ReceiptService $receipts,
    ) {
        $this->bootConsortium($openAccount, $walletService, $consortium, $assemblies);
    }

    public function live(): Wallet
    {
        $this->on('2026-09-01');
        Artisan::call('migrate', ['--force' => true]);

        $lia = $this->person('Lia Monteiro', 'lia@example.com', 1, 0);
        $rent = $this->person('Aluguel Aurora', 'aluguel@example.com', 2, 0);
        $group = $this->consortium->openGroup('Reforma', 1200000, 12, self::QUOTAS, CarbonImmutable::parse('2026-11-20'));

        foreach (range(2, self::QUOTAS) as $quota) {
            $this->join($group, $this->participant(10 + $quota, 2000000));
        }

        $this->walletService->deposit($lia, 320000, 'salario', 'Salário');
        $this->on('2026-09-03');
        $this->sendPix($lia, '11222333000181', 8640);
        $this->on('2026-09-05');
        $loan = $this->loans->contract($lia, AmortizationSystem::Price, 300000, 12, 'emprestimo', $this->confirmation());
        $this->walletService->transfer($lia, $rent, 590000, 'aluguel', $this->confirmation());

        $this->on('2026-10-19');
        $this->walletService->deposit($lia, 180000, 'projeto', 'Projeto de tradução');
        $this->loans->pay($this->installment($loan, 1));
        $quota = $this->join($group, $lia);
        $this->sendPix($lia, 'rafael@vizinho.example.com', 154000);

        $this->on('2026-11-16');
        $this->walletService->deposit($lia, 950000, 'venda', 'Venda do carro');
        $this->agreements->accept($this->agreements->propose($loan, $this->simulator->cash($loan)));
        $this->consortium->pay(ConsortiumInstallment::query()->where('consortium_quota_id', $quota->id)->where('number', 1)->sole());
        $this->bids->place($quota, 6, 'lance');

        $this->on($group->assemblyDate(1)->toDateString());

        return $lia;
    }

    /**
     * @return array{titular: string, conta: string, lancamentos: list<array<string, mixed>>}
     */
    public function export(Wallet $wallet): array
    {
        $entries = LedgerEntry::query()->with(['transaction', 'account'])
            ->whereHas('account', fn ($account) => $account->where('code', "customer:{$wallet->id}"))
            ->orderBy('id')->get();

        return [
            'titular' => $wallet->business->holderName(),
            'conta' => "Agência {$wallet->branch} · Conta {$wallet->number}",
            'lancamentos' => array_values($entries->map(fn (LedgerEntry $entry): array => [
                'data' => $entry->transaction->business_date->toDateString(),
                'historico' => $entry->memo,
                'centavos' => $entry->amount_cents,
                'saldo' => $entry->balance_after_cents,
                'partidas' => $this->postings($entry->ledger_transaction_id, $wallet),
            ])->all()),
        ];
    }

    /**
     * @param  array{lancamentos: list<array<string, mixed>>}  $statement
     */
    public function sheet(array $statement): string
    {
        $lines = [];

        foreach ($statement['lancamentos'] as $line) {
            $isCredit = $line['centavos'] > 0;
            $postings = array_map(fn (array $posting): string => sprintf(
                '<div><dt>%s</dt><dd class="%s">%s</dd></div>', e($posting['conta']), $posting['centavos'] < 0 ? 'sai' : 'entra', $this->signed($posting['centavos']),
            ), $line['partidas']);

            $lines[] = sprintf(
                <<<'HTML'
                            <li>
                                <details name="lancamento" data-saldo="%d"%s>
                                    <summary><time datetime="%s">%s</time><span class="historico">%s</span><span class="valor %s"><span class="oculto">%s: </span>%s</span><span class="saldo"><span class="oculto">Saldo: </span>%s</span></summary>
                                    <dl class="partidas">%s<div class="soma"><dt>Soma das partidas</dt><dd>0,00</dd></div></dl>
                                </details>
                            </li>
                HTML,
                $line['saldo'], count($postings) === 4 && $line['centavos'] > -100000 ? ' open' : '', $line['data'], CarbonImmutable::parse($line['data'])->format('d/m/Y'), e($line['historico']),
                $isCredit ? 'entra' : 'sai', $isCredit ? 'Crédito' : 'Débito', $this->signed($line['centavos']), Money::digits($line['saldo']), implode('', $postings),
            );
        }

        return implode("\n", $lines);
    }

    /**
     * @return list<array{conta: string, centavos: int}>
     */
    private function postings(int $transactionId, Wallet $wallet): array
    {
        $entry = $this->receipts->find($wallet, $transactionId) ?? throw new RuntimeException('Lançamento de outra conta.');
        $postings = [];

        foreach ($entry->transaction->entries as $posting) {
            $label = $posting->account->kind->label();
            $holder = $posting->account->wallet?->business->holderName();
            $postings[] = ['conta' => is_null($holder) ? $label : "{$label} de {$holder}", 'centavos' => $posting->amount_cents];
        }

        return $postings;
    }

    private function signed(int $cents): string
    {
        return ($cents > 0 ? '+ ' : '− ').Money::digits(abs($cents));
    }

    /**
     * Vive cada dia até a data pedida com a mesma rotina do agendador.
     */
    private function on(string $date): void
    {
        $isFirstDay = is_null(Carbon::getTestNow());
        Carbon::setTestNow(CarbonImmutable::parse("{$date} 10:00"));

        if (! $isFirstDay && Artisan::call('bank:run-day') !== 0) {
            throw new RuntimeException(Artisan::output());
        }
    }

    private function sendPix(Wallet $wallet, string $key, int $cents): void
    {
        $pixKey = PixKey::fromStored($key);
        $receiver = $this->directory->find($pixKey) ?? throw new RuntimeException("Chave sem dono: {$key}.");
        $this->pix->send($wallet, $pixKey, $receiver->registrationId, $cents, PixOrigin::Key, (string) Str::uuid(), $this->confirmation());
    }

    private function installment(Loan $loan, int $number): LoanInstallment
    {
        return LoanInstallment::query()->where('loan_id', $loan->id)->where('number', $number)->sole();
    }

    private function confirmation(): RecentConfirmation
    {
        return RecentConfirmation::from(now()->getTimestamp()) ?? throw new RuntimeException('A confirmação venceu.');
    }
}

$export = app(StatementExport::class);
$statement = $export->export($export->live());
$violations = app(LedgerAudit::class)->violations();

if ($violations !== []) {
    fwrite(STDERR, implode("\n", $violations)."\n");
    exit(1);
}

file_put_contents('site/assets/extrato.json', json_encode($statement, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)."\n");
$page = (string) file_get_contents('site/index.html');
$filled = preg_replace_callback('~(<!-- lancamentos -->\n).*?([ ]*<!-- /lancamentos -->)~s', fn (array $match): string => $match[1].$export->sheet($statement)."\n".$match[2], $page, 1, $count);

if ($count !== 1) {
    fwrite(STDERR, "site/index.html está sem a marca dos lançamentos.\n");
    exit(1);
}

$total = Money::label((int) array_last($statement['lancamentos'])['saldo']);
file_put_contents('site/index.html', preg_replace('~(<dd id="saldo">)[^<]*~', '$1'.str_replace('$', '\\$', $total), $filled));
echo count($statement['lancamentos'])." lançamentos; livro-caixa conferido.\n";
