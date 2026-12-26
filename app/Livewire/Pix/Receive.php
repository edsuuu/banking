<?php

declare(strict_types=1);

namespace App\Livewire\Pix;

use App\Domain\Money;
use App\Domain\Pix\BrCode;
use App\Domain\Pix\PixKey;
use App\Livewire\Concerns\MovesMoney;
use App\Models\PixKeyRegistration;
use App\Services\Pix\PixDirectoryService;
use App\Services\Pix\PixKeyService;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use Livewire\Attributes\Locked;
use Livewire\Component;

final class Receive extends Component
{
    use MovesMoney;

    private const int QR_SIZE = 280;

    private const int QUIET_MODULES = 4;

    public string $keyId = '';

    public string $amount = '';

    public string $txid = '';

    public string $description = '';

    #[Locked]
    public string $payload = '';

    #[Locked]
    public ?int $payloadCents = null;

    public function mount(PixKeyService $keys): void
    {
        $this->keyId = (string) $keys->registrations($this->account())->first()?->id;
    }

    /**
     * @throws ValidationException
     */
    public function generate(PixKeyService $keys, PixDirectoryService $directory): void
    {
        $wallet = $this->account();
        $registration = $keys->registrations($wallet)->first(fn (PixKeyRegistration $registration): bool => (string) $registration->id === $this->keyId);

        if (is_null($registration)) {
            throw ValidationException::withMessages(['keyId' => 'Escolha uma das suas chaves.']);
        }

        $cents = mb_trim($this->amount) === '' ? null : $this->cents('amount');
        $txid = mb_trim($this->txid);
        $description = mb_trim($this->description);

        try {
            $code = new BrCode(
                PixKey::fromStored($registration->key),
                $directory->partyOf($wallet)->name,
                $wallet->business->primaryAddress->city ?? 'Brasil',
                $cents,
                $txid === '' ? null : $txid,
                $description === '' ? null : $description,
            );
        } catch (InvalidArgumentException $exception) {
            $this->refuse('txid', $exception);
        }

        try {
            $this->payload = $code->payload();
        } catch (InvalidArgumentException $exception) {
            $this->refuse('description', $exception);
        }

        $this->payloadCents = $cents;
    }

    /**
     * @throws ValidationException
     */
    private function refuse(string $field, InvalidArgumentException $exception): never
    {
        Log::channel('banking')->info('[INFO] código Pix não gerado', ['user_id' => Auth::id(), 'message' => $exception->getMessage()]);

        throw ValidationException::withMessages([$field => $exception->getMessage()]);
    }

    private function qrCode(): string
    {
        $svg = (new Writer(new ImageRenderer(new RendererStyle(self::QR_SIZE, self::QUIET_MODULES), new SvgImageBackEnd)))->writeString($this->payload);

        return substr($svg, (int) strpos($svg, '<svg'));
    }

    public function render(PixKeyService $keys): View
    {
        return view('livewire.pix.receive', [
            'keys' => $keys->registrations($this->account()),
            'qrCode' => $this->payload === '' ? null : $this->qrCode(),
            'payloadAmount' => is_null($this->payloadCents) ? 'Quem pagar digita o valor' : Money::label($this->payloadCents),
        ]);
    }
}
