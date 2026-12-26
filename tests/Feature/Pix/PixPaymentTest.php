<?php

declare(strict_types=1);

namespace Tests\Feature\Pix;

use App\Domain\Pix\PixKey;
use App\Domain\Pix\PixKeyType;
use App\Domain\Pix\PixOrigin;
use App\Exceptions\Ledger\IdempotencyConflictException;
use App\Exceptions\Wallet\InsufficientBalanceException;
use App\Exceptions\Wallet\WalletException;
use App\Models\LedgerAccount;
use App\Models\PixPayment;
use App\Services\Pix\PixDirectoryService;
use App\Services\Pix\PixKeyService;
use App\Services\Pix\PixPaymentService;
use Illuminate\Support\Facades\DB;

final class PixPaymentTest extends PixTestCase
{
    public function test_a_pix_to_a_key_of_this_bank_arrives_at_once_and_records_both_sides(): void
    {
        $payment = $this->send($this->keyOf($this->bruno), 12345, description: 'Almoço');

        $this->assertSame([487655, 22345], [$this->cents($this->marina), $this->cents($this->bruno)]);
        $this->assertMatchesRegularExpression('/^E99999999202612231700[A-Za-z0-9]{11}$/D', $payment->end_to_end_id);
        $this->assertSame(['Marina Costa', 'Bruno Dias', 'Almoço'], [$payment->payer_name, $payment->receiver_name, $payment->description]);
        $this->assertMatchesRegularExpression('/^\*\*\*\.\d{3}\.\d{3}-\*\*$/D', $payment->receiver_document);
        $this->artisan('bank:audit')->assertExitCode(0);
    }

    public function test_a_pix_to_the_other_bank_leaves_through_settlement(): void
    {
        $settlement = LedgerAccount::query()->where('code', 'settlement')->sole()->balance_cents;
        $payment = $this->send(PixKey::fromStored(self::EXTERNAL_KEY), 10000);

        $this->assertSame(490000, $this->cents($this->marina));
        $this->assertSame($settlement + 10000, LedgerAccount::query()->where('code', 'settlement')->sole()->balance_cents);
        $this->assertNull($payment->receiver_wallet_id);
        $this->assertSame(config('pix.external_institution.name'), $payment->receiver_institution);
    }

    public function test_a_pix_from_the_other_bank_has_the_identifier_of_the_other_bank(): void
    {
        $payer = app(PixDirectoryService::class)->external(self::EXTERNAL_KEY);
        $payment = app(PixPaymentService::class)->receive($this->walletOf($this->bruno), $payer, 5000, 'chegou');

        $this->assertSame(15000, $this->cents($this->bruno));
        $this->assertStringStartsWith('E'.config('pix.external_institution.ispb'), $payment->end_to_end_id);
    }

    public function test_the_same_request_is_one_pix_and_uses_the_limit_once(): void
    {
        $key = $this->keyOf($this->bruno);

        $this->assertTrue($this->send($key, 10000)->is($this->send($key, 10000)));
        $this->assertSame([490000, 1], [$this->cents($this->marina), PixPayment::query()->count()]);
        $this->assertSame(10000, (int) DB::table('pix_limit_usages')->sole()->used_cents);
    }

    public function test_the_same_request_with_another_amount_is_refused(): void
    {
        $key = $this->keyOf($this->bruno);
        $this->send($key, 10000);

        $this->expectException(IdempotencyConflictException::class);
        $this->send($key, 20000);
    }

    public function test_a_lost_answer_is_recovered_even_if_the_key_is_gone(): void
    {
        $key = $this->keyOf($this->bruno);
        $party = app(PixDirectoryService::class)->find($key);
        $payment = $this->send($key, 10000);
        app(PixKeyService::class)->remove($this->walletOf($this->bruno), (int) $party?->registrationId);

        $again = app(PixPaymentService::class)->send($this->walletOf($this->marina), $key, $party?->registrationId, 10000, PixOrigin::Key, 'pix-1', $this->confirmation());

        $this->assertTrue($payment->is($again));
        $this->assertSame(490000, $this->cents($this->marina));
    }

    public function test_the_money_does_not_follow_a_key_that_changed_owner_after_the_review(): void
    {
        $key = $this->keyOf($this->bruno);
        $reviewed = app(PixDirectoryService::class)->find($key);
        app(PixKeyService::class)->remove($this->walletOf($this->bruno), (int) $reviewed?->registrationId);
        $this->bruno->update(['email' => 'outro@example.com']);
        $caio = $this->holderWithAccount('Caio Ramos');
        $caio->update(['email' => $key->value]);
        $this->keyOf($caio);

        try {
            app(PixPaymentService::class)->send($this->walletOf($this->marina), $key, $reviewed?->registrationId, 10000, PixOrigin::Key, 'k', $this->confirmation());
            $this->fail('O Pix saiu para o dono novo da chave.');
        } catch (WalletException $exception) {
            $this->assertStringContainsString('mudou desde a conferência', $exception->getMessage());
        }

        $this->assertSame([500000, 0], [$this->cents($this->marina), $this->cents($caio)]);
    }

    public function test_a_pix_to_oneself_is_refused(): void
    {
        $this->expectExceptionMessageMatches('/Essa chave é sua/');
        $this->send($this->keyOf($this->marina), 100);
    }

    public function test_without_balance_nothing_is_left_behind(): void
    {
        config(['pix.limits.day' => 9_000_000]);

        try {
            $this->send($this->keyOf($this->bruno), 500001);
            $this->fail('Passou sem saldo.');
        } catch (InsufficientBalanceException) {
            $this->assertDatabaseCount('pix_payments', 0);
            $this->assertDatabaseCount('pix_limit_usages', 0);
        }
    }

    public function test_a_company_shows_the_trading_name_and_the_whole_document(): void
    {
        $company = $this->holderWithAccount('Dona da Loja');
        $company->update(['document' => '12.345.678/0001-95']);
        $company->business->update(['tax_id' => '12.345.678/0001-95', 'legal_name' => 'Loja LTDA', 'trading_name' => 'Loja da Praça']);

        $party = app(PixDirectoryService::class)->find($this->keyOf($company, PixKeyType::Cnpj));

        $this->assertSame(['Loja da Praça', '12.345.678/0001-95', true], [$party?->name, $party?->document, $party?->isCompany]);
    }
}
