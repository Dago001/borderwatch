<?php

declare(strict_types=1);

namespace App\Modules\Iam\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Composite login throttling combining account identity, source IP, and progressive backoff.
 *
 * Designed to allow multiple legitimate officers behind a shared border-post NAT/Wi-Fi
 * to authenticate without hitting an IP-only ceiling, while blocking per-account brute force,
 * distributed credential stuffing, and single-IP credential spraying without revealing
 * whether an account exists.
 */
final class LoginThrottleService
{
    public const ACCOUNT_IP_MAX_ATTEMPTS = 5;

    public const ACCOUNT_MAX_ATTEMPTS = 10;

    public const IP_FAILURE_MAX_ATTEMPTS = 25;

    private const ACCOUNT_IP_BASE_DECAY_SECONDS = 60;

    private const ACCOUNT_BASE_DECAY_SECONDS = 120;

    private const IP_FAILURE_DECAY_SECONDS = 300;

    private const MAX_BACKOFF_SECONDS = 900;

    /**
     * Checks whether the login attempt is currently throttled before any credential lookup.
     *
     * @return array{blocked: bool, scope: string|null, retry_after: int}
     */
    public function check(string $email, string $ip): array
    {
        $accountIpKey = $this->accountIpKey($email, $ip);
        if (RateLimiter::tooManyAttempts($accountIpKey, self::ACCOUNT_IP_MAX_ATTEMPTS)) {
            return [
                'blocked' => true,
                'scope' => 'account_ip',
                'retry_after' => max(1, RateLimiter::availableIn($accountIpKey)),
            ];
        }

        $accountKey = $this->accountKey($email);
        if (RateLimiter::tooManyAttempts($accountKey, self::ACCOUNT_MAX_ATTEMPTS)) {
            return [
                'blocked' => true,
                'scope' => 'account',
                'retry_after' => max(1, RateLimiter::availableIn($accountKey)),
            ];
        }

        $ipKey = $this->ipKey($ip);
        if (RateLimiter::tooManyAttempts($ipKey, self::IP_FAILURE_MAX_ATTEMPTS)) {
            return [
                'blocked' => true,
                'scope' => 'ip_abuse',
                'retry_after' => max(1, RateLimiter::availableIn($ipKey)),
            ];
        }

        return [
            'blocked' => false,
            'scope' => null,
            'retry_after' => 0,
        ];
    }

    /**
     * Records a failed authentication or MFA attempt with progressive backoff.
     */
    public function recordFailure(string $email, string $ip): void
    {
        $accountIpKey = $this->accountIpKey($email, $ip);
        $strikeKey = $accountIpKey.':strikes';
        $strikes = (int) Cache::get($strikeKey, 0);

        $accountIpDecay = $this->progressiveDecay(self::ACCOUNT_IP_BASE_DECAY_SECONDS, $strikes);
        $attempts = RateLimiter::hit($accountIpKey, $accountIpDecay);
        if ($attempts >= self::ACCOUNT_IP_MAX_ATTEMPTS) {
            Cache::put($strikeKey, min($strikes + 1, 5), now()->addSeconds(self::MAX_BACKOFF_SECONDS * 2));
        }

        $accountKey = $this->accountKey($email);
        $accountStrikeKey = $accountKey.':strikes';
        $accountStrikes = (int) Cache::get($accountStrikeKey, 0);
        $accountDecay = $this->progressiveDecay(self::ACCOUNT_BASE_DECAY_SECONDS, $accountStrikes);
        $accountAttempts = RateLimiter::hit($accountKey, $accountDecay);
        if ($accountAttempts >= self::ACCOUNT_MAX_ATTEMPTS) {
            Cache::put($accountStrikeKey, min($accountStrikes + 1, 5), now()->addSeconds(self::MAX_BACKOFF_SECONDS * 2));
        }

        RateLimiter::hit($this->ipKey($ip), self::IP_FAILURE_DECAY_SECONDS);
    }

    /**
     * Clears account+IP and account-level counters after a verified sign-in.
     * Intentionally preserves the IP-wide failure counter to retain NAT abuse protection.
     */
    public function clearForAccount(string $email, string $ip): void
    {
        $accountIpKey = $this->accountIpKey($email, $ip);
        RateLimiter::clear($accountIpKey);
        Cache::forget($accountIpKey.':strikes');

        $accountKey = $this->accountKey($email);
        RateLimiter::clear($accountKey);
        Cache::forget($accountKey.':strikes');
    }

    public function emailHash(string $email): string
    {
        return hash('sha256', $this->normalizeEmail($email));
    }

    private function progressiveDecay(int $baseSeconds, int $strikes): int
    {
        $multiplier = 1 << min($strikes, 4);

        return min(self::MAX_BACKOFF_SECONDS, $baseSeconds * $multiplier);
    }

    private function accountIpKey(string $email, string $ip): string
    {
        return 'bw:login:acct_ip:'.hash('sha256', $this->normalizeEmail($email).'|'.$ip);
    }

    private function accountKey(string $email): string
    {
        return 'bw:login:acct:'.hash('sha256', $this->normalizeEmail($email));
    }

    private function ipKey(string $ip): string
    {
        return 'bw:login:ip_fail:'.hash('sha256', $ip);
    }

    private function normalizeEmail(string $email): string
    {
        return strtolower(trim($email));
    }
}
