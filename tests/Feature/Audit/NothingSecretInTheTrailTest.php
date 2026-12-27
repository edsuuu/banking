<?php

declare(strict_types=1);

namespace Tests\Feature\Audit;

use App\Actions\Fortify\ResetUserPassword;
use App\Domain\Audit\AuditAction;
use App\Domain\Blocks\BlockType;
use App\Domain\Cards\DisputeReason;
use App\Domain\Pix\MedSituation;
use App\Domain\Pix\PixKey;
use App\Domain\Pix\PixKeyType;
use App\Domain\Pix\PixOrigin;
use App\Exceptions\Fraud\OperationDeniedException;
use App\Exceptions\Fraud\OperationHeldException;
use App\Livewire\Cards\Index;
use App\Livewire\Operator\Accounts\Show;
use App\Livewire\Pix\Contest;
use App\Livewire\Settings\Security\Password;
use App\Livewire\Settings\Security\TwoFactor;
use App\Logging\HideDatabaseValues;
use App\Models\AccountBlock;
use App\Models\AuditEvent;
use App\Models\Card;
use App\Models\CardPurchase;
use App\Models\FraudReview;
use App\Models\PixMedCase;
use App\Models\PixPayment;
use App\Models\User;
use App\Services\Bank\OperatorDecision;
use App\Services\Blocks\AccountBlockService;
use App\Services\Cards\CardDisputeService;
use App\Services\Cards\CardPurchaseService;
use App\Services\Fraud\FraudReviewService;
use App\Services\Pix\PixDirectoryService;
use App\Services\Pix\PixKeyService;
use App\Services\Pix\PixMedService;
use App\Services\Pix\PixPaymentService;
use App\Services\Wallet\WalletService;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Arr;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use PragmaRX\Google2FA\Google2FA;
use Tests\Concerns\ReadsLogs;
use Tests\Concerns\WithHolders;
use Tests\Concerns\WithOperators;
use Tests\TestCase;

final class NothingSecretInTheTrailTest extends TestCase
{
    use ReadsLogs;
    use RefreshDatabase;
    use WithHolders;
    use WithOperators;

    private const string LONG_NUMBER = '/(?<!\d)(?:\d[ -]?){12,18}\d(?!\d)/';

