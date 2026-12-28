<?php

declare(strict_types=1);

namespace App\Modules\Iam\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Iam\Services\LoginThrottleService;
use App\Modules\Iam\Services\TotpService;
use App\Modules\Shared\Http\ProblemDetails;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Hash;

final class AuthController extends Controller
{
    public function __construct(
        private readonly TotpService $totp,
        private readonly AuditLogger $audit,
        private readonly LoginThrottleService $loginThrottle,
    ) {}

    public function login(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
            'device_name' => ['sometimes', 'string', 'max:120'],
            'mfa_code' => ['sometimes', 'nullable', 'string', 'max:16'],
        ]);

        $email = (string) $validated['email'];
        $ip = (string) ($request->ip() ?? 'unknown');

        // Enforce account+IP, account-wide, and IP-abuse throttling BEFORE looking up the user
        // so responses never disclose whether an account exists.
        $throttle = $this->loginThrottle->check($email, $ip);
        if ($throttle['blocked']) {
            $this->audit->record(
                action: 'auth.login_throttled',
                outcome: 'denied',
                context: [
                    'scope' => $throttle['scope'],
                    'retry_after_seconds' => $throttle['retry_after'],
                    'email_hash' => $this->loginThrottle->emailHash($email),
                ],
                request: $request,
            );

            return ProblemDetails::response(
                $request,
                429,
                'Too Many Requests',
                'Too many authentication attempts. Please wait before retrying.',
                'rate-limited',
            )->header('Retry-After', (string) $throttle['retry_after']);
        }

        /** @var User|null $user */
        $user = User::withTrashed()->where('email', $email)->first();

        if ($user === null || ! Hash::check($validated['password'], $user->password)) {
            $this->loginThrottle->recordFailure($email, $ip);

            $this->audit->record(
                action: 'auth.login_failed',
                outcome: 'failure',
                context: [
                    'email_hash' => $this->loginThrottle->emailHash($email),
                    'reason' => 'invalid_credentials',
                ],
                actorUserId: $user?->id,
                request: $request,
            );

            return ProblemDetails::response(
                $request,
                401,
                'Invalid Credentials',
                'The provided credentials are incorrect.',
                'invalid-credentials',
            );
        }

        if (! $user->isActive()) {
            $this->loginThrottle->recordFailure($email, $ip);

            $this->audit->record(
                action: 'auth.login_blocked_inactive',
                outcome: 'denied',
                targetType: 'user',
                targetId: (string) $user->uuid,
                actorUserId: $user->id,
                request: $request,
            );

            return ProblemDetails::response(
                $request,
                403,
                'Account Inactive',
                'This account is suspended or deactivated.',
                'account-inactive',
            );
        }

        if ($user->mfa_enabled) {
            $code = (string) ($validated['mfa_code'] ?? '');
            $secret = $user->mfa_secret_encrypted ? Crypt::decryptString($user->mfa_secret_encrypted) : '';

            if ($code === '' || $secret === '' || ! $this->totp->verifyCode($secret, $code)) {
                $this->loginThrottle->recordFailure($email, $ip);

                $this->audit->record(
                    action: 'auth.mfa_failed',
                    outcome: 'denied',
                    targetType: 'user',
                    targetId: (string) $user->uuid,
                    actorUserId: $user->id,
                    request: $request,
                );

                return ProblemDetails::response(
                    $request,
                    401,
                    'Multi-Factor Authentication Required',
                    'A valid 6-digit verification code is required to complete sign-in.',
                    'mfa-required',
                );
            }
        }

        $this->loginThrottle->clearForAccount($email, $ip);

        $memberships = $user->memberships()
            ->with(['tenant', 'role', 'orgNode'])
            ->where('status', 'active')
            ->get();

        $requiresMfa = $user->is_platform_operator
            || $memberships->contains(fn ($m) => (bool) ($m->role?->requires_mfa ?? false));

        if ($requiresMfa && ! $user->mfa_enabled) {
            $deviceName = $validated['device_name'] ?? 'api-client';
            $restrictedToken = $user->createToken($deviceName.' (mfa-setup)', ['mfa:setup'], now()->addMinutes(15));

            $this->audit->record(
                action: 'auth.mfa_enrollment_required',
                outcome: 'success',
                targetType: 'user',
                targetId: (string) $user->uuid,
                context: ['device_name' => $deviceName],
                actorUserId: $user->id,
                request: $request,
            );

            return response()->json([
                'token_type' => 'Bearer',
                'access_token' => $restrictedToken->plainTextToken,
                'expires_at' => $restrictedToken->accessToken->expires_at?->toISOString(),
                'mfa_enrollment_required' => true,
                'allowed_actions' => ['mfa:setup'],
                'user' => $this->formatUser($user, $memberships),
            ]);
        }

        $deviceName = $validated['device_name'] ?? 'api-client';
        $token = $user->createToken($deviceName, ['*'], now()->addHours(12));

        $user->forceFill(['last_login_at' => now('UTC')])->save();

        $primaryTenantId = $memberships->count() === 1 ? $memberships->first()->tenant_id : null;

        $this->audit->record(
            action: 'auth.login_succeeded',
            outcome: 'success',
            targetType: 'user',
            targetId: (string) $user->uuid,
            context: ['device_name' => $deviceName, 'mfa_verified' => $user->mfa_enabled],
            tenantId: $primaryTenantId,
            actorUserId: $user->id,
            request: $request,
        );

        return response()->json([
            'token_type' => 'Bearer',
            'access_token' => $token->plainTextToken,
            'expires_at' => $token->accessToken->expires_at?->toISOString(),
            'mfa_enrollment_required' => false,
            'user' => $this->formatUser($user, $memberships),
        ]);
    }

    public function me(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $memberships = $user->memberships()
            ->with(['tenant', 'role', 'orgNode'])
            ->where('status', 'active')
            ->get();

        return response()->json([
            'user' => $this->formatUser($user, $memberships),
        ]);
    }

    public function logout(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $token = $user->currentAccessToken();

        if ($token !== null && method_exists($token, 'delete')) {
            $token->delete();
        }

        $this->audit->record(
            action: 'auth.logout',
            outcome: 'success',
            targetType: 'user',
            targetId: (string) $user->uuid,
            actorUserId: $user->id,
            request: $request,
        );

        return response()->json(['status' => 'signed_out']);
    }

    public function sessions(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $currentId = $user->currentAccessToken()?->id;

        $sessions = $user->tokens()->orderByDesc('created_at')->get()->map(fn ($token) => [
            'id' => $token->id,
            'device_name' => $token->name,
            'is_current' => $token->id === $currentId,
            'last_used_at' => $token->last_used_at?->toISOString(),
            'expires_at' => $token->expires_at?->toISOString(),
            'created_at' => $token->created_at?->toISOString(),
        ]);

        return response()->json(['data' => $sessions]);
    }

    public function revokeSession(Request $request, int $tokenId): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $deleted = $user->tokens()->where('id', $tokenId)->delete();

        if ($deleted === 0) {
            return ProblemDetails::response(
                $request,
                404,
                'Session Not Found',
                'The specified device session does not exist for your account.',
                'session-not-found',
            );
        }

        $this->audit->record(
            action: 'auth.session_revoked',
            outcome: 'success',
            targetType: 'personal_access_token',
            targetId: (string) $tokenId,
            actorUserId: $user->id,
            request: $request,
        );

        return response()->json(['status' => 'revoked']);
    }

    public function setupMfa(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $secret = $this->totp->generateSecret();

        $user->forceFill([
            'mfa_secret_encrypted' => Crypt::encryptString($secret),
            'mfa_enabled' => false,
            'mfa_confirmed_at' => null,
        ])->save();

        $this->audit->record(
            action: 'auth.mfa_setup_initiated',
            outcome: 'success',
            targetType: 'user',
            targetId: (string) $user->uuid,
            actorUserId: $user->id,
            request: $request,
        );

        return response()->json([
            'secret' => $secret,
            'provisioning_uri' => $this->totp->provisioningUri($user->email, $secret),
        ]);
    }

    public function confirmMfa(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'code' => ['required', 'string', 'size:6'],
        ]);

        /** @var User $user */
        $user = $request->user();
        if (empty($user->mfa_secret_encrypted)) {
            return ProblemDetails::response(
                $request,
                422,
                'MFA Not Initialised',
                'Initiate MFA setup before confirming a verification code.',
                'mfa-not-initialised',
            );
        }

        $secret = Crypt::decryptString($user->mfa_secret_encrypted);
        if (! $this->totp->verifyCode($secret, $validated['code'])) {
            return ProblemDetails::response(
                $request,
                422,
                'Invalid Verification Code',
                'The submitted 6-digit MFA code is invalid or expired.',
                'invalid-mfa-code',
            );
        }

        $user->forceFill([
            'mfa_enabled' => true,
            'mfa_confirmed_at' => now('UTC'),
        ])->save();

        $upgradedToken = null;
        $currentToken = $user->currentAccessToken();
        if ($currentToken !== null && ! $user->tokenCan('*') && $user->tokenCan('mfa:setup')) {
            $deviceName = str_replace(' (mfa-setup)', '', (string) $currentToken->name);
            if (method_exists($currentToken, 'delete')) {
                $currentToken->delete();
            }
            $upgradedToken = $user->createToken($deviceName ?: 'api-client', ['*'], now()->addHours(12));
        }

        $this->audit->record(
            action: 'auth.mfa_enabled',
            outcome: 'success',
            targetType: 'user',
            targetId: (string) $user->uuid,
            actorUserId: $user->id,
            request: $request,
        );

        $response = ['mfa_enabled' => true];
        if ($upgradedToken !== null) {
            $response['token_type'] = 'Bearer';
            $response['access_token'] = $upgradedToken->plainTextToken;
            $response['expires_at'] = $upgradedToken->accessToken->expires_at?->toISOString();
        }

        return response()->json($response);
    }

    /**
     * @param \Illuminate\Support\Collection<int, \App\Modules\Iam\Models\Membership> $memberships
     * @return array<string, mixed>
     */
    private function formatUser(User $user, $memberships): array
    {
        return [
            'uuid' => $user->uuid,
            'name' => $user->name,
            'email' => $user->email,
            'status' => $user->status,
            'mfa_enabled' => $user->mfa_enabled,
            'preferred_locale' => $user->preferred_locale,
            'preferred_timezone' => $user->preferred_timezone,
            'memberships' => $memberships->map(fn ($m) => [
                'uuid' => $m->uuid,
                'tenant_code' => $m->tenant?->code,
                'tenant_name' => $m->tenant?->name,
                'role' => $m->role?->slug,
                'org_node_uuid' => $m->orgNode?->uuid,
                'org_node_name' => $m->orgNode?->name,
            ])->values()->all(),
        ];
    }
}
