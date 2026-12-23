<?php

declare(strict_types=1);

namespace Tests\Feature\Pix;

use App\Domain\Pix\PixKeyType;
use App\Exceptions\Wallet\WalletException;
use App\Models\PixKeyRegistration;
use App\Services\Pix\PixKeyService;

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
