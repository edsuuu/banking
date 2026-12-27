<?php

declare(strict_types=1);

namespace App\Logging;

use Illuminate\Log\Logger;
use Illuminate\Support\Facades\Cache;
use Monolog\Level;
use Monolog\Logger as Monolog;
use Monolog\LogRecord;
use Throwable;

/**
 * Conta os erros do dia por canal, para a tela Saúde. O evento de log do Laravel não diz o canal: por isso a conta entra
 * na configuração de cada um. Fica em arquivo, porque o cache do sistema mora no banco de dados, que pode ter caído.
 */
final class CountErrors
{
    public const array CHANNELS = ['banking', 'cards', 'fraud', 'operator', 'audit', 'auth', 'single'];

    public function __invoke(Logger $logger, string $channel): void
    {
        $monolog = $logger->getLogger();

        if ($monolog instanceof Monolog) {
            $monolog->pushProcessor(function (LogRecord $record) use ($channel): LogRecord {
                if ($record->level->value >= Level::Error->value) {
                    $this->count($channel);
                }

                return $record;
            });
        }
    }

    /**
     * @return array<string, int>
     */
    public static function today(): array
    {
        return array_combine(self::CHANNELS, array_map(fn (string $channel): int => (int) Cache::store('file')->get(self::key($channel)), self::CHANNELS));
    }

    /**
     * ponytail: dois erros no mesmo instante podem contar como um, porque o arquivo não soma de forma atômica. O número
     * exato está no log; se a tela precisar dele, trocar por um contador no Redis.
     *
     * Falhar aqui não pode derrubar quem estava registrando o erro.
     */
    private function count(string $channel): void
    {
        try {
            $cache = Cache::store('file');
            $cache->add(self::key($channel), 0, now()->addDays(2));
            $cache->increment(self::key($channel));
        } catch (Throwable $exception) {
            error_log("[ERRO] contador de erros do canal {$channel}: {$exception->getMessage()}");
        }
    }

    private static function key(string $channel): string
    {
        return 'log-errors:'.today()->toDateString().":{$channel}";
    }
}
