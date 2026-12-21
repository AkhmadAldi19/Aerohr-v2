<?php

namespace App\Http\Controllers;

use App\Models\EmployeeIdentityCard;
use App\Models\User;
use App\Services\ActivityNotificationService;
use App\Services\EmployeeIdentityCardService;
use App\Services\EmployeePhotoService;
use App\Support\AccessScope;
use App\Support\LocalQrGenerator;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use RuntimeException;

/**
 * Employee Official Photograph, Digital Identity Card, CR80 Print-Ready & Public QR Verification Controller (7H.2–7H.5).
 */
class EmployeeIdentityController extends Controller
{
    public function uploadPhoto(Request $request, User $member): RedirectResponse
    {
        $actor = $request->user();
        $isSelf = $actor->id === $member->id;
        $canManage = $actor->roleSlug() === 'owner' || $actor->hasAnyPermission(['employees.create_edit', 'employees.manage']);

        abort_unless($isSelf || ($canManage && AccessScope::canAccessUser($actor, $member)), 403);
        abort_unless((int) $actor->tenant_id === (int) $member->tenant_id, 403);

        $request->validate([
            'photo' => ['required', 'file', 'max:'.max(256, (int) config('aerohr.limits.max_photo_kb', 2048))],
        ]);

        try {
            $res = EmployeePhotoService::storeOfficialPhoto($actor, $member, $request->file('photo'), $isSelf && ! $canManage);

            return back()->with('success', $res['status'] === 'pending_approval'
                ? 'Foto resmi berhasil diunggah dan menunggu persetujuan HR.'
                : 'Foto resmi karyawan berhasil diperbarui.');
        } catch (RuntimeException $e) {
            return back()->withErrors(['photo' => $e->getMessage()]);
        }
    }

    public function approvePhoto(Request $request, User $member): RedirectResponse
    {
        $actor = $request->user();
        abort_unless(
            ($actor->roleSlug() === 'owner' || $actor->hasAnyPermission(['employees.create_edit', 'employees.manage']))
            && AccessScope::canAccessUser($actor, $member),
            403
        );

        $member->forceFill(['official_photo_status' => 'approved'])->save();
        ActivityNotificationService::audit($actor, 'employee.photo_approved', $member->name, "Foto resmi {$member->name} disetujui.", User::class, $member->id);

        return back()->with('success', "Foto resmi {$member->name} telah disetujui.");
    }

    public function removePhoto(Request $request, User $member): RedirectResponse
    {
        $actor = $request->user();
        abort_unless(
            ($actor->roleSlug() === 'owner' || $actor->hasAnyPermission(['employees.create_edit', 'employees.manage']))
            && AccessScope::canAccessUser($actor, $member),
            403
        );
        abort_unless((int) $actor->tenant_id === (int) $member->tenant_id, 403);

        EmployeePhotoService::removeOfficialPhoto($actor, $member);

        return back()->with('success', "Foto resmi {$member->name} telah dihapus.");
    }

