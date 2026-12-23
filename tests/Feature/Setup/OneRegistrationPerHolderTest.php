<?php

declare(strict_types=1);

namespace Tests\Feature\Setup;

use App\Models\Business;
use App\Models\User;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use RuntimeException;
use Tests\TestCase;

/**
 * Sem RefreshDatabase: mudar o esquema dentro da transação do teste não funciona em todo banco.
 */
final class OneRegistrationPerHolderTest extends TestCase
{
    private Migration $migration;

    protected function setUp(): void
    {
        parent::setUp();

        $this->artisan('migrate:fresh')->run();
        $this->migration = require database_path('migrations/2026_12_23_000003_one_registration_per_holder.php');
        $this->migration->down();
    }

    protected function tearDown(): void
    {
        RefreshDatabaseState::$migrated = false;

        parent::tearDown();
    }

    public function test_what_was_stored_gets_the_mask_and_the_database_refuses_a_second_one(): void
    {
        $ana = User::factory()->create(['document' => '52998224725', 'phone' => '(11)98888-7777']);
        $bruno = User::factory()->create(['document' => '444.555.666-19', 'phone' => '']);
        $noDocument = User::factory()->create();
        $business = Business::query()->create(['tax_id' => '12345678000195']);

        $this->migration->up();

        $this->assertSame(['529.982.247-25', '(11) 98888-7777'], array_values($ana->refresh()->only('document', 'phone')));
        $this->assertSame(['444.555.666-19', null], array_values($bruno->refresh()->only('document', 'phone')));
        $this->assertNull($noDocument->refresh()->document);
        $this->assertSame('12.345.678/0001-95', $business->refresh()->tax_id);

        $this->expectException(UniqueConstraintViolationException::class);
        User::factory()->create(['document' => '529.982.247-25']);
    }

    public function test_repeated_registrations_stop_the_migration_without_changing_anything(): void
    {
        $first = User::factory()->create(['document' => '529.982.247-25']);
        $second = User::factory()->create(['document' => '52998224725']);

        try {
            $this->migration->up();
            $this->fail('A migration escolheu sozinha um dos cadastros.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString("users.document, nos ids {$first->id}, {$second->id}", $exception->getMessage());
            $this->assertStringNotContainsString('529', $exception->getMessage());
        }

        $this->assertSame('52998224725', $second->refresh()->document);

        $second->delete();
        $this->migration->up();
    }
}
