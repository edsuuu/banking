<?php

declare(strict_types=1);

namespace Tests\Concerns;

use Illuminate\Support\Facades\Log;

/**
 * Lê o que cada canal gravou de verdade, em arquivo próprio do teste, com o formato de config/logging.php.
 */
trait ReadsLogs
{
    private string $logFolder;

    protected function captureLogs(): void
    {
        $this->logFolder = sys_get_temp_dir().'/banking-log-'.bin2hex(random_bytes(6));

        foreach (['banking', 'cards', 'fraud', 'operator', 'audit', 'auth', 'single'] as $channel) {
            config(["logging.channels.{$channel}.driver" => 'single', "logging.channels.{$channel}.level" => 'debug', "logging.channels.{$channel}.path" => "{$this->logFolder}/{$channel}.log"]);
            Log::forgetChannel($channel);
        }

        Log::forgetChannel('stack');

        $this->beforeApplicationDestroyed(function (): void {
            array_map(unlink(...), glob("{$this->logFolder}/*.log") ?: []);
            is_dir($this->logFolder) && rmdir($this->logFolder);
        });
    }

    protected function logText(string $channel): string
    {
        $file = "{$this->logFolder}/{$channel}.log";

        return is_file($file) ? (string) file_get_contents($file) : '';
    }

    /**
     * @return list<array{message: string, context: array<string, mixed>, level_name: string, channel: string, datetime: string, extra: array<string, mixed>}>
     */
    protected function logged(string $channel): array
    {
        $file = "{$this->logFolder}/{$channel}.log";

        return is_file($file)
            ? array_map(fn (string $line): array => json_decode($line, true, flags: JSON_THROW_ON_ERROR), file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [])
            : [];
    }
}
