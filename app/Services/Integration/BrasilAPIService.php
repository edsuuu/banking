<?php

namespace App\Services\Integration;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class BrasilAPIService
{
    private const BASE_URL = 'https://brasilapi.com.br/api';
    private const TIMEOUT = 10;

    private const CEP_CACHE_TTL = 604800;  // 7 dias

    /**
     * Busca endereço por CEP
     */
    public function getCep(string $cep): ?array
    {
        $cep = preg_replace('/\D/', '', $cep);

        if (strlen($cep) !== 8) {
            return null;
        }

        $cacheKey = "brasil_api_cep_{$cep}";

        return Cache::remember($cacheKey, self::CEP_CACHE_TTL, function () use ($cep) {
            try {
                $response = Http::timeout(self::TIMEOUT)
                    ->get(self::BASE_URL . "/cep/v1/{$cep}");

                if ($response->successful()) {
                    $data = $response->json();

                    return [
                        'cep' => $data['cep'] ?? $cep,
                        'street' => $data['street'] ?? null,
                        'neighborhood' => $data['neighborhood'] ?? null,
                        'city' => $data['city'] ?? null,
                        'state' => $data['state'] ?? null,
                    ];
                }

                return null;
            } catch (\Exception $e) {
                Log::channel('daily')->warning('BrasilAPI CEP Error: ' . $e->getMessage(), [
                    'cep' => $cep,
                    'exception' => $e,
                ]);

                return null;
            }
        });
    }

    /**
     * Bancos do cadastro de conta bancária, da lista local em config/banks.php
     *
     * @return Collection<int, array{code: string, name: string, fullName: string, ispb: string}>
     */
    public function getBanks(): Collection
    {
        return collect(config('banks'));
    }

    /**
     * Busca bancos por termo (código ou nome), sem diferenciar acento
     *
     * @return Collection<int, array{code: string, name: string, fullName: string, ispb: string}>
     */
    public function searchBanks(string $term): Collection
    {
        $term = Str::lower(Str::ascii(mb_trim($term)));

        if ($term === '') {
            return collect();
        }

        return $this->getBanks()
            ->filter(fn (array $bank): bool => str_contains(Str::lower(Str::ascii("{$bank['code']} {$bank['name']} {$bank['fullName']}")), $term))
            ->values();
    }

    /**
     * Busca banco por código
     */
    public function getBankByCode(string $code): ?array
    {
        $code = str_pad($code, 3, '0', STR_PAD_LEFT);

        return $this->getBanks()->firstWhere('code', $code);
    }

    /**
     * Limpa cache de CEP específico
     */
    public function clearCepCache(string $cep): void
    {
        $cep = preg_replace('/\D/', '', $cep);
        Cache::forget("brasil_api_cep_{$cep}");
    }
}