    /**
     * Passa por toda ação que grava na trilha, e o operador ainda cola documento e cartão no motivo.
     */
    public function test_after_a_whole_journey_there_is_no_secret_in_the_trail_nor_in_the_log(): void
    {
        $this->captureLogs();
        $marina = $this->holderWithAccount('Marina Costa', 50000);
        $olga = $this->holder('Olga Ferraz');
        $secrets = [$marina->document, preg_replace('/\D/', '', $marina->document), $olga->document, 'segredo-novo-1', 'segredo-novo-2', '4111 1111 1111 1111', '4111-1111-1111-1111', '52998224725'];

        $this->confirmed($olga);
        Livewire::test(Password::class)->set('password', 'segredo-novo-1')->set('password_confirmation', 'segredo-novo-1')->call('updatePassword')->assertHasNoErrors();
        app(ResetUserPassword::class)->reset($olga, ['password' => 'segredo-novo-2', 'password_confirmation' => 'segredo-novo-2']);

        $this->confirmed($olga);
        $screen = Livewire::test(TwoFactor::class)->call('enable');
        $twoFactor = decrypt((string) $olga->refresh()->two_factor_secret);
        $code = app(Google2FA::class)->getCurrentOtp($twoFactor);
        $screen->set('code', $code)->call('confirm')->assertHasNoErrors();
        $olga->refresh();
        $secrets = [...$secrets, $twoFactor, $olga->two_factor_secret, ...$olga->recoveryCodes(), $olga->password];
        $this->confirmed($olga);
        Livewire::test(TwoFactor::class)->call('regenerateRecoveryCodes');
        $this->post(route('two-factor.enable'), ['force' => 1])->assertRedirect();
        $olga->refresh();
        $secrets = [...$secrets, decrypt((string) $olga->two_factor_secret), $olga->two_factor_secret, ...$olga->recoveryCodes()];
        $this->confirmed($olga);
        Livewire::test(TwoFactor::class)->call('disable');

        $this->artisan('bank:operator', ['email' => $olga->email])->assertSuccessful();
        auth()->logout();
        $this->post(route('login'), ['email' => $olga->email, 'password' => 'segredo-novo-2'])->assertRedirect();
        $this->assertAuthenticatedAs($olga);
        $secrets[] = (string) $olga->refresh()->remember_token;
        $secrets[] = session()->getId();

        $this->confirmed($olga);
        $screen = Livewire::test(Show::class, ['wallet' => $this->walletOf($marina)->id])
            ->set('note', "Titular {$marina->document}, cartão 4111 1111 1111 1111 e 4111-1111-1111-1111")->call('block')->assertHasNoErrors();
        $block = AccountBlock::query()->sole();
        $screen->set("releaseNotes.{$block->id}", 'Conferido com o documento 52998224725')->call('releaseBlock', $block->id)->assertHasNoErrors();
        $this->artisan('bank:operator', ['email' => $olga->email, '--revoke' => true])->assertSuccessful();

        $this->confirmed($marina);
        Livewire::test(Index::class)->call('order')
            ->set('merchant', 'Loja 4111 1111 1111 1111')->set('amount', '10,00')->call('authorizePurchase')->assertHasErrors('merchant')
            ->set('merchant', 'Mercado')->call('authorizePurchase')->assertHasNoErrors()
            ->call('block')->call('unblock')->assertHasNoErrors();
        $this->disputedPurchase($marina);
        app(CardPurchaseService::class)->cancel(app(CardPurchaseService::class)->authorize(Card::query()->sole(), 'Mercado', 1000, 1, 'cancelada'), $marina);

        $secrets = [...$secrets, '529.982.247-25', $this->riskAndContestation($marina)];

        $events = AuditEvent::query()->oldest('id')->get();
        $this->assertEqualsCanonicalizing(array_column(AuditAction::cases(), 'value'), $events->pluck('event')->unique()->values()->all(), 'Ação nova na trilha entra nesta jornada.');

        $trail = json_encode($events->map(fn (AuditEvent $event): array => $event->getAttributes())->all(), JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        $this->assertStringContainsString('[removido]', $trail);
        $this->assertHasNoSecret($trail, array_filter($secrets));

        foreach (['audit', 'operator', 'banking', 'cards', 'fraud'] as $channel) {
            $this->assertHasNoSecret(json_encode($this->logged($channel), JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), array_filter($secrets));
        }
    }

    /**
     * A mensagem do banco de dados traz os valores que ele recusou. O gancho estraga uma coluna, e a recusa é de verdade.
     */
    public function test_a_statement_that_fails_leaves_no_value_in_any_log(): void
    {
        $this->captureLogs();
        config(['logging.default' => 'stack']);
        $marina = $this->holderWithAccount('Marina Costa', 50000);
        $email = $marina->email;
        $bruno = $this->holderWithAccount('Bruno Dias');
        $key = PixKey::fromStored(app(PixKeyService::class)->register($this->walletOf($bruno), PixKeyType::Email)->key);
        $payment = app(PixPaymentService::class)->send($this->walletOf($marina), $key, app(PixDirectoryService::class)->find($key)?->registrationId, 1000, PixOrigin::Key, 'golpe', $this->justConfirmed());
        $this->confirmed($marina);

        PixMedCase::creating(fn (PixMedCase $case) => $case->setRawAttributes(['protocol' => null] + $case->getAttributes()));
        Livewire::test(Contest::class, ['payment' => $payment->id])->set('situation', MedSituation::Scam->value)->call('choose')
            ->set('description', 'Pediram o CPF 529.982.247-25 e o cartão 4111 1111 1111 1111')->call('review')->call('open')
            ->assertHasErrors()->assertSee('Não deu para concluir agora');

        User::updating(fn (User $user) => $user->setRawAttributes(['email' => null] + $user->getAttributes()));
        Livewire::test(Password::class)->set('password', 'segredo-novo-1')->set('password_confirmation', 'segredo-novo-1')->call('updatePassword')->assertHasErrors('password');

        try {
            $marina->update(['document' => '529.982.247-25']);
            $this->fail('O banco de dados deveria recusar.');
        } catch (QueryException $exception) {
            report($exception);
        }

        foreach (['banking' => 'insert into', 'auth' => 'update', 'single' => 'update'] as $channel => $statement) {
            $text = $this->logText($channel);
            $this->assertStringContainsString('QueryException', $text);
            $this->assertMatchesRegularExpression("/SQLSTATE\\[\\w+\\].*{$statement} [^\\n]*\\?/s", $text, 'a falha precisa continuar diagnosticável');
            $this->assertHasNoSecret($text, ['529.982.247-25', '4111 1111 1111 1111', 'Pediram', '$2y$', $email]);
        }
    }

    /**
     * O Laravel junta os canais dele aos do projeto depois que este arquivo roda: um que falte ali nasce sem o filtro.
     * O de emergência fica fora porque o Laravel o monta sem olhar o tap.
     */
    public function test_every_channel_hides_the_values_of_a_statement(): void
    {
        foreach (Arr::except(config('logging.channels'), 'emergency') as $name => $channel) {
            $this->assertContains(HideDatabaseValues::class, $channel['tap'] ?? [], "O canal {$name} não passa pelo filtro.");
        }
    }

    /**
     * A coluna aceita 500 caracteres, e a nota também: encobrir não pode fazer o motivo crescer.
     */
    public function test_a_note_of_the_maximum_size_still_fits_without_the_documents(): void
    {
        $marina = $this->holderWithAccount('Marina Costa', 50000);
        $note = mb_str_pad(str_repeat('52998224725, 529.982.247-25. ', 12), OperatorDecision::NOTE_MAX, 'á');

        app(AccountBlockService::class)->block($this->walletOf($marina), BlockType::Outbound, 'security_check', $note, null, $this->operator(), $this->justConfirmed());

        $reason = (string) AuditEvent::query()->sole()->reason;
        $this->assertSame(24, mb_substr_count($reason, '[removido]'));
        $this->assertLessThanOrEqual(OperatorDecision::NOTE_MAX, mb_strlen($reason));
    }

    private function disputedPurchase(User $marina): void
    {
        $purchase = app(CardPurchaseService::class)->capture(CardPurchase::query()->sole());
        $disputes = app(CardDisputeService::class);
        $disputes->accept(
            $disputes->open($purchase, DisputeReason::NotRecognized, 1000, 'O cartão 4111 1111 1111 1111 do CPF 529.982.247-25 estava comigo', $marina),
            'Conferido com o documento 52998224725', $this->operator('Otávio Operador'), $this->justConfirmed(),
        );
    }

    /**
     * O cliente conta a história com documento e cartão, e a chave Pix de quem recebe é um documento.
     *
     * @return string o documento de quem recebe
     */
    private function riskAndContestation(User $marina): string
    {
        config(['fraud.screening' => true]);
        $this->travelTo(today()->setTime(14, 0));
        [$from, $bruno, $operator] = [$this->walletOf($marina), $this->holderWithAccount('Bruno Dias'), $this->operator()];
        app(WalletService::class)->deposit($from, 5000000, 'saldo');
        $key = PixKey::fromStored(app(PixKeyService::class)->register($this->walletOf($bruno), PixKeyType::Cpf)->key);
        $registrationId = app(PixDirectoryService::class)->find($key)?->registrationId;
        $send = fn (int $cents, string $request): PixPayment => app(PixPaymentService::class)->send($from, $key, $registrationId, $cents, PixOrigin::Key, $request, $this->justConfirmed(), 'Para o 529.982.247-25');
        $hold = function (string $request) use ($from, $bruno): FraudReview {
            config(['fraud.hold_at' => 0]);

            try {
                app(WalletService::class)->transfer($from, $this->walletOf($bruno), 1000, $request, $this->justConfirmed());
                $this->fail('A transferência deveria ficar em conferência.');
            } catch (OperationHeldException) {
                config(['fraud.hold_at' => 60]);
                $this->travel(20)->minutes();

                return FraudReview::query()->latest('id')->firstOrFail();
            }
        };

        $reviews = app(FraudReviewService::class);
        $reviews->approve($hold('aprovada'), 'Titular 529.982.247-25 confirmou o envio', $operator, $this->justConfirmed());
        $reviews->reject($hold('rejeitada'), 'Titular não reconhece o cartão 4111 1111 1111 1111', $operator, $this->justConfirmed());
        $reviews->expire($hold('vencida'));

        $contests = app(PixMedService::class);
        $story = 'Pediram o CPF 529.982.247-25 e o cartão 4111 1111 1111 1111';
        $contests->accept($contests->open($from, $send(1000, 'golpe-1'), MedSituation::Scam, $story, $marina), 'Golpe confirmado com o titular', $operator, $this->justConfirmed());
        $this->travel(20)->minutes();
        config(['fraud.screening' => false]);
        $contests->cancel($from, $contests->open($from, $send(1000, 'golpe-2'), MedSituation::Other, $story, $marina), $marina);
        config(['fraud.screening' => true]);

        try {
            $send(1000, 'negada');
            $this->fail('O destino marcado deveria recusar.');
        } catch (OperationDeniedException) {
            config(['fraud.screening' => false]);
        }

        return $bruno->document;
    }

    /**
     * Prova que a conferência acusa: sem isto, uma expressão errada passaria sempre.
     */
    #[DataProvider('longNumbers')]
    public function test_the_sweep_would_catch_a_long_number(string $text): void
    {
        $this->assertMatchesRegularExpression(self::LONG_NUMBER, $text);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function longNumbers(): array
    {
        return ['13' => ['a 1234567890123 b'], '16 com espaço' => ['4111 1111 1111 1111'], '19' => ['1234567890123456789']];
    }

    /**
     * Os hashes e o request_id são hexadecimais: por acaso podem ter muitos algarismos seguidos.
     *
     * @param  array<int, string>  $secrets
     */
    private function assertHasNoSecret(string $text, array $secrets): void
    {
        foreach ($secrets as $secret) {
            $this->assertStringNotContainsString($secret, $text);
        }

        $written = (string) preg_replace('/"(hash|previous_hash|request_id|run_id|occurred_at|datetime)":"[^"]*"/', '', $text);
        $this->assertDoesNotMatchRegularExpression(self::LONG_NUMBER, $written);
    }

    private function confirmed(User $user): void
    {
        $this->actingAs($user->refresh());
        session(['auth.password_confirmed_at' => now()->getTimestamp()]);
    }
}