    /**
     * Serve private employee photo or thumbnail only to authorized same-tenant actors (NEVER Superadmin unrestricted).
     */
    public function servePhoto(Request $request, User $member, string $variant = 'thumb'): Response
    {
        $actor = $request->user();
        abort_unless($actor->account_type === 'company' && (int) $actor->tenant_id === (int) $member->tenant_id, 403);
        abort_unless($actor->id === $member->id || AccessScope::canAccessUser($actor, $member), 403);

        $path = $variant === 'full' ? $member->official_photo_path : ($member->official_photo_thumb_path ?: $member->official_photo_path);
        abort_unless($path && Storage::disk('local')->exists($path), 404);

        return response(Storage::disk('local')->get($path), 200, [
            'Content-Type' => 'image/jpeg',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function issueCard(Request $request, User $member): RedirectResponse
    {
        $actor = $request->user();
        abort_unless(
            ($actor->roleSlug() === 'owner' || $actor->hasAnyPermission(['employees.create_edit', 'employees.manage']))
            && AccessScope::canAccessUser($actor, $member),
            403
        );

        $validated = $request->validate([
            'expires_at' => ['nullable', 'date', 'after:today'],
            'layout' => ['nullable', 'in:landscape,portrait'],
        ]);

        try {
            $res = EmployeeIdentityCardService::issueCard(
                $actor,
                $member,
                ! empty($validated['expires_at']) ? \Illuminate\Support\Carbon::parse($validated['expires_at']) : null,
                ['layout' => $validated['layout'] ?? 'landscape']
            );

            return back()
                ->with('success', "Kartu identitas digital {$res['card']->card_number} berhasil diterbitkan.")
                ->with('issued_card_plain_token', $res['plain_token']);
        } catch (RuntimeException $e) {
            return back()->withErrors(['card' => $e->getMessage()]);
        }
    }

    public function revokeCard(Request $request, EmployeeIdentityCard $card): RedirectResponse
    {
        $actor = $request->user();
        abort_unless((int) $actor->tenant_id === (int) $card->tenant_id, 403);
        abort_unless($actor->roleSlug() === 'owner' || $actor->hasAnyPermission(['employees.create_edit', 'employees.manage']), 403);

        $reason = trim((string) $request->input('reason', 'Dicabut oleh HR'));
        EmployeeIdentityCardService::revokeCard($actor, $card, $reason ?: 'Dicabut oleh HR');

        return back()->with('success', "Kartu {$card->card_number} telah dicabut.");
    }

    public function printCard(Request $request, User $member): View
    {
        $actor = $request->user();
        abort_unless((int) $actor->tenant_id === (int) $member->tenant_id, 403);
        abort_unless($actor->id === $member->id || AccessScope::canAccessUser($actor, $member), 403);

        $card = EmployeeIdentityCard::query()
            ->where('tenant_id', $member->tenant_id)
            ->where('user_id', $member->id)
            ->where('status', 'active')
            ->latest('id')
            ->first();

        $branding = EmployeeIdentityCardService::brandingForTenant((int) $member->tenant_id);
        $plainToken = (string) ($request->session()->get('issued_card_plain_token') ?: ($card?->card_number ?? 'UNISSUED'));
        $verifyUrl = route('public.verify-id', ['token' => $plainToken]);
        $qrSvg = LocalQrGenerator::svg($verifyUrl, 132);

        return view('portals.identity.print-card', [
            'member' => $member->load(['tenant', 'department']),
            'card' => $card,
            'branding' => $branding,
            'qrSvg' => $qrSvg,
            'verifyUrl' => $verifyUrl,
        ]);
    }

    public function myCard(Request $request): View
    {
        return $this->printCard($request, $request->user());
    }

    /**
     * Public QR Identity Verification (Minimum Disclosure by default, no-store, no-referrer, noindex, NEVER creates attendance).
     */
    public function publicVerify(string $token): Response
    {
        $payload = EmployeeIdentityCardService::publicVerificationPayload($token);

        return response()
            ->view('portals.identity.public-verify', ['verification' => $payload])
            ->header('Cache-Control', 'no-store, no-cache, must-revalidate, private')
            ->header('Referrer-Policy', 'no-referrer')
            ->header('X-Robots-Tag', 'noindex, nofollow');
    }

    /**
     * Authorized Identity Verification for same-tenant HR/Owner/Manager/Supervisor personnel (Checkpoint 7H-H.03).
     * Never accessible by cross-tenant users or unrestricted Superadmin.
     */
    public function authorizedVerify(Request $request, string $token): Response
    {
        $actor = $request->user();
        abort_unless($actor->account_type === 'company', 403);
        abort_unless(
            $actor->roleSlug() === 'owner'
            || $actor->hasAnyPermission(['employees.view', 'employees.manage', 'attendance.view_all', 'attendance.manage']),
            403
        );

        $card = EmployeeIdentityCardService::resolveByPlainToken($token);
        if (! $card || (int) $card->tenant_id !== (int) $actor->tenant_id || ! $card->employee) {
            abort(404, 'Kartu identitas tidak ditemukan pada perusahaan Anda.');
        }

        ActivityNotificationService::audit(
            $actor,
            'identity_card.authorized_verify',
            $card->card_number,
            "Verifikasi identitas terotorisasi untuk kartu {$card->card_number}.",
            EmployeeIdentityCard::class,
            $card->id
        );

        return response()
            ->view('portals.identity.public-verify', [
                'verification' => [
                    'valid' => $card->isUsable() && $card->employee->is_active,
                    'status' => $card->status,
                    'company_name' => $card->employee->tenant?->name,
                    'card_number' => $card->card_number,
                    'issued_at' => $card->issued_at?->toDateString(),
                    'expires_at' => $card->expires_at?->toDateString(),
                    'employee_name' => $card->employee->name,
                    'employee_code' => $card->employee->employee_code,
                    'position_title' => $card->employee->position_title,
                    'department_name' => $card->employee->department?->name,
                    'authorized_mode' => true,
                    'employee_id' => $card->employee->id,
                    'has_photo' => ! empty($card->employee->official_photo_path),
                ],
            ])
            ->header('Cache-Control', 'no-store, private')
            ->header('Referrer-Policy', 'no-referrer');
    }
}
