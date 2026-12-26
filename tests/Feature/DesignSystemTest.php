<?php

declare(strict_types=1);

namespace Tests\Feature;

use Tests\TestCase;

final class DesignSystemTest extends TestCase
{
    public function test_design_system_only_exists_on_the_local_machine(): void
    {
        $this->get('/design-system')->assertNotFound();
    }
}
