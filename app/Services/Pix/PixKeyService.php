<?php

declare(strict_types=1);

namespace App\Services\Pix;

use App\Domain\Pix\PixKey;
use App\Domain\Pix\PixKeyType;
use App\Exceptions\Wallet\WalletException;
use App\Models\PixKeyRegistration;
use App\Models\User;
use App\Models\Wallet;
use App\Services\Ledger\LedgerService;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use InvalidArgumentException;

final readonly class PixKeyService
{
    private const string TAKEN = 'Essa chave já está em outra conta. Cada chave fica em uma conta só.';

    public function __construct(private PixDirectoryService $directory) {}

    /**
     * A pessoa escolhe só o tipo. O valor sai do cadastro dela: assim ninguém registra documento, e-mail ou celular de outro.
     *
     * @throws WalletException
     */
    public function register(Wallet $wallet, PixKeyType $type): PixKeyRegistration
    {
        if (! in_array($type, $this->typesFor($wallet), true)) {
            throw new WalletException("Esta conta não pode ter chave de {$type->label()}.");
        }

        $key = $this->keyOf($wallet, $type);

        if (! is_null($this->directory->external($key->value))) {
            throw new WalletException(self::TAKEN);
        }

        try {
            return DB::transaction(function () use ($wallet, $key): PixKeyRegistration {
                // Trava a conta: sem isto, dois cadastros juntos contam a mesma quantidade e passam do máximo.
                Wallet::query()->whereKey($wallet->id)->update(['updated_at' => now()]);

                if (PixKeyRegistration::query()->where('wallet_id', $wallet->id)->count() >= $this->maximumFor($wallet)) {
                    throw new WalletException("Você já tem {$this->maximumFor($wallet)} chaves, o máximo desta conta. Remova uma para cadastrar outra.");
                }

                return PixKeyRegistration::query()->create(['wallet_id' => $wallet->id, 'type' => $key->type, 'key' => $key->value]);
            }, LedgerService::DEADLOCK_ATTEMPTS);
        } catch (UniqueConstraintViolationException $exception) {
            Log::channel('banking')->warning('[WARN] chave Pix já cadastrada', ['wallet_id' => $wallet->id, 'type' => $type->value, 'message' => $exception->getMessage()]);

            return PixKeyRegistration::query()->where('wallet_id', $wallet->id)->where('key', $key->value)->first()
                ?? throw new WalletException(self::TAKEN);
        }
    }

    public function remove(Wallet $wallet, int $registrationId): bool
    {
        return PixKeyRegistration::query()->where('wallet_id', $wallet->id)->whereKey($registrationId)->delete() === 1;
    }

    /**
     * @return Collection<int, PixKeyRegistration>
     */
    public function registrations(Wallet $wallet): Collection
    {
        return PixKeyRegistration::query()->where('wallet_id', $wallet->id)->oldest('id')->get();
    }

    /**
     * @return list<PixKeyType>
     */
    public function typesFor(Wallet $wallet): array
    {
        return [$wallet->business->isCompany() ? PixKeyType::Cnpj : PixKeyType::Cpf, PixKeyType::Email, PixKeyType::Phone, PixKeyType::Random];
    }

    public function maximumFor(Wallet $wallet): int
    {
        return config($wallet->business->isCompany() ? 'pix.keys.company' : 'pix.keys.person');
    }

    /**
     * @throws WalletException
     */
    private function keyOf(Wallet $wallet, PixKeyType $type): PixKey
    {
        $holder = User::query()->where('business_id', $wallet->business_id)->oldest('id')->firstOrFail();

        try {
            return PixKey::fromStored(match ($type) {
                PixKeyType::Cpf, PixKeyType::Cnpj => (string) preg_replace('/[^0-9A-Z]/', '', $wallet->business->holderDocument()),
                PixKeyType::Email => mb_strtolower($holder->email),
                PixKeyType::Phone => '+55'.preg_replace('/\D/', '', (string) $holder->phone),
                PixKeyType::Random => (string) Str::uuid(),
            });
        } catch (InvalidArgumentException $exception) {
            Log::channel('banking')->warning('[WARN] dado do cadastro não serve como chave Pix', ['wallet_id' => $wallet->id, 'type' => $type->value, 'message' => $exception->getMessage()]);

            throw new WalletException("O dado do seu cadastro não serve como chave de {$type->label()}.");
        }
    }
}
