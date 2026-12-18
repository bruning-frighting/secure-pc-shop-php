<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Auth\Concerns\LoginFlow;
use App\Models\User;
use App\Models\WebAuthnCredential;
use App\Services\Passwords;
use App\Services\SecurityLog;
use App\Services\Totp;
use Cose\Algorithm\Manager as AlgorithmManager;
use Cose\Algorithm\Signature\ECDSA\ES256;
use Cose\Algorithm\Signature\RSA\RS256;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Str;
use ParagonIE\ConstantTime\Base64UrlSafe;
use Ramsey\Uuid\Uuid;
use Throwable;
use Webauthn\AttestationStatement\AttestationStatementSupportManager;
use Webauthn\AttestationStatement\NoneAttestationStatementSupport;
use Webauthn\AttestationStatement\PackedAttestationStatementSupport;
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
use Webauthn\PublicKeyCredentialDescriptor;
use Webauthn\PublicKeyCredentialParameters;
use Webauthn\PublicKeyCredentialRequestOptions;
use Webauthn\PublicKeyCredentialRpEntity;
use Webauthn\PublicKeyCredentialUserEntity;
use Webauthn\TrustPath\EmptyTrustPath;

/** Khóa bảo mật (passkey) WebAuthn: đăng ký trong tài khoản và xác thực 2FA khi đăng nhập. */
final class PasskeyController extends Controller
{
    use LoginFlow;

    private const LOCKED_MESSAGE = 'Nhập sai mã quá nhiều lần. Vui lòng đăng nhập lại.';

    public function registerBegin(Request $request): Response|JsonResponse
    {
        $user = $request->user();

        // Xác nhận lại mật khẩu: passkey là một cách 2FA, phiên bị chiếm không được gắn khóa của kẻ tấn công.
        $password = $request->input('password');
        if (! is_string($password) || $password === '' || strlen($password) > 128
            || ! Passwords::verify($password, $user->password_hash)) {
            SecurityLog::event('reauth_failed', 'passkey_register', $user->id);

            return response()->json(['ok' => false, 'error' => 'Mật khẩu xác nhận không đúng.'], 403);
        }

        $challenge = random_bytes(32);
        $request->session()->put('webauthn_reg_challenge', Base64UrlSafe::encodeUnpadded($challenge));

        $options = $this->creationOptions($user, $challenge);

        return response($this->serializer()->serialize($options, 'json'), 200, ['Content-Type' => 'application/json']);
    }

    public function registerFinish(Request $request): JsonResponse
    {
        $user = $request->user();
        $challenge = (string) $request->session()->pull('webauthn_reg_challenge', '');
        $credential = $request->input('credential');

        if ($challenge === '' || ! is_array($credential)) {
            return response()->json(['ok' => false, 'error' => 'Yêu cầu không hợp lệ, vui lòng thử lại.'], 400);
        }

        try {
            $publicKey = $this->serializer()->deserialize(json_encode($credential), PublicKeyCredential::class, 'json');
            if (! $publicKey->response instanceof AuthenticatorAttestationResponse) {
                throw new \RuntimeException('Không phải phản hồi đăng ký.');
            }
            $record = AuthenticatorAttestationResponseValidator::create($this->ceremonyFactory()->creationCeremony())
                ->check(
                    $publicKey->response,
                    $this->creationOptions($user, Base64UrlSafe::decodeNoPadding($challenge)),
                    $this->rpId(),
                );
        } catch (Throwable) {
            SecurityLog::event('passkey_register_failed', null, $user->id);

            return response()->json(['ok' => false, 'error' => 'Không xác minh được khóa bảo mật.'], 400);
        }

        $credentialId = Base64UrlSafe::encodeUnpadded($record->publicKeyCredentialId);
        if (WebAuthnCredential::query()->where('credential_id', $credentialId)->exists()) {
            return response()->json(['ok' => false, 'error' => 'Khóa này đã được đăng ký.'], 400);
        }

        $stored = new WebAuthnCredential();
        $stored->forceFill([
            'user_id' => $user->id,
            'credential_id' => $credentialId,
            'public_key' => Base64UrlSafe::encodeUnpadded($record->credentialPublicKey),
            'sign_count' => $record->counter,
            'name' => $this->passkeyName((string) $request->input('name', ''), $user),
            'is_active' => true,
            'created_at' => now(),
        ])->save();
        SecurityLog::event('passkey_added', null, $user->id);

        return response()->json(['ok' => true, 'redirect' => route('account.security')]);
    }

