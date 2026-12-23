<?php

declare(strict_types=1);

namespace App\Domain\Pix;

/**
 * Um lado do Pix, como a outra parte pode ver. O CPF inteiro nunca sai daqui.
 */
final readonly class PixParty
{
    public string $document;

    public bool $isCompany;

    /**
     * @param  int|null  $walletId  nulo quando a conta é de outro banco
     * @param  int|null  $registrationId  cadastro da chave neste banco, que muda quando a chave troca de dono
     */
    public function __construct(
        public string $name,
        string $document,
        public string $institution,
        public string $ispb,
        public ?int $walletId = null,
        public ?int $registrationId = null,
    ) {
        $this->isCompany = str_contains($document, '/');
        $this->document = $this->isCompany ? $document : (string) preg_replace('/^\d{3}\.(\d{3}\.\d{3})-\d{2}$/', '***.$1-**', $document);
    }

    public function accountCode(): string
    {
        return is_null($this->walletId) ? 'settlement' : "customer:{$this->walletId}";
    }
}
