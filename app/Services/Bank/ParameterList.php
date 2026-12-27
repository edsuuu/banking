<?php

declare(strict_types=1);

namespace App\Services\Bank;

use App\Domain\Money;
use Carbon\CarbonImmutable;

final class ParameterList
{
    public const array CONFIGS = ['banking', 'pix', 'loans', 'debts', 'consortium', 'cards', 'fraud'];

    /**
     * Cada fase entra na tela quando existe o config/<fase>.php dela com a chave "parameters".
     *
     * @return list<array{title: string, items: list<array{label: string, value: string, source: string, url: string|null, checkedAt: string}>}>
     */
    public function groups(): array
    {
        $groups = [];

        foreach (self::CONFIGS as $config) {
            $parameters = config("{$config}.parameters");

            if (is_null($parameters)) {
                continue;
            }

            $items = [];

            foreach ($parameters['items'] as $key => $item) {
                $items[] = [
                    'label' => $item['label'],
                    'value' => $this->format((string) config("{$config}.{$key}"), $item['unit'], $item['suffix'] ?? ''),
                    'source' => $item['source'],
                    'url' => $item['url'] ?? null,
                    'checkedAt' => CarbonImmutable::parse($item['checked_at'])->format('d/m/Y'),
                ];
            }

            $groups[] = ['title' => $parameters['title'], 'items' => $items];
        }

        return $groups;
    }

    private function format(string $value, string $unit, string $suffix): string
    {
        $text = match ($unit) {
            'cents' => Money::label((int) $value),
            'ppm' => $this->percent((int) $value),
            default => str_replace('.', ',', $value)." {$unit}",
        };

        return mb_trim("{$text} {$suffix}");
    }

    private function percent(int $ppm): string
    {
        $fraction = rtrim(str_pad((string) ($ppm % 10_000), 4, '0', STR_PAD_LEFT), '0');

        return intdiv($ppm, 10_000).($fraction === '' ? '' : ",{$fraction}").'%';
    }
}
