<?php

declare(strict_types=1);

namespace App\Livewire\Concerns;

use App\Domain\Money;
use App\Exceptions\Wallet\InsufficientBalanceException;
use App\Exceptions\Wallet\WalletException;
use App\Models\Wallet;
use App\Services\Bank\RecentConfirmation;
use Closure;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use Livewire\Attributes\Locked;
use Livewire\Livewire;
use Throwable;

/**
 * O que protege dinheiro numa tela. O Livewire não reaplica no pedido da ação o middleware da rota, e todo
 * método público é chamável pelo navegador: por isso cada ação chama aqui o que precisa, antes de mover valor.
 */
trait MovesMoney
{
    #[Locked]
    public string $operationKey = '';

    public function mountMovesMoney(): void
    {
        $this->renewKey();
    }

    protected function renewKey(): void
    {
        $this->operationKey = (string) Str::uuid();
    }

    /**
     * A conta é sempre a de quem está na sessão. Nunca use id de conta vindo de propriedade pública.
     */
    protected function account(): Wallet
    {
        return Auth::user()?->openWallet() ?? abort(404);
    }

    protected function simulator(): void
    {
        abort_unless(config('banking.simulator'), 404);
    }

    /**
     * Nulo quando a confirmação venceu: a pessoa já foi mandada para a tela de confirmar, e a ação só retorna.
     */
    protected function confirmation(): ?RecentConfirmation
    {
        $confirmation = RecentConfirmation::from(session('auth.password_confirmed_at'));

        if (is_null($confirmation)) {
            Log::channel('banking')->info('[INFO] saída de dinheiro pediu nova confirmação de identidade', ['user_id' => Auth::id()]);
            session()->put('url.intended', Livewire::originalUrl());
            $this->redirectRoute('password.confirm');
        }

        return $confirmation;
    }

    /**
     * @throws ValidationException
     */
    protected function limitActions(string $field): void
    {
        if (RateLimiter::hit('money:'.Auth::id()) > config('banking.security.money_actions_per_minute')) {
            throw ValidationException::withMessages([$field => 'Muitas tentativas seguidas. Espere um minuto e tente de novo.']);
        }
    }

    /**
     * @throws ValidationException
     */
    protected function cents(string $field, int $minimumCents = 1): int
    {
        try {
            $money = Money::fromInput((string) $this->{$field});
        } catch (InvalidArgumentException $exception) {
            Log::channel('banking')->info('[INFO] valor digitado recusado', ['user_id' => Auth::id(), 'message' => $exception->getMessage()]);

            throw ValidationException::withMessages([$field => $exception->getMessage()]);
        }

        if ($money->cents < $minimumCents) {
            throw ValidationException::withMessages([$field => 'O valor mínimo é '.(new Money($minimumCents))->format().'.']);
        }

        return $money->cents;
    }

    /**
     * Roda a operação e transforma a recusa em mensagem no campo. A chave não muda quando falha: tentar de
     * novo devolve o que já foi feito, se a resposta se perdeu no caminho.
     *
     * @template T
     *
     * @param  Closure(): T  $operation
     * @return T
     *
     * @throws ValidationException
     */
    protected function moveMoney(string $field, Closure $operation): mixed
    {
        try {
            return $operation();
        } catch (InsufficientBalanceException $exception) {
            $message = 'Saldo insuficiente. Disponível: '.Money::fromInput(str_replace('.', ',', $exception->available))->format().'.';
            $this->logRefusal($exception);
        } catch (WalletException $exception) {
            $message = $exception->getMessage();
            $this->logRefusal($exception);
        } catch (Throwable $exception) {
            $message = 'Não deu para concluir agora. Tente de novo: o que já tiver sido feito não se repete.';
            Log::channel('banking')->error('[ERRO] operação de dinheiro falhou', [
                'user_id' => Auth::id(),
                'operation_key' => $this->operationKey,
                'exception' => $exception,
                'message' => $exception->getMessage(),
                'file' => $exception->getFile(),
                'line' => $exception->getLine(),
            ]);
        }

        throw ValidationException::withMessages([$field => $message]);
    }

    private function logRefusal(WalletException $exception): void
    {
        Log::channel('banking')->warning('[WARN] operação de dinheiro recusada', [
            'user_id' => Auth::id(),
            'operation_key' => $this->operationKey,
            'message' => $exception->getMessage(),
        ]);
    }
}
