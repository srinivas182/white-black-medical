<?php

declare(strict_types=1);

namespace App\Identity;

use App\Country\Country;
use App\Privacy\AccountEvents;
use App\Refusal;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Serializer\Encoder\JsonEncode;
use Symfony\Component\Serializer\Normalizer\AbstractObjectNormalizer;
use Symfony\Component\Serializer\SerializerInterface;
use Throwable;
use Webauthn\AttestationStatement\AttestationStatementSupportManager;
use Webauthn\AttestationStatement\NoneAttestationStatementSupport;
use Webauthn\AuthenticatorAssertionResponse;
use Webauthn\AuthenticatorAssertionResponseValidator;
use Webauthn\AuthenticatorAttestationResponse;
use Webauthn\AuthenticatorAttestationResponseValidator;
use Webauthn\AuthenticatorSelectionCriteria;
use Webauthn\CeremonyStep\CeremonyStepManagerFactory;
use Webauthn\CredentialRecord;
use Webauthn\Denormalizer\WebauthnSerializerFactory;
use Webauthn\PublicKeyCredential;
use Webauthn\PublicKeyCredentialCreationOptions;
use Webauthn\PublicKeyCredentialParameters;
use Webauthn\PublicKeyCredentialRequestOptions;
use Webauthn\PublicKeyCredentialRpEntity;
use Webauthn\PublicKeyCredentialUserEntity;

/**
 * Fingerprint, face, or the lock of the device (passkeys). The finger and the face never leave the device: we get a signature, and keep only the public key.
 * The browser binds each key to our address, so a false page cannot use it.
 */
