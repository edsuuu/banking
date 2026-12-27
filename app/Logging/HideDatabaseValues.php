<?php

declare(strict_types=1);

namespace App\Logging;

use Illuminate\Database\QueryException;
use Illuminate\Log\Logger;
use Monolog\Formatter\JsonFormatter;
use Monolog\Logger as Monolog;
use Monolog\LogRecord;
use Throwable;

/**
 * A falha de um comando do banco de dados vem com os valores dele: relato, documento, chave Pix, hash da senha. O log
 * fica com a classe, o SQLSTATE, o comando com interrogações e o caminho até a falha. Vale para os canais declarados em
 * config/logging.php, menos o emergency.
 */
final class HideDatabaseValues
{
    private const array VALUES = [
        '~(SQLSTATE\[\w+\](?: \[\d+\])?).*~s' => '$1, detalhe fora do log',
        '~\(Connection: .*~s' => '(comando fora do log)',
    ];

    public function __invoke(Logger $logger): void
    {
        $monolog = $logger->getLogger();

        if ($monolog instanceof Monolog) {
            $monolog->pushProcessor($this->clean(...));
        }
    }

    /**
     * A exceção vira texto aqui, com as que ela encadeia. Deixada para o formato de cada canal, a mensagem original
     * voltaria inteira.
     */
    private function clean(LogRecord $record): LogRecord
    {
        $context = (array) (new JsonFormatter(includeStacktraces: true))->normalizeValue($record->context);
        array_walk_recursive($context, function (mixed &$value): void {
            $value = is_string($value) ? $this->withoutValues($value) : $value;
        });

        $exception = $record->context['exception'] ?? null;

        while ($exception instanceof Throwable && ! $exception instanceof QueryException) {
            $exception = $exception->getPrevious();
        }

        if ($exception instanceof QueryException) {
            $context['sql'] = $exception->getSql();
        }

        return $record->with(message: $this->withoutValues($record->message), context: $context);
    }

    private function withoutValues(string $text): string
    {
        return (string) preg_replace(array_keys(self::VALUES), array_values(self::VALUES), $text);
    }
}
