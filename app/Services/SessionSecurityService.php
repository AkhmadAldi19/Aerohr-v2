<?php

namespace App\Services;

use App\Models\User;
use App\Models\UserSecuritySession;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;

/**
 * Session & Device Security Management Service (Checkpoints 5.19 & 5.21).
 * Never exposes raw session tokens; stores only SHA-256 session hashes and approximate UA/IP labels.
 */
class SessionSecurityService
{
    public static function hashSessionId(string $sessionId): string
    {
        return hash('sha256', $sessionId);
    }

    public static function recordCurrentSession(User $user, Request $request): ?UserSecuritySession
    {
        if (! Schema::hasTable('user_security_sessions')) {
            return null;
        }

        $sid = $request->session()->getId();
        if ($sid === '') {
            return null;
        }

        return UserSecuritySession::query()->updateOrCreate(
            ['session_id_hash' => self::hashSessionId($sid)],
            [
                'tenant_id' => $user->tenant_id,
                'user_id' => $user->id,
                'device_summary' => self::summarizeUserAgent((string) $request->userAgent()),
                'ip_address' => mb_substr((string) $request->ip(), 0, 45),
                'last_active_at' => now(),
                'revoked_at' => null,
            ]
        );
    }

    public static function isCurrentSessionRevoked(User $user, Request $request): bool
    {
        if (! Schema::hasTable('user_security_sessions')) {
            return false;
        }
        $sid = $request->session()->getId();
        if ($sid === '') {
            return false;
        }

        return UserSecuritySession::query()
            ->where('user_id', $user->id)
            ->where('session_id_hash', self::hashSessionId($sid))
            ->whereNotNull('revoked_at')
            ->exists();
    }

    public static function revokeSession(User $actor, UserSecuritySession $target): void
    {
        if ((int) $target->user_id !== (int) $actor->id) {
            abort(403, 'Anda tidak berwenang mencabut sesi milik pengguna lain.');
        }

        $target->update(['revoked_at' => now()]);
        ActivityNotificationService::audit($actor, 'security.session_revoked', $target->device_summary ?? 'Session', 'Sesi perangkat dicabut oleh pengguna', 'UserSecuritySession', $target->id);
    }

    public static function revokeOtherSessions(User $actor, string $currentSessionId): int
    {
        if (! Schema::hasTable('user_security_sessions')) {
            return 0;
        }
        $currentHash = self::hashSessionId($currentSessionId);
        $count = UserSecuritySession::query()
            ->where('user_id', $actor->id)
            ->where('session_id_hash', '!=', $currentHash)
            ->whereNull('revoked_at')
            ->update(['revoked_at' => now()]);

        ActivityNotificationService::audit($actor, 'security.other_sessions_revoked', $actor->name, "Mencabut {$count} sesi lain yang aktif");
        NotificationDispatcher::dispatchAfterCommit($actor, 'Sesi Lain Dicabut', "Sebanyak {$count} sesi aktif pada perangkat lain telah dicabut.", 'security', '/account/security', ['priority' => 'important', 'event_type' => 'security.sessions_revoked']);

        return $count;
    }

    public static function revokeAllSessionsForUser(User $target): int
    {
        if (! Schema::hasTable('user_security_sessions')) {
            return 0;
        }

        return UserSecuritySession::query()
            ->where('user_id', $target->id)
            ->whereNull('revoked_at')
            ->update(['revoked_at' => now()]);
    }

    public static function summarizeUserAgent(string $ua): string
    {
        $browser = match (true) {
            str_contains($ua, 'Edg') => 'Microsoft Edge',
            str_contains($ua, 'Chrome') => 'Google Chrome',
            str_contains($ua, 'Firefox') => 'Mozilla Firefox',
            str_contains($ua, 'Safari') => 'Safari',
            default => 'Web Client',
        };
        $os = match (true) {
            str_contains($ua, 'Windows') => 'Windows',
            str_contains($ua, 'Android') => 'Android',
            str_contains($ua, 'iPhone') || str_contains($ua, 'iPad') => 'iOS',
            str_contains($ua, 'Mac OS') => 'macOS',
            str_contains($ua, 'Linux') => 'Linux',
            default => 'Unknown OS',
        };

        return "{$browser} ({$os}) — Perkiraan";
    }
}
