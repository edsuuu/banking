<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SmokeTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    public function test_guest_pages(): void
    {
        $this->withoutVite();
        foreach (['/', '/login', '/register'] as $uri) {
            $response = $this->get($uri);
            fwrite(STDERR, sprintf("%-28s %d\n", $uri, $response->status()));
        }
        $this->assertTrue(true);
    }

    public function test_auth_pages(): void
    {
        $this->withoutVite();
        $user = User::query()->whereNotNull('business_id')->firstOrFail();
        $failures = [];
        foreach (['/dashboard', '/webhooks', '/integrations', '/settings', '/withdrawals', '/links', '/invoices', '/customers', '/coupons', '/produtos', '/produtos/novo'] as $uri) {
            $response = $this->actingAs($user)->withSession(['auth.password_confirmed_at' => time()])->get($uri);
            $line = sprintf("%-28s %d", $uri, $response->status());
            if ($response->status() >= 500) {
                $line .= '  '.substr((string) $response->exception?->getMessage(), 0, 200);
                $failures[] = $uri;
            }
            fwrite(STDERR, $line."\n");
        }
        $this->assertSame([], $failures);
    }
}
