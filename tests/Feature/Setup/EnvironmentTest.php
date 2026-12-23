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

    /**
     * O cache de configuração e o DB_URL do .env vencem o DB_DATABASE do phpunit.xml, e a suíte recriaria o banco
     * de quem desenvolve. O cache de rotas guarda o endereço do Livewire feito com outra APP_KEY.
     */
    public function test_the_suite_ignores_the_caches_and_the_database_url_of_the_developer(): void
    {
        $this->assertStringStartsNotWith(base_path(), app()->getCachedConfigPath());
        $this->assertStringStartsNotWith(base_path(), app()->getCachedRoutesPath());
        $this->assertSame('', env('DB_URL'));
    }
}
