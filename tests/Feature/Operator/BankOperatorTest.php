<?php

declare(strict_types=1);

namespace Tests\Feature\Operator;

use App\Models\AuditEvent;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class BankOperatorTest extends TestCase
{
    use RefreshDatabase;

    public function test_gives_and_takes_the_role_and_records_each_change_once(): void
    {
        $user = User::factory()->create(['email' => 'olga@example.com']);
        $user->update(['role' => 'operator']);
        $this->assertFalse($user->fresh()?->isOperator(), 'o papel não pode entrar por preenchimento em massa');

        $this->artisan('bank:operator', ['email' => 'Olga@example.com'])->assertExitCode(0);
        $this->artisan('bank:operator', ['email' => 'olga@example.com'])->expectsOutputToContain('Nada mudou')->assertExitCode(0);
        $this->assertTrue($user->fresh()?->isOperator());

        $this->artisan('bank:operator', ['email' => 'olga@example.com', '--revoke' => true])->assertExitCode(0);
        $this->assertFalse($user->fresh()?->isOperator());

        $events = AuditEvent::query()->oldest('id')->get();
        $this->assertSame(['role.granted', 'role.revoked'], $events->pluck('event')->all());
        $this->assertSame(['system', null, '{"role":"customer"}', '{"role":"operator"}'], [$events[0]?->actor_type, $events[0]->actor_id, $events[0]->before, $events[0]->after]);
    }

    public function test_an_unknown_email_fails(): void
    {
        $this->artisan('bank:operator', ['email' => 'ninguem@example.com'])->assertExitCode(1);
        $this->assertSame(0, AuditEvent::query()->count());
    }
}
