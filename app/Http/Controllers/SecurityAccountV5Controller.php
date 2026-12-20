<?php

namespace App\Http\Controllers;

use App\Models\IntegrationConfig;
use App\Models\UserSecuritySession;
use App\Services\ActivityNotificationService;
use App\Services\ApiCredentialLifecycleService;
use App\Services\NotificationDispatcher;
use App\Services\SessionSecurityService;
use App\Services\TotpService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Schema;
use Illuminate\View\View;

class SecurityAccountV5Controller extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user()->load('tenant');
        $currentHash = SessionSecurityService::hashSessionId($request->session()->getId());
        $sessions = Schema::hasTable('user_security_sessions')
            ? UserSecuritySession::query()->where('user_id', $user->id)->whereNull('revoked_at')->latest('last_active_at')->get()
            : collect();

        $pendingSecret = $request->session()->get('2fa_enrollment_secret');
        $otpAuthUri = $pendingSecret ? TotpService::buildOtpAuthUri($user, $pendingSecret) : null;

        $integrations = ($user->tenant_id && ($user->roleSlug() === 'owner' || $user->hasPermission('settings.manage')))
            ? IntegrationConfig::query()->where('tenant_id', $user->tenant_id)->orderBy('provider')->get()
            : collect();
        $legacyPlaintextCount = ($user->tenant_id && $integrations->isNotEmpty())
            ? ApiCredentialLifecycleService::legacyPlaintextCount((int) $user->tenant_id)
            : 0;

        return view('portals.account.security', [
            'user' => $user,
            'sessions' => $sessions,
            'currentHash' => $currentHash,
            'pendingSecret' => $pendingSecret,
            'otpAuthUri' => $otpAuthUri,
            'integrations' => $integrations,
            'legacyPlaintextCount' => $legacyPlaintextCount,
            'allowLegacyFallback' => ApiCredentialLifecycleService::allowLegacyPlaintextFallback(),
        ]);
    }

    public function showTwoFactorChallenge(Request $request): View|RedirectResponse
    {
        $user = $request->user();
        if (! $user || $user->two_factor_confirmed_at === null || (int) $request->session()->get('2fa_verified_user_id') === (int) $user->id) {
            return redirect($user ? $user->homeUrl() : route('login'));
        }

        return view('auth.two-factor-challenge', ['user' => $user]);
    }

    public function verifyTwoFactorChallenge(Request $request): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user && $user->two_factor_confirmed_at !== null, 403);

        $throttleKey = '2fa-verify:'.$user->id.'|'.$request->ip();
        if (RateLimiter::tooManyAttempts($throttleKey, 5)) {
            $sec = RateLimiter::availableIn($throttleKey);

            return back()->withErrors(['code' => "Terlalu banyak percobaan 2FA. Coba lagi dalam {$sec} detik."]);
        }

        $validated = $request->validate([
            'code' => ['nullable', 'string', 'max:20'],
            'recovery_code' => ['nullable', 'string', 'max:32'],
        ]);

        $passed = false;
        if (! empty($validated['code'])) {
            $secret = TotpService::decryptUserSecret($user);
            if ($secret && TotpService::verifyCode($user, $secret, (string) $validated['code'])) {
                $passed = true;
            }
        } elseif (! empty($validated['recovery_code'])) {
            if (TotpService::consumeRecoveryCode($user, (string) $validated['recovery_code'])) {
                $passed = true;
                ActivityNotificationService::audit($user, 'security.2fa_recovery_used', $user->name, 'Login menggunakan kode pemulihan 2FA sekali pakai');
            }
        }

        if (! $passed) {
            RateLimiter::hit($throttleKey, 60);

            return back()->withErrors(['code' => 'Kode autentikasi atau kode pemulihan tidak valid.']);
        }

        RateLimiter::clear($throttleKey);
        $request->session()->regenerate();
        $request->session()->put('2fa_verified_user_id', $user->id);
        SessionSecurityService::recordCurrentSession($user, $request);

        return redirect()->intended($user->homeUrl());
    }

    public function beginTwoFactorEnrollment(Request $request): RedirectResponse
    {
        $user = $request->user();
        $request->validate(['current_password' => ['required', 'string']]);
        if (! Hash::check((string) $request->input('current_password'), (string) $user->password)) {
            return back()->withErrors(['current_password' => 'Kata sandi saat ini tidak sesuai.']);
        }

        $secret = TotpService::generateSecret();
        $request->session()->put('2fa_enrollment_secret', $secret);

        return back()->with('success', 'Setup 2FA dimulai. Masukkan kode 6 digit dari aplikasi Authenticator untuk mengonfirmasi.');
    }

    public function confirmTwoFactorEnrollment(Request $request): RedirectResponse
    {
        $user = $request->user();
        $secret = (string) $request->session()->get('2fa_enrollment_secret', '');
        if ($secret === '') {
            return back()->withErrors(['code' => 'Sesi pendaftaran 2FA tidak ditemukan. Silakan mulai ulang.']);
        }

        $validated = $request->validate(['code' => ['required', 'string', 'size:6']]);
        if (! TotpService::verifyCode($user, $secret, $validated['code'])) {
            return back()->withErrors(['code' => 'Kode TOTP 6 digit tidak sesuai.']);
        }

        $recovery = TotpService::generateRecoveryCodes(8);
        $user->update([
            'two_factor_secret' => Crypt::encryptString($secret),
            'two_factor_recovery_codes' => json_encode($recovery['hashed']),
            'two_factor_confirmed_at' => now(),
        ]);
        $request->session()->forget('2fa_enrollment_secret');
        $request->session()->put('2fa_verified_user_id', $user->id);

        ActivityNotificationService::audit($user, 'security.2fa_enabled', $user->name, 'Autentikasi dua faktor (TOTP) diaktifkan');
        NotificationDispatcher::dispatchAfterCommit($user, '2FA Diaktifkan', 'Autentikasi dua faktor (TOTP) berhasil diaktifkan pada akun Anda.', 'security', '/account/security', ['priority' => 'important', 'event_type' => 'security.2fa_enabled']);

        return back()
            ->with('success', '2FA berhasil diaktifkan. Simpan kode pemulihan berikut di tempat aman — hanya ditampilkan sekali.')
            ->with('new_recovery_codes', $recovery['plain']);
    }

    public function regenerateRecoveryCodes(Request $request): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user->two_factor_confirmed_at !== null, 403);
        $request->validate(['current_password' => ['required', 'string']]);
        if (! Hash::check((string) $request->input('current_password'), (string) $user->password)) {
            return back()->withErrors(['current_password' => 'Kata sandi tidak sesuai.']);
        }

        $recovery = TotpService::generateRecoveryCodes(8);
        $user->update(['two_factor_recovery_codes' => json_encode($recovery['hashed'])]);
        ActivityNotificationService::audit($user, 'security.2fa_recovery_regenerated', $user->name, 'Kode pemulihan 2FA dibuat ulang');

        return back()->with('success', 'Kode pemulihan baru dibuat.')->with('new_recovery_codes', $recovery['plain']);
    }

    public function disableTwoFactor(Request $request): RedirectResponse
    {
        $user = $request->user();
        $request->validate(['current_password' => ['required', 'string']]);
        if (! Hash::check((string) $request->input('current_password'), (string) $user->password)) {
            return back()->withErrors(['current_password' => 'Kata sandi tidak sesuai.']);
        }

        $user->update([
            'two_factor_secret' => null,
            'two_factor_recovery_codes' => null,
            'two_factor_confirmed_at' => null,
        ]);
        $request->session()->forget('2fa_verified_user_id');
        ActivityNotificationService::audit($user, 'security.2fa_disabled', $user->name, 'Autentikasi dua faktor (TOTP) dinonaktifkan');
        NotificationDispatcher::dispatchAfterCommit($user, '2FA Dinonaktifkan', 'Autentikasi dua faktor pada akun Anda telah dinonaktifkan.', 'security', '/account/security', ['priority' => 'urgent', 'event_type' => 'security.2fa_disabled']);

        return back()->with('success', '2FA berhasil dinonaktifkan.');
    }

    public function revokeSession(Request $request, UserSecuritySession $session): RedirectResponse
    {
        SessionSecurityService::revokeSession($request->user(), $session);

        return back()->with('success', 'Sesi perangkat berhasil dicabut.');
    }

    public function revokeOtherSessions(Request $request): RedirectResponse
    {
        $user = $request->user();
        $request->validate(['current_password' => ['required', 'string']]);
        if (! Hash::check((string) $request->input('current_password'), (string) $user->password)) {
            return back()->withErrors(['current_password' => 'Kata sandi tidak sesuai untuk mencabut sesi lain.']);
        }

        $count = SessionSecurityService::revokeOtherSessions($user, $request->session()->getId());

        return back()->with('success', "Berhasil mencabut {$count} sesi aktif lainnya.");
    }

    public function rotateIntegrationKey(Request $request, IntegrationConfig $config): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user->roleSlug() === 'owner' || $user->hasPermission('settings.manage'), 403);
        $expiresInDays = $request->filled('expires_in_days') ? (int) $request->input('expires_in_days') : null;
        $plainKey = ApiCredentialLifecycleService::rotate($user, $config, $expiresInDays);

        return back()
            ->with('success', "API Key integrasi {$config->provider} berhasil dirotasi. Simpan kunci berikut — hanya ditampilkan sekali.")
            ->with('new_integration_api_key', $plainKey);
    }

    public function revokeIntegrationKey(Request $request, IntegrationConfig $config): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user->roleSlug() === 'owner' || $user->hasPermission('settings.manage'), 403);
        ApiCredentialLifecycleService::revoke($user, $config);

        return back()->with('success', "API Key integrasi {$config->provider} telah dicabut.");
    }
}
