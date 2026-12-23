<?php

declare(strict_types=1);

namespace Tests\Feature\Setup;

use Tests\TestCase;

final class EnvironmentTest extends TestCase
{
    public function test_no_versioned_env_file_carries_a_key_or_password(): void
    {
        $filled = preg_grep('/^(APP_KEY|[A-Z_]*(PASSWORD|SECRET|SECRET_ACCESS_KEY))=.+$/', (array) file(base_path('.env.example'), FILE_IGNORE_NEW_LINES));

        $this->assertSame([], $filled);
    }
}
