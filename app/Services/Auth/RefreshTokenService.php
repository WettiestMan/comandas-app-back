<?php

namespace App\Services\Auth;

use App\Models\RefreshSession;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class RefreshTokenService
{
    /**
     * @return array{token: string, remember: bool, expires_at: CarbonInterface}
     */
    public function issue(User $user, bool $remember): array
    {
        $selector = (string) Str::uuid();
        $secret = bin2hex(random_bytes(32));
        $now = now();
        $absoluteExpiresAt = $now->copy()->addMinutes((int) config(
            $remember ? 'auth.refresh.remember_absolute_ttl' : 'auth.refresh.session_ttl'
        ));
        $expiresAt = $this->nextExpiry($remember, $absoluteExpiresAt, $now);

        RefreshSession::query()->create([
            'id' => $selector,
            'user_id' => $user->id,
            'token_hash' => hash('sha256', $secret),
            'token_version' => $user->token_version,
            'remember' => $remember,
            'expires_at' => $expiresAt,
            'absolute_expires_at' => $absoluteExpiresAt,
        ]);

        return [
            'token' => $selector.'.'.$secret,
            'remember' => $remember,
            'expires_at' => $expiresAt,
        ];
    }

    /**
     * @return array{user: User, token: string, remember: bool, expires_at: CarbonInterface}|null
     */
    public function rotate(?string $token): ?array
    {
        $parsedToken = $this->parse($token);
        if ($parsedToken === null) {
            return null;
        }

        [$selector, $secret] = $parsedToken;

        return DB::transaction(function () use ($selector, $secret): ?array {
            $session = RefreshSession::query()->whereKey($selector)->lockForUpdate()->first();
            if ($session === null || $session->revoked_at !== null) {
                return null;
            }

            if (! hash_equals($session->token_hash, hash('sha256', $secret))) {
                $session->forceFill(['revoked_at' => now()])->save();

                return null;
            }

            $user = $session->user;
            if (
                $session->expires_at->isPast()
                || $session->absolute_expires_at->isPast()
                || ! $user instanceof User
                || ! $user->is_active
                || (int) $session->token_version !== (int) $user->token_version
            ) {
                $session->forceFill(['revoked_at' => now()])->save();

                return null;
            }

            $newSecret = bin2hex(random_bytes(32));
            $expiresAt = $this->nextExpiry($session->remember, $session->absolute_expires_at);

            $session->forceFill([
                'token_hash' => hash('sha256', $newSecret),
                'expires_at' => $expiresAt,
                'last_used_at' => now(),
            ])->save();

            return [
                'user' => $user,
                'token' => $selector.'.'.$newSecret,
                'remember' => $session->remember,
                'expires_at' => $expiresAt,
            ];
        });
    }

    public function revoke(?string $token): void
    {
        $parsedToken = $this->parse($token);
        if ($parsedToken === null) {
            return;
        }

        [$selector, $secret] = $parsedToken;

        RefreshSession::query()
            ->whereKey($selector)
            ->where('token_hash', hash('sha256', $secret))
            ->whereNull('revoked_at')
            ->update(['revoked_at' => now()]);
    }

    /**
     * @return array{0: string, 1: string}|null
     */
    private function parse(?string $token): ?array
    {
        if (! is_string($token) || preg_match('/\A([0-9a-f-]{36})\.([a-f0-9]{64})\z/i', $token, $matches) !== 1) {
            return null;
        }

        return [$matches[1], $matches[2]];
    }

    private function nextExpiry(bool $remember, CarbonInterface $absoluteExpiresAt, ?CarbonInterface $now = null): CarbonInterface
    {
        $now ??= now();
        $idleTtl = (int) config($remember ? 'auth.refresh.remember_ttl' : 'auth.refresh.session_ttl');
        $idleExpiresAt = $now->copy()->addMinutes($idleTtl);

        return $idleExpiresAt->lessThan($absoluteExpiresAt) ? $idleExpiresAt : $absoluteExpiresAt->copy();
    }
}