    public function authBegin(Request $request): Response|JsonResponse
    {
        $user = $this->pendingMfaUser($request);
        if (! $user || $user->passkeys()->doesntExist()) {
            return response()->json(['ok' => false, 'error' => 'Phiên đăng nhập đã hết hạn.'], 400);
        }

        $challenge = random_bytes(32);
        $request->session()->put('webauthn_auth_challenge', Base64UrlSafe::encodeUnpadded($challenge));

        return response(
            $this->serializer()->serialize($this->requestOptions($user, $challenge), 'json'),
            200,
            ['Content-Type' => 'application/json'],
        );
    }

    public function authFinish(Request $request): JsonResponse
    {
        $user = $this->pendingMfaUser($request);
        $challenge = (string) $request->session()->pull('webauthn_auth_challenge', '');
        $credential = $request->input('credential');

        if (! $user || $challenge === '' || ! is_array($credential)) {
            return response()->json(['ok' => false, 'error' => 'Phiên đăng nhập đã hết hạn.'], 400);
        }
        if (Totp::isLocked($user)) {
            return response()->json(['ok' => false, 'error' => self::LOCKED_MESSAGE], 400);
        }

        $row = $user->passkeys()->where('credential_id', (string) ($credential['id'] ?? ''))->first();
        if ($row === null) {
            Totp::recordFailure($user);
            SecurityLog::event('passkey_auth_failed', 'unknown credential', $user->id);

            return response()->json(['ok' => false, 'error' => 'Khóa bảo mật không thuộc tài khoản này.'], 400);
        }

        try {
            $publicKey = $this->serializer()->deserialize(json_encode($credential), PublicKeyCredential::class, 'json');
            if (! $publicKey->response instanceof AuthenticatorAssertionResponse) {
                throw new \RuntimeException('Không phải phản hồi xác thực.');
            }
            $updated = AuthenticatorAssertionResponseValidator::create($this->ceremonyFactory()->requestCeremony())
                ->check(
                    $this->recordOf($row, $user),
                    $publicKey->response,
                    $this->requestOptions($user, Base64UrlSafe::decodeNoPadding($challenge)),
                    $this->rpId(),
                    'user-' . $user->id,
                );
        } catch (Throwable) {
            Totp::recordFailure($user);
            SecurityLog::event('passkey_auth_failed', $row->name, $user->id);

            return response()->json(['ok' => false, 'error' => 'Xác thực bằng khóa bảo mật không thành công.'], 400);
        }

        $row->forceFill(['sign_count' => $updated->counter, 'last_used_at' => now()])->save();
        Totp::clearFailures($user);
        SecurityLog::event('2fa_success', 'passkey', $user->id);

        $next = (string) $request->session()->pull('pending_next', '');
        $redirect = $this->finishLogin($request, $user, $next);

        return response()->json(['ok' => true, 'redirect' => $redirect->getTargetUrl()]);
    }

