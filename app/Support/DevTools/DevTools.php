<?php

namespace App\Support\DevTools;

use App\Models\User;
use Illuminate\Support\Str;

/**
 * Single source of truth for whether the Dev-only testing tools exist.
 *
 * Two independent switches must both allow it: DEV_TOOLS_ENABLED=true, and an
 * APP_ENV other than production. Production therefore never registers the
 * routes or serves them, whatever its env flags say.
 */
class DevTools
{
    public const SESSION_UNLOCKED = 'dev_tools.unlocked';

    public const SESSION_OPERATOR = 'dev_tools.operator_user_id';

    public static function enabled(): bool
    {
        if (app()->environment('production')) {
            return false;
        }

        return (bool) config('dev_tools.enabled', false);
    }

    public static function emailDomain(): string
    {
        return (string) config('dev_tools.email_domain', 'test.pillarbois.invalid');
    }

    public static function isTestUser(?User $user): bool
    {
        if ($user === null) {
            return false;
        }

        return Str::endsWith(strtolower((string) $user->email), '@'.strtolower(self::emailDomain()));
    }

    public static function tokenMatches(?string $candidate): bool
    {
        $token = (string) config('dev_tools.token', '');

        return $token !== '' && $candidate !== null && hash_equals($token, $candidate);
    }
}