final readonly class Passkeys
{
    public const int MOST = 10;

    private const int TIMEOUT = 120_000;

    private const string SESSION = 'passkey_options';

    private SerializerInterface $json;

    public function __construct(private AccountEvents $events)
    {
        $this->json = (new WebauthnSerializerFactory(new AttestationStatementSupportManager([new NoneAttestationStatementSupport])))->create();
    }

    /** What the browser needs to make a new key. */
    public function offer(Request $request, Account $account): string
    {
        $there = $this->of($account);

        if (count($there) >= self::MOST) {
            throw new Refusal('There is room for '.self::MOST.' devices. Take one out first.');
        }

        $options = PublicKeyCredentialCreationOptions::create(
            PublicKeyCredentialRpEntity::create('Black and White Medicals', self::place()),
            // The name is shown by the phone of the person, so it is masked.
            PublicKeyCredentialUserEntity::create(Phone::from($account->phone)->masked(), $account->id, Phone::from($account->phone)->masked()),
            random_bytes(32),
            [PublicKeyCredentialParameters::create('public-key', -7), PublicKeyCredentialParameters::create('public-key', -257)],
            AuthenticatorSelectionCriteria::create(null, AuthenticatorSelectionCriteria::USER_VERIFICATION_REQUIREMENT_REQUIRED, AuthenticatorSelectionCriteria::RESIDENT_KEY_REQUIREMENT_REQUIRED),
            PublicKeyCredentialCreationOptions::ATTESTATION_CONVEYANCE_PREFERENCE_NONE,
            array_map(fn (CredentialRecord $r) => $r->getPublicKeyCredentialDescriptor(), $there),
            self::TIMEOUT,
        );

        return $this->keep($request, $options);
    }

    public function add(Request $request, Account $account, string $answer): void
    {
        $options = $this->json->deserialize($this->take($request), PublicKeyCredentialCreationOptions::class, 'json');
        $credential = $this->read($answer);

        if (! $credential->response instanceof AuthenticatorAttestationResponse || $options->user->id !== $account->id) {
            throw self::wrong();
        }

        try {
            $record = AuthenticatorAttestationResponseValidator::create($this->steps()->creationCeremony())->check($credential->response, $options, self::place());
        } catch (Throwable $e) {
            report($e);

            throw self::wrong();
        }

        DB::table('passkeys')->insert(['id' => (string) str()->uuid7(), 'account_id' => $account->id, 'credential' => self::name64($record->publicKeyCredentialId), 'record' => $this->write($record), 'name' => OwnDevices::name($request), 'created_at' => now()]);
        $this->events->add($account, 'passkey_added', ['phone' => OwnDevices::name($request)]);
    }

    /** For the sign-in: the device itself knows which accounts it has keys for, so nobody types a number. */
    public function ask(Request $request): string
    {
        return $this->keep($request, PublicKeyCredentialRequestOptions::create(random_bytes(32), self::place(), [], PublicKeyCredentialRequestOptions::USER_VERIFICATION_REQUIREMENT_REQUIRED, self::TIMEOUT));
    }

    public function enter(Request $request, string $answer): Account
    {
        $options = $this->json->deserialize($this->take($request), PublicKeyCredentialRequestOptions::class, 'json');
        $credential = $this->read($answer);
        $row = DB::table('passkeys')->where('credential', self::name64($credential->rawId))->first();

        if ($row === null || ! $credential->response instanceof AuthenticatorAssertionResponse) {
            throw new Refusal('We do not know this fingerprint or face yet. Sign in with your password or a code, then add it under My sign-in.');
        }

        try {
            $record = AuthenticatorAssertionResponseValidator::create($this->steps()->requestCeremony())->check($this->json->deserialize((string) $row->record, CredentialRecord::class, 'json'), $credential->response, $options, self::place(), $credential->response->userHandle ?? (string) $row->account_id);
        } catch (Throwable $e) {
            report($e);

            throw self::wrong();
        }

        DB::table('passkeys')->where('id', $row->id)->update(['record' => $this->write($record), 'last_used_at' => now()]);

        return Account::query()->whereKey((string) $row->account_id)->whereNull('parked_at')->first() ?? throw self::wrong();
    }

    public function has(Account $account): bool
    {
        return DB::table('passkeys')->where('account_id', $account->id)->exists();
    }

    /** @return list<array{id: string, name: string, last: ?string}> */
    public function list(Account $account): array
    {
        return array_values(DB::table('passkeys')->where('account_id', $account->id)->orderByDesc('created_at')->get()
            ->map(fn (object $k): array => ['id' => (string) $k->id, 'name' => (string) $k->name, 'last' => $k->last_used_at === null ? null : Carbon::parse($k->last_used_at)->setTimezone(Country::zone())->format('j M Y')])->all());
    }

    public function remove(Account $account, ?string $id = null): void
    {
        DB::table('passkeys')->where('account_id', $account->id)->when($id !== null, fn ($q) => $q->where('id', $id))->delete() > 0 && $this->events->add($account, 'passkey_removed');
    }

    /** @return list<CredentialRecord> */
    private function of(Account $account): array
    {
        return array_values(DB::table('passkeys')->where('account_id', $account->id)->pluck('record')->map(fn (mixed $r): CredentialRecord => $this->json->deserialize((string) $r, CredentialRecord::class, 'json'))->all());
    }

    private function steps(): CeremonyStepManagerFactory
    {
        $steps = new CeremonyStepManagerFactory;
        $steps->setAllowedOrigins([rtrim(config()->string('app.url'), '/'), ...(app()->isProduction() ? [] : [request()->getSchemeAndHttpHost()])]);

        return $steps;
    }

    /** The address without https and port. A key works only there. */
    private static function place(): string
    {
        $host = parse_url(config()->string('app.url'), PHP_URL_HOST);

        return app()->isProduction() && is_string($host) ? $host : request()->getHost();
    }

    private function keep(Request $request, PublicKeyCredentialCreationOptions|PublicKeyCredentialRequestOptions $options): string
    {
        $json = $this->write($options);
        $request->session()->put(self::SESSION, $json);

        return $json;
    }

    /** Each question is used once. */
    private function take(Request $request): string
    {
        $kept = $request->session()->pull(self::SESSION);

        return is_string($kept) ? $kept : throw new Refusal('This took too long. Try again.');
    }

    private function read(string $answer): PublicKeyCredential
    {
        try {
            return $this->json->deserialize($answer, PublicKeyCredential::class, 'json');
        } catch (Throwable) {
            throw self::wrong();
        }
    }

    private function write(object $what): string
    {
        return $this->json->serialize($what, 'json', [AbstractObjectNormalizer::SKIP_NULL_VALUES => true, JsonEncode::OPTIONS => JSON_THROW_ON_ERROR]);
    }

    private static function name64(string $raw): string
    {
        return rtrim(strtr(base64_encode($raw), '+/', '-_'), '=');
    }

    private static function wrong(): Refusal
    {
        return new Refusal('That did not work. Try again, or use your password or a code.');
    }
}
