<?php

declare(strict_types=1);

namespace App\Services\Pix;

use App\Domain\Pix\PixKey;
use App\Domain\Pix\PixParty;
use App\Models\PixKeyRegistration;
use App\Models\Wallet;

/**
 * Faz o papel do diretório do Banco Central: diz de quem é uma chave, aqui ou no banco de fora simulado.
 */
final class PixDirectoryService
{
    public function find(PixKey $key): ?PixParty
    {
        $registration = PixKeyRegistration::query()->with('wallet.business')->where('key', $key->value)->first();

        return is_null($registration) ? $this->external($key->value) : $this->partyOf($registration->wallet, $registration->id);
    }

    public function partyOf(Wallet $wallet, ?int $registrationId = null): PixParty
    {
        $business = $wallet->business;
        $document = $this->documentOf($wallet);
        $name = str_contains($document, '/') ? $business->trading_name : null;

        return new PixParty(
            blank($name) ? $business->holderName() : $name,
            $document,
            config('pix.institution.name'),
            config('pix.institution.ispb'),
            $wallet->id,
            $registrationId,
        );
    }

    public function documentOf(Wallet $wallet): string
    {
        return (string) ($wallet->business->tax_id ?? $wallet->business->users()->oldest('id')->value('document'));
    }

    public function external(string $key): ?PixParty
    {
        $holder = config('external_bank.holders')[$key] ?? null;

        if (is_null($holder)) {
            return null;
        }

        return new PixParty($holder['name'], $holder['document'], config('pix.external_institution.name'), config('pix.external_institution.ispb'));
    }
}
