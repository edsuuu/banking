<?php

declare(strict_types=1);

namespace Tests\Feature\Legacy;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class PagesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed();
    }

    #[DataProvider('guestPages')]
    public function test_guest_page_responds(string $uri): void
    {
        $this->get($uri)->assertOk();
    }

    #[DataProvider('userPages')]
    public function test_user_page_responds(string $uri): void
    {
        $this->actingAs(User::query()->oldest('id')->firstOrFail())
            ->withSession(['auth.password_confirmed_at' => time()])
            ->get($uri)
            ->assertOk();
    }

    /**
     * @return array<string, array{string}>
     */
    public static function guestPages(): array
    {
        return [
            'início' => ['/'],
            'entrar' => ['/login'],
            'registro' => ['/register'],
        ];
    }

    /**
     * @return array<string, array{string}>
     */
    public static function userPages(): array
    {
        return [
            'painel' => ['/dashboard'],
            'webhooks' => ['/webhooks'],
            'integrações' => ['/integrations'],
            'configurações' => ['/settings'],
            'saques' => ['/withdrawals'],
            'links' => ['/links'],
            'cobranças' => ['/invoices'],
            'clientes' => ['/customers'],
            'cupons' => ['/coupons'],
            'produtos' => ['/produtos'],
            'produto novo' => ['/produtos/novo'],
        ];
    }
}
