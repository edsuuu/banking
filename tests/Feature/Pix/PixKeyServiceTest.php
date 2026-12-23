<?php

declare(strict_types=1);

namespace Tests\Feature\Pix;

use App\Domain\Pix\PixKey;
use App\Domain\Pix\PixKeyType;
use App\Exceptions\Wallet\WalletException;
use App\Livewire\Settings\Business\Index as BusinessSettings;
use App\Livewire\Settings\Profile\Index as ProfileSettings;
use App\Models\PixKeyRegistration;
use App\Services\Loans\LoanService;
use App\Services\Pix\PixDirectoryService;
use App\Services\Pix\PixKeyService;
use App\Services\Wallet\WalletService;
use Livewire\Livewire;

final class PixKeyServiceTest extends PixTestCase
{
    public function test_every_type_comes_from_the_registration_of_the_holder(): void
    {
        $this->marina->update(['document' => '529.982.247-25', 'phone' => '(11) 97777-0001', 'email' => 'Marina@Example.com']);

        $this->assertSame('52998224725', $this->keyOf($this->marina, PixKeyType::Cpf)->value);
        $this->assertSame('+5511977770001', $this->keyOf($this->marina, PixKeyType::Phone)->value);
        $this->assertSame('marina@example.com', $this->keyOf($this->marina, PixKeyType::Email)->value);
        $this->assertSame(PixKeyType::Random, $this->keyOf($this->marina, PixKeyType::Random)->type);
    }

    public function test_an_account_of_cpf_has_no_cnpj_key(): void
    {
        $this->expectExceptionMessageMatches('/não pode ter chave de CNPJ/');
        $this->keyOf($this->marina, PixKeyType::Cnpj);
    }

    public function test_a_key_of_another_account_is_refused_and_ours_is_returned(): void
    {
        $this->assertSame($this->keyOf($this->bruno)->value, $this->keyOf($this->bruno)->value);
        $this->assertSame(1, PixKeyRegistration::query()->count());

        $email = $this->bruno->email;
        $this->bruno->update(['email' => 'novo@example.com']);
        $this->marina->update(['email' => $email]);

        $this->expectException(WalletException::class);
        $this->expectExceptionMessageMatches('/já está em outra conta/');
        $this->keyOf($this->marina);
    }

    public function test_a_key_of_the_other_bank_stays_with_its_owner(): void
    {
        Livewire::actingAs($this->bruno)->test(ProfileSettings::class)->set('phone', '(21) 96666-0001')->call('save')->assertHasNoErrors();
        $this->bruno->refresh();

        try {
            $this->keyOf($this->bruno, PixKeyType::Phone);
            $this->fail('A chave da Beatriz ganhou outro dono.');
        } catch (WalletException $exception) {
            $this->assertStringContainsString('já está em outra conta', $exception->getMessage());
        }

        $this->assertSame('Beatriz Antunes', app(PixDirectoryService::class)->find(PixKey::fromStored('+5521966660001'))?->name);
        $this->assertDatabaseCount('pix_keys', 0);
    }

    public function test_a_person_who_fills_a_cnpj_in_the_settings_is_still_a_person(): void
    {
        $this->marina->update(['document' => '529.982.247-25']);
        Livewire::actingAs($this->marina)->test(BusinessSettings::class)
            ->set('tax_id', '11.222.333/0001-81')->set('legal_name', 'Padaria Boa Massa LTDA')->set('trading_name', 'Padaria Boa Massa')
            ->set('zip_code', '01310-100')->set('street', 'Avenida Paulista')->set('number', '1000')
            ->set('neighborhood', 'Bela Vista')->set('city', 'São Paulo')->set('state', 'SP')
            ->call('save')->assertHasNoErrors();

        $wallet = $this->walletOf($this->marina);
        $keys = app(PixKeyService::class);
        $party = app(PixDirectoryService::class)->partyOf($wallet);

        $this->assertSame('11.222.333/0001-81', $wallet->business->tax_id);
        $this->assertSame(['Marina Costa', '***.982.247-**', false], [$party->name, $party->document, $party->isCompany]);
        $this->assertSame(5, $keys->maximumFor($wallet));
        $this->assertNotContains(PixKeyType::Cnpj, $keys->typesFor($wallet));
        $this->assertSame('52998224725', $this->keyOf($this->marina, PixKeyType::Cpf)->value);
        $this->assertTrue(app(LoanService::class)->isForPerson($wallet));

        $this->travelTo('2026-12-23 22:00:00');
        $this->expectExceptionMessageMatches('/limite noturno. Restam R\$ 1\.000,00/');
        app(WalletService::class)->transfer($wallet, $this->walletOf($this->bruno), 400000, 'noite', $this->confirmation());
    }

    public function test_the_sixth_key_is_refused_until_one_is_removed(): void
    {
        foreach (range(1, 5) as $ignored) {
            $this->keyOf($this->marina, PixKeyType::Random);
        }

        try {
            $this->keyOf($this->marina, PixKeyType::Random);
            $this->fail('Passou do máximo.');
        } catch (WalletException $exception) {
            $this->assertStringContainsString('5 chaves', $exception->getMessage());
        }

        $id = (int) PixKeyRegistration::query()->value('id');
        $this->assertFalse(app(PixKeyService::class)->remove($this->walletOf($this->bruno), $id));
        $this->assertTrue(app(PixKeyService::class)->remove($this->walletOf($this->marina), $id));
        $this->keyOf($this->marina, PixKeyType::Random);
        $this->assertSame(5, PixKeyRegistration::query()->count());
    }
}
