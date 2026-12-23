<?php

declare(strict_types=1);

namespace Tests\Unit\Domain;

use PhpToken;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

final class NoFloatTest extends TestCase
{
    private const array FORBIDDEN_WORDS = ['float', 'floatval', 'doubleval', 'round', 'floor', 'ceil', 'number_format', 'fdiv'];

    public function test_money_code_never_touches_floating_point(): void
    {
        $found = [];

        foreach (['app/Domain', 'app/Services/Ledger'] as $folder) {
            foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(dirname(__DIR__, 3)."/{$folder}", RecursiveDirectoryIterator::SKIP_DOTS)) as $file) {
                foreach (PhpToken::tokenize((string) file_get_contents($file->getPathname())) as $token) {
                    if ($token->is([T_DNUMBER, T_DOUBLE_CAST, '/']) || ($token->is(T_STRING) && in_array(strtolower($token->text), self::FORBIDDEN_WORDS, true))) {
                        $found[] = "{$file->getFilename()}:{$token->line} {$token->text}";
                    }
                }
            }
        }

        $this->assertSame([], $found);
    }
}