    private function creationOptions(User $user, string $challenge): PublicKeyCredentialCreationOptions
    {
        return PublicKeyCredentialCreationOptions::create(
            rp: new PublicKeyCredentialRpEntity((string) config('app.name', 'SecurePC'), $this->rpId()),
            user: new PublicKeyCredentialUserEntity($user->email, 'user-' . $user->id, $user->full_name),
            challenge: $challenge,
            pubKeyCredParams: [
                PublicKeyCredentialParameters::createPk(-7),
                PublicKeyCredentialParameters::createPk(-257),
            ],
            authenticatorSelection: new AuthenticatorSelectionCriteria(
                null,
                AuthenticatorSelectionCriteria::USER_VERIFICATION_REQUIREMENT_PREFERRED,
                AuthenticatorSelectionCriteria::RESIDENT_KEY_REQUIREMENT_PREFERRED,
            ),
            attestation: 'none',
            excludeCredentials: $this->descriptors($user),
        );
    }

    private function requestOptions(User $user, string $challenge): PublicKeyCredentialRequestOptions
    {
        return PublicKeyCredentialRequestOptions::create(
            challenge: $challenge,
            rpId: $this->rpId(),
            allowCredentials: $this->descriptors($user),
            userVerification: AuthenticatorSelectionCriteria::USER_VERIFICATION_REQUIREMENT_PREFERRED,
        );
    }

    /** @return list<PublicKeyCredentialDescriptor> */
    private function descriptors(User $user): array
    {
        return $user->passkeys()->get()
            ->map(fn (WebAuthnCredential $c) => new PublicKeyCredentialDescriptor(
                PublicKeyCredentialDescriptor::CREDENTIAL_TYPE_PUBLIC_KEY,
                Base64UrlSafe::decodeNoPadding($c->credential_id),
            ))
            ->values()
            ->all();
    }

    private function recordOf(WebAuthnCredential $row, User $user): CredentialRecord
    {
        return new CredentialRecord(
            publicKeyCredentialId: Base64UrlSafe::decodeNoPadding($row->credential_id),
            type: PublicKeyCredentialDescriptor::CREDENTIAL_TYPE_PUBLIC_KEY,
            transports: [],
            attestationType: 'none',
            trustPath: new EmptyTrustPath(),
            aaguid: Uuid::fromString('00000000-0000-0000-0000-000000000000'),
            credentialPublicKey: Base64UrlSafe::decodeNoPadding($row->public_key),
            userHandle: 'user-' . $user->id,
            counter: (int) $row->sign_count,
        );
    }

    private function passkeyName(string $raw, User $user): string
    {
        $clean = trim(str_replace(['<', '>', '"', "'", '`', ';', '{', '}', '\\'], '', $raw));
        if ($clean !== '') {
            return Str::limit($clean, 60, '');
        }

        return 'Khóa bảo mật ' . ($user->passkeys()->count() + 1);
    }

    private function algorithms(): AlgorithmManager
    {
        return AlgorithmManager::create()->add(ES256::create(), RS256::create());
    }

    private function ceremonyFactory(): CeremonyStepManagerFactory
    {
        $factory = new CeremonyStepManagerFactory();
        $factory->setAllowedOrigins([$this->origin()]);
        $factory->setAlgorithmManager($this->algorithms());
        $factory->setAttestationStatementSupportManager($this->attestationSupport());

        return $factory;
    }

    private function serializer(): \Symfony\Component\Serializer\SerializerInterface
    {
        return (new WebauthnSerializerFactory($this->attestationSupport()))->create();
    }

    private function attestationSupport(): AttestationStatementSupportManager
    {
        return AttestationStatementSupportManager::create([
            NoneAttestationStatementSupport::create(),
            PackedAttestationStatementSupport::create($this->algorithms()),
        ]);
    }

    /** RP ID = hostname của app.public_base_url. */
    private function rpId(): string
    {
        return (string) parse_url($this->baseUrl(), PHP_URL_HOST);
    }

    private function origin(): string
    {
        $parts = parse_url($this->baseUrl());
        $port = isset($parts['port']) ? ':' . $parts['port'] : '';

        return $parts['scheme'] . '://' . $parts['host'] . $port;
    }

    private function baseUrl(): string
    {
        return rtrim((string) config('app.public_base_url'), '/');
    }
}
