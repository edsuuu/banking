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

    private const array MONEY_FOLDERS = [
        'app/Domain', 'app/Services/Ledger', 'app/Services/Wallet', 'app/Services/Accounts', 'app/Services/Bank', 'app/Services/Loans',
        'app/Livewire/Account', 'app/Livewire/Concerns', 'app/Livewire/Loans', 'app/Livewire/Simulator', 'app/Livewire/Statement', 'app/Livewire/Transfer', 'app/Livewire/Withdrawals',
        'app/Livewire/Pix', 'app/Services/Pix', 'app/Livewire/Debts', 'app/Services/Debts', 'app/Livewire/Consortium', 'app/Services/Consortium',
    ];

    public function test_money_code_never_touches_floating_point(): void
    {
        $found = [];

        foreach (self::MONEY_FOLDERS as $folder) {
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
