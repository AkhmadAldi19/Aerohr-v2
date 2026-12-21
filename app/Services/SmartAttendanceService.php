<?php

namespace App\Services;

use App\Models\AttendanceDevice;
use App\Models\AttendanceLog;
use App\Models\OfficeLocation;
use App\Models\PendingAttendanceVerification;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Smart Attendance, Device Management & Atomic Two-Step Verification Engine (Checkpoints 7H.8–7H.14).
 * Uses HMAC-SHA256 device secrets, server-authoritative scan timestamps, atomic CAS completion,
 * geofence distance validation, and canonical AttendanceLog integration.
 */
class SmartAttendanceService
{
    public static function hashDeviceSecret(string $plainSecret): string
    {
        return hash_hmac('sha256', trim($plainSecret), (string) config('app.key'));
    }

    /**
     * Enroll a new tenant-bound kiosk/scanner device. Returns one-time plaintext secret.
     *
     * @return array{device: AttendanceDevice, plain_secret: string}
     */
    public static function enrollDevice(User $actor, string $name, ?string $locationName = null, ?int $officeLocationId = null, array $allowedMethods = ['two_step_qr_selfie_gps', 'two_step_qr_selfie', 'qr_kiosk_selfie', 'qr_card_only']): array
    {
        $plainSecret = 'AERODEV-'.bin2hex(random_bytes(24));
        $deviceCode = 'DEV-'.$actor->tenant_id.'-'.strtoupper(Str::random(6));

        $device = AttendanceDevice::query()->create([
            'tenant_id' => $actor->tenant_id,
            'office_location_id' => $officeLocationId,
            'device_code' => $deviceCode,
            'name' => mb_substr($name, 0, 120),
            'location_name' => $locationName ? mb_substr($locationName, 0, 120) : null,
            'secret_hash' => self::hashDeviceSecret($plainSecret),
            'secret_prefix' => substr($plainSecret, 0, 14),
            'allowed_methods' => $allowedMethods,
            'allowed_actions' => ['check_in', 'check_out'],
            'is_active' => true,
            'enrolled_at' => now(),
            'created_by' => $actor->id,
        ]);

        ActivityNotificationService::audit(
            $actor,
            'attendance_device.enrolled',
            $device->device_code,
            "Perangkat absensi {$device->name} ({$device->device_code}) didaftarkan.",
            AttendanceDevice::class,
            $device->id,
            ['device_code' => $device->device_code]
        );

        return ['device' => $device, 'plain_secret' => $plainSecret];
    }

    /**
     * Rotate device secret (invalidates previous secret immediately).
     *
     * @return array{device: AttendanceDevice, plain_secret: string}
     */
    public static function rotateDeviceSecret(User $actor, AttendanceDevice $device): array
    {
        $plainSecret = 'AERODEV-'.bin2hex(random_bytes(24));
        $device->forceFill([
            'secret_hash' => self::hashDeviceSecret($plainSecret),
            'secret_prefix' => substr($plainSecret, 0, 14),
            'rotated_at' => now(),
        ])->save();

        ActivityNotificationService::audit(
            $actor,
            'attendance_device.rotated',
            $device->device_code,
            "Kredensial perangkat {$device->device_code} dirotasi.",
            AttendanceDevice::class,
            $device->id,
            ['device_code' => $device->device_code]
        );

        return ['device' => $device->fresh(), 'plain_secret' => $plainSecret];
    }

    public static function revokeDevice(User $actor, AttendanceDevice $device): AttendanceDevice
    {
        $device->forceFill([
            'is_active' => false,
            'revoked_at' => now(),
        ])->save();

        ActivityNotificationService::audit(
            $actor,
            'attendance_device.revoked',
            $device->device_code,
            "Perangkat absensi {$device->device_code} dicabut.",
            AttendanceDevice::class,
            $device->id,
            ['device_code' => $device->device_code]
        );

        return $device->fresh();
    }

    /**
     * Authenticate a registered kiosk device using device_code + device secret (constant-time hash check).
     */
    public static function authenticateDevice(string $deviceCode, string $plainSecret): ?AttendanceDevice
    {
        if (trim($deviceCode) === '' || trim($plainSecret) === '') {
            return null;
        }

        $device = AttendanceDevice::withoutTenantScope()
            ->with('officeLocation')
            ->where('device_code', trim($deviceCode))
            ->first();

        if (! $device || ! $device->isUsable()) {
            return null;
        }

        if (! hash_equals($device->secret_hash, self::hashDeviceSecret($plainSecret))) {
            return null;
        }

        $device->forceFill(['last_seen_at' => now()])->save();

        return $device;
    }

    /**
     * Handle a QR scan at an authorized company kiosk/scanner.
     * Supports qr_card_only (immediate) and two_step_qr_selfie_gps (atomic pending verification + notification).
     *
     * @return array<string, mixed>
     */
    public static function handleKioskScan(AttendanceDevice $device, string $plainQrToken, string $requestedMethod = 'two_step_qr_selfie_gps', ?string $explicitAction = null): array
    {
        $card = EmployeeIdentityCardService::resolveByPlainToken($plainQrToken);
        if (! $card || ! $card->employee || ! $card->employee->tenant) {
            throw new RuntimeException('Kartu QR tidak dikenal.');
        }

        $employee = $card->employee;
        $tenant = $employee->tenant;

        // Strict tenant & status checks
        if ((int) $card->tenant_id !== (int) $device->tenant_id) {
            throw new RuntimeException('Kartu tidak terdaftar pada perusahaan perangkat ini.');
        }
        if (! $tenant->is_active) {
            throw new RuntimeException('Tenant perusahaan sedang disuspend.');
        }
        if (! $employee->is_active) {
            throw new RuntimeException('Akun karyawan tidak aktif.');
        }
        if (! $card->isUsable()) {
            throw new RuntimeException('Kartu identitas tidak aktif, dicabut, atau kedaluwarsa.');
        }

        $allowedOnDevice = $device->allowed_methods ?? [];
        if (! in_array($requestedMethod, $allowedOnDevice, true)) {
            throw new RuntimeException("Metode {$requestedMethod} tidak diizinkan pada perangkat ini.");
        }

        $policy = AttendancePolicyResolver::resolveForEmployee($employee);
        if (! AttendancePolicyResolver::isMethodPermitted($policy, $requestedMethod)) {
            throw new RuntimeException("Metode {$requestedMethod} tidak diizinkan oleh kebijakan absensi karyawan ini.");
        }

        // Determine check_in vs check_out from existing canonical attendance state (not scan count!)
        $today = now($tenant->timezone ?: 'Asia/Jakarta')->toDateString();
        $existingLog = AttendanceLog::withoutTenantScope()
            ->where('tenant_id', $tenant->id)
            ->where('user_id', $employee->id)
            ->whereDate('attendance_date', $today)
            ->first();

        $action = $explicitAction;
        if (! in_array($action, ['check_in', 'check_out'], true)) {
            if (! $existingLog || ! $existingLog->clock_in_at) {
                $action = 'check_in';
            } elseif (! $existingLog->clock_out_at) {
                $action = 'check_out';
            } else {
                throw new RuntimeException('Absensi masuk dan pulang hari ini sudah lengkap.');
            }
        }

        // Method 3: QR Card Only (immediate canonical attendance — bounded transient-lock retry)
        if ($requestedMethod === 'qr_card_only') {
            $now = now();
            $log = self::runWithTransientLockRetry(function () use ($employee, $card, $device, $action, $now): AttendanceLog {
                return DB::transaction(function () use ($employee, $card, $device, $action, $now): AttendanceLog {
                    if (! $device->fresh()?->isUsable() || ! $card->fresh()?->isUsable() || ! $employee->fresh()?->is_active) {
                        throw new RuntimeException('Status perangkat, kartu, atau karyawan berubah menjadi tidak aktif.');
                    }

                    return self::recordCanonicalAttendance(
                        $employee,
                        $action,
                        'qr_card_only',
                        $now,
                        $now,
                        $now,
                        $device->id,
                        $device->office_location_id,
                        null,
                        null,
                        null,
                        null,
                        null,
                        null
                    );
                });
            });

            return [
                'mode' => 'completed',
                'action' => $action,
                'employee_name' => $employee->name,
                'attendance_log_id' => $log->id,
                'message' => "Absensi {$action} berhasil dicatat (QR Only).",
            ];
        }

        // Method 4: QR + Selfie Kiosk (device-bound single-use 2-minute selfie challenge — bounded transient-lock retry)
        if ($requestedMethod === 'qr_kiosk_selfie') {
            $now = now();
            $plainChallenge = 'AEROKS-'.bin2hex(random_bytes(24));
            $verification = self::runWithTransientLockRetry(function () use ($tenant, $employee, $card, $device, $plainChallenge, $action, $now, $policy): PendingAttendanceVerification {
                return DB::transaction(function () use ($tenant, $employee, $card, $device, $plainChallenge, $action, $now, $policy): PendingAttendanceVerification {
                    if (! $device->fresh()?->isUsable() || ! $card->fresh()?->isUsable() || ! $employee->fresh()?->is_active) {
                        throw new RuntimeException('Status perangkat, kartu, atau karyawan berubah menjadi tidak aktif.');
                    }

                    return PendingAttendanceVerification::query()->create([
                        'tenant_id' => $tenant->id,
                        'user_id' => $employee->id,
                        'employee_identity_card_id' => $card->id,
                        'attendance_device_id' => $device->id,
                        'token_hash' => hash_hmac('sha256', $plainChallenge, (string) config('app.key')),
                        'action' => $action,
                        'method' => 'qr_kiosk_selfie',
                        'status' => 'pending',
                        'scanned_at' => $now,
                        'expires_at' => $now->copy()->addMinutes(2),
                        'policy_snapshot' => $policy,
                    ]);
                });
            });

            return [
                'mode' => 'kiosk_selfie',
                'verification_id' => $verification->id,
                'kiosk_challenge_token' => $plainChallenge,
                'action' => $action,
                'employee_name' => $employee->name,
                'expires_at' => $verification->expires_at->toIso8601String(),
                'message' => 'Kartu valid. Silakan ambil selfie pada kamera kiosk untuk menyelesaikan absensi.',
            ];
        }

        // Method 5: Two-Step QR + Personal Selfie (+ GPS) — bounded transient-lock retry + short transaction + after-commit notification
        $timeoutMin = (int) ($policy['verification_timeout_min'] ?? 5);
        $now = now();

        $txResult = self::runWithTransientLockRetry(function () use ($tenant, $employee, $card, $device, $action, $requestedMethod, $policy, $timeoutMin, $now): array {
            return DB::transaction(function () use ($tenant, $employee, $card, $device, $action, $requestedMethod, $policy, $timeoutMin, $now): array {
                // Revalidate active status inside each retry attempt (no stale authorization)
                if (! $device->fresh()?->isUsable() || ! $card->fresh()?->isUsable() || ! $employee->fresh()?->is_active) {
                    throw new RuntimeException('Status perangkat, kartu, atau karyawan berubah menjadi tidak aktif.');
                }

                $existingPending = PendingAttendanceVerification::withoutTenantScope()
                    ->where('tenant_id', $tenant->id)
                    ->where('user_id', $employee->id)
                    ->where('action', $action)
                    ->where('status', 'pending')
                    ->where('expires_at', '>', $now)
                    ->latest('id')
                    ->first();

                if ($existingPending) {
                    return ['reused' => true, 'verification' => $existingPending];
                }

                $plainTxToken = 'AEROTX-'.bin2hex(random_bytes(24));
                $verification = PendingAttendanceVerification::query()->create([
                    'tenant_id' => $tenant->id,
                    'user_id' => $employee->id,
                    'employee_identity_card_id' => $card->id,
                    'attendance_device_id' => $device->id,
                    'token_hash' => hash_hmac('sha256', $plainTxToken, (string) config('app.key')),
                    'action' => $action,
                    'method' => $requestedMethod,
                    'status' => 'pending',
                    'scanned_at' => $now,
                    'expires_at' => $now->copy()->addMinutes($timeoutMin),
                    'policy_snapshot' => $policy,
                ]);

                return ['reused' => false, 'verification' => $verification];
            });
        });

        /** @var PendingAttendanceVerification $verification */
        $verification = $txResult['verification'];
        if ($txResult['reused']) {
            // Idempotent recovery: NEVER extend expiry window and NEVER spam duplicate notifications!
            return [
                'mode' => 'pending',
                'reused' => true,
                'verification_id' => $verification->id,
                'action' => $verification->action,
                'employee_name' => $employee->name,
                'scanned_at' => $verification->scanned_at->toIso8601String(),
                'expires_at' => $verification->expires_at->toIso8601String(),
                'message' => 'Verifikasi tertunda sudah aktif. Silakan lanjutkan selfie & GPS di HP Anda.',
            ];
        }

        // Post-commit durable in-app notification (failure here never corrupts pending transaction state)
        try {
            ActivityNotificationService::notify(
                $employee,
                'Lanjutkan Verifikasi Absensi',
                "Kartu Anda dipindai pada {$device->name}. Selesaikan verifikasi dalam {$timeoutMin} menit.",
                'attendance',
                "/ess/attendance-verify/{$verification->id}",
                ['event_type' => 'attendance.two_step_pending', 'priority' => 'high']
            );
        } catch (\Throwable) {
            // Employee can still complete verification from ESS dashboard fallback
        }

        return [
            'mode' => 'pending',
            'reused' => false,
            'verification_id' => $verification->id,
            'action' => $action,
            'employee_name' => $employee->name,
            'scanned_at' => $verification->scanned_at->toIso8601String(),
            'expires_at' => $verification->expires_at->toIso8601String(),
            'message' => "Scan diterima. Silakan tinggalkan antrean & selesaikan selfie + GPS di HP dalam {$timeoutMin} menit.",
        ];
    }

    /**
     * Atomically complete a pending Two-Step Attendance verification from the employee's authenticated smartphone.
     */
    public static function completePendingVerification(
        User $employee,
        PendingAttendanceVerification $verification,
        string $selfieBinary,
        ?float $lat = null,
        ?float $lng = null,
        ?int $gpsAccuracyMeters = null
    ): AttendanceLog {
        // Strict employee, tenant, status, and card checks
        if ((int) $verification->user_id !== (int) $employee->id || (int) $verification->tenant_id !== (int) $employee->tenant_id) {
            throw new RuntimeException('Transaksi verifikasi bukan milik akun Anda.');
        }
        if (! $employee->is_active || ! $employee->tenant?->is_active) {
            throw new RuntimeException('Akun karyawan atau perusahaan tidak aktif.');
        }
        if ($verification->card && ! $verification->card->isUsable()) {
            throw new RuntimeException('Kartu identitas telah dicabut sebelum verifikasi selesai.');
        }
        if ($verification->device && ! $verification->device->isUsable()) {
            throw new RuntimeException('Perangkat scanner telah dicabut sebelum verifikasi selesai.');
        }
        if ($verification->status !== 'pending') {
            throw new RuntimeException("Transaksi verifikasi sudah berstatus {$verification->status}.");
        }
        if ($verification->isExpired()) {
            $verification->forceFill(['status' => 'expired', 'validation_outcome' => 'expired'])->save();
            throw new RuntimeException('Batas waktu verifikasi absensi telah habis. Silakan pindai ulang.');
        }

        $requiresGps = $verification->method === 'two_step_qr_selfie_gps';
        $policy = $verification->policy_snapshot ?? AttendancePolicyResolver::resolveForEmployee($employee);
        $officeLoc = $verification->device?->officeLocation
            ?? OfficeLocation::query()->where('tenant_id', $employee->tenant_id)->first();
        $distanceM = null;

        if ($requiresGps) {
            if ($lat === null || $lng === null || $gpsAccuracyMeters === null) {
                throw new RuntimeException('Lokasi GPS wajib disertakan untuk metode verifikasi ini.');
            }
            if ($lat < -90 || $lat > 90 || $lng < -180 || $lng > 180) {
                throw new RuntimeException('Koordinat GPS tidak valid.');
            }

            $maxAccuracy = (int) ($policy['max_gps_accuracy_m'] ?? 100);
            if ($gpsAccuracyMeters <= 0 || $gpsAccuracyMeters > $maxAccuracy) {
                throw new RuntimeException("Akurasi GPS terlalu rendah ({$gpsAccuracyMeters}m; maksimum {$maxAccuracy}m).");
            }

            if ($officeLoc && $officeLoc->latitude !== null && $officeLoc->longitude !== null) {
                $distanceM = (int) round(self::haversineMeters($lat, $lng, (float) $officeLoc->latitude, (float) $officeLoc->longitude));
                $allowedRadius = (int) ($officeLoc->radius_meters ?: ($policy['geofence_radius_m'] ?? 150));
                if ($distanceM > $allowedRadius) {
                    $verification->forceFill([
                        'status' => 'rejected',
                        'gps_lat' => $lat,
                        'gps_lng' => $lng,
                        'gps_accuracy_m' => $gpsAccuracyMeters,
                        'distance_m' => $distanceM,
                        'validation_outcome' => 'out_of_geofence',
                        'rejection_reason' => "Lokasi di luar radius kantor ({$distanceM}m > {$allowedRadius}m).",
                    ])->save();
                    throw new RuntimeException("Anda berada di luar radius lokasi kerja ({$distanceM}m > {$allowedRadius}m).");
                }
            }
        }

        // Validate & store selfie privately (strictly separate from official_photo_path)
        $selfiePath = EmployeePhotoService::storeAttendanceSelfie((int) $employee->tenant_id, (int) $employee->id, $selfieBinary);
        $completedAt = now();

        // Atomic Compare-And-Swap transition with bounded transient-lock retry: pending -> completed
        try {
            return self::runWithTransientLockRetry(function () use ($employee, $verification, $selfiePath, $lat, $lng, $gpsAccuracyMeters, $distanceM, $completedAt, $officeLoc): AttendanceLog {
                return DB::transaction(function () use ($employee, $verification, $selfiePath, $lat, $lng, $gpsAccuracyMeters, $distanceM, $completedAt, $officeLoc): AttendanceLog {
                    if ($verification->card && ! $verification->card->fresh()?->isUsable()) {
                        throw new RuntimeException('Kartu identitas telah dicabut sebelum verifikasi selesai.');
                    }
                    if ($verification->device && ! $verification->device->fresh()?->isUsable()) {
                        throw new RuntimeException('Perangkat scanner telah dicabut sebelum verifikasi selesai.');
                    }

                    $affected = PendingAttendanceVerification::withoutTenantScope()
                        ->where('id', $verification->id)
                        ->where('status', 'pending')
                        ->where('expires_at', '>=', $completedAt)
                        ->update([
                            'status' => 'completed',
                            'completed_at' => $completedAt,
                            'selfie_path' => $selfiePath,
                            'gps_lat' => $lat,
                            'gps_lng' => $lng,
                            'gps_accuracy_m' => $gpsAccuracyMeters,
                            'distance_m' => $distanceM,
                            'validation_outcome' => 'verified',
                            'updated_at' => $completedAt,
                        ]);

                    if ($affected !== 1) {
                        throw new RuntimeException('Verifikasi sudah diselesaikan sebelumnya atau telah kedaluwarsa.');
                    }

                    // Effective attendance timestamp follows explicit policy_snapshot (scan_time default vs completion_time)
                    $tsPolicy = (string) (($verification->policy_snapshot['effective_timestamp_policy'] ?? null) ?: 'scan_time');
                    $effectiveAt = $tsPolicy === 'completion_time' ? $completedAt : $verification->scanned_at;

                    $log = self::recordCanonicalAttendance(
                        $employee,
                        $verification->action,
                        $verification->method,
                        $verification->scanned_at,
                        $completedAt,
                        $effectiveAt,
                        $verification->attendance_device_id,
                        $officeLoc?->id,
                        $selfiePath,
                        $lat,
                        $lng,
                        $gpsAccuracyMeters,
                        $distanceM,
                        $verification->id
                    );

                    PendingAttendanceVerification::withoutTenantScope()
                        ->where('id', $verification->id)
                        ->update(['attendance_log_id' => $log->id]);

                    ActivityNotificationService::audit(
                        $employee,
                        'attendance.two_step_completed',
                        $verification->action,
                        "Absensi two-step ({$verification->action}) selesai terverifikasi.",
                        AttendanceLog::class,
                        $log->id,
                        [
                            'verification_id' => $verification->id,
                            'action' => $verification->action,
                            'distance_m' => $distanceM,
                            'gps_accuracy_m' => $gpsAccuracyMeters,
                        ]
                    );

                    return $log;
                });
            });
        } catch (\Throwable $e) {
            if (\Illuminate\Support\Facades\Storage::disk('local')->exists($selfiePath)) {
                \Illuminate\Support\Facades\Storage::disk('local')->delete($selfiePath);
            }
            throw $e;
        }
    }

    private static function recordCanonicalAttendance(
        User $employee,
        string $action,
        string $method,
        \DateTimeInterface $scannedAt,
        \DateTimeInterface $completedAt,
        \DateTimeInterface $effectiveAt,
        ?int $deviceId,
        ?int $officeLocationId,
        ?string $selfiePath,
        ?float $lat,
        ?float $lng,
        ?int $gpsAccuracyM,
        ?int $distanceM,
        ?int $pendingVerificationId
    ): AttendanceLog {
        $tz = $employee->tenant?->timezone ?: 'Asia/Jakarta';
        $attDate = \Illuminate\Support\Carbon::instance($effectiveAt)->setTimezone($tz)->toDateString();

        $log = AttendanceLog::withoutTenantScope()
            ->where('tenant_id', $employee->tenant_id)
            ->where('user_id', $employee->id)
            ->whereDate('attendance_date', $attDate)
            ->first();

        if (! $log) {
            $log = new AttendanceLog([
                'tenant_id' => $employee->tenant_id,
                'user_id' => $employee->id,
                'attendance_date' => $attDate,
            ]);
        }

        if ($action === 'check_in') {
            $log->clock_in_at = $log->clock_in_at ?? $effectiveAt;
            $log->status = $log->status ?: 'Hadir';
        } else {
            $log->clock_out_at = $effectiveAt;
            $log->status = $log->status ?: 'Hadir';
        }

        $log->work_shift_id = $log->work_shift_id ?? $employee->work_shift_id;
        $log->office_location_id = $officeLocationId ?? $log->office_location_id;
        $log->attendance_method = $method;
        $log->attendance_device_id = $deviceId;
        $log->scanned_at = $scannedAt;
        $log->verification_completed_at = $completedAt;
        $log->verification_status = 'verified';
        if ($selfiePath !== null) {
            $log->selfie_path = $selfiePath;
        }
        if ($lat !== null && $lng !== null) {
            $log->lat = $lat;
            $log->lng = $lng;
        }
        if ($gpsAccuracyM !== null) {
            $log->gps_accuracy_m = $gpsAccuracyM;
        }
        if ($distanceM !== null) {
            $log->distance_meters = $distanceM;
        }
        $log->pending_verification_id = $pendingVerificationId;
        $log->save();

        return $log;
    }

    public static function haversineMeters(float $lat1, float $lng1, float $lat2, float $lng2): float
    {
        $earthRadius = 6371000.0;
        $dLat = deg2rad($lat2 - $lat1);
        $dLng = deg2rad($lng2 - $lng1);
        $a = sin($dLat / 2) ** 2 + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLng / 2) ** 2;

        return $earthRadius * 2 * atan2(sqrt($a), sqrt(max(0.0, 1.0 - $a)));
    }

    /**
     * Atomically complete a device-bound QR + Kiosk Selfie challenge (Method 4 — Checkpoint 7H-H2.04).
     */
    public static function completeKioskSelfie(
        AttendanceDevice $device,
        PendingAttendanceVerification $verification,
        string $plainChallengeToken,
        string $selfieBinary
    ): AttendanceLog {
        if ((int) $verification->tenant_id !== (int) $device->tenant_id || (int) $verification->attendance_device_id !== (int) $device->id) {
            throw new RuntimeException('Tantangan selfie kiosk tidak cocok dengan perangkat ini.');
        }
        if ($verification->method !== 'qr_kiosk_selfie') {
            throw new RuntimeException('Transaksi ini bukan metode QR + Selfie Kiosk.');
        }
        if (! hash_equals((string) $verification->token_hash, hash_hmac('sha256', trim($plainChallengeToken), (string) config('app.key')))) {
            throw new RuntimeException('Token tantangan selfie kiosk tidak valid.');
        }
        $employee = $verification->employee;
        if (! $employee || ! $employee->is_active || ! $employee->tenant?->is_active) {
            throw new RuntimeException('Akun karyawan atau perusahaan tidak aktif.');
        }
        if ($verification->card && ! $verification->card->isUsable()) {
            throw new RuntimeException('Kartu identitas telah dicabut.');
        }
        if ($verification->status !== 'pending') {
            throw new RuntimeException("Transaksi verifikasi sudah berstatus {$verification->status}.");
        }
        if ($verification->isExpired()) {
            $verification->forceFill(['status' => 'expired', 'validation_outcome' => 'expired'])->save();
            throw new RuntimeException('Waktu selfie kiosk telah habis. Silakan pindai ulang.');
        }

        $selfiePath = EmployeePhotoService::storeAttendanceSelfie((int) $employee->tenant_id, (int) $employee->id, $selfieBinary);
        $completedAt = now();

        try {
            return self::runWithTransientLockRetry(function () use ($employee, $device, $verification, $selfiePath, $completedAt): AttendanceLog {
                return DB::transaction(function () use ($employee, $device, $verification, $selfiePath, $completedAt): AttendanceLog {
                    if ($verification->card && ! $verification->card->fresh()?->isUsable()) {
                        throw new RuntimeException('Kartu identitas telah dicabut.');
                    }
                    if (! $device->fresh()?->isUsable() || ! $employee->fresh()?->is_active) {
                        throw new RuntimeException('Perangkat atau akun karyawan tidak aktif.');
                    }
                    $affected = PendingAttendanceVerification::withoutTenantScope()
                        ->where('id', $verification->id)
                        ->where('status', 'pending')
                        ->where('expires_at', '>=', $completedAt)
                        ->update([
                            'status' => 'completed',
                            'completed_at' => $completedAt,
                            'selfie_path' => $selfiePath,
                            'validation_outcome' => 'verified',
                            'updated_at' => $completedAt,
                        ]);

                    if ($affected !== 1) {
                        throw new RuntimeException('Selfie kiosk sudah diselesaikan sebelumnya atau kedaluwarsa.');
                    }

                    $tsPolicy = (string) (($verification->policy_snapshot['effective_timestamp_policy'] ?? null) ?: 'scan_time');
                    $effectiveAt = $tsPolicy === 'completion_time' ? $completedAt : $verification->scanned_at;

                    $log = self::recordCanonicalAttendance(
                        $employee,
                        $verification->action,
                        'qr_kiosk_selfie',
                        $verification->scanned_at,
                        $completedAt,
                        $effectiveAt,
                        $device->id,
                        $device->office_location_id,
                        $selfiePath,
                        null,
                        null,
                        null,
                        null,
                        $verification->id
                    );

                    PendingAttendanceVerification::withoutTenantScope()
                        ->where('id', $verification->id)
                        ->update(['attendance_log_id' => $log->id]);

                    ActivityNotificationService::audit(
                        $employee,
                        'attendance.kiosk_selfie_completed',
                        $verification->action,
                        "Absensi QR + Selfie Kiosk ({$verification->action}) selesai pada {$device->device_code}.",
                        AttendanceLog::class,
                        $log->id,
                        ['verification_id' => $verification->id, 'device_code' => $device->device_code]
                    );

                    return $log;
                });
            });
        } catch (\Throwable $e) {
            if (\Illuminate\Support\Facades\Storage::disk('local')->exists($selfiePath)) {
                \Illuminate\Support\Facades\Storage::disk('local')->delete($selfiePath);
            }
            throw $e;
        }
    }

    /**
     * Bounded retry helper strictly for transient database lock/deadlock contention (Checkpoints 7H-H3.01 & 7H-H3.02).
     * NEVER retries validation, authorization, expired tokens, revoked credentials, or permanent DB errors.
     *
     * @template T
     * @param  callable(): T  $operation
     * @return T
     */
    public static function runWithTransientLockRetry(callable $operation, int $maxAttempts = 6, int $baseBackoffMs = 35, int $maxElapsedMs = 3000): mixed
    {
        $attempt = 0;
        $startedAtNs = hrtime(true);
        $isSqlite = false;
        $originalBusyTimeout = null;

        try {
            $conn = DB::connection();
            if ($conn->getDriverName() === 'sqlite') {
                $isSqlite = true;
                $row = $conn->selectOne('PRAGMA busy_timeout');
                $originalBusyTimeout = is_object($row) ? (int) ($row->timeout ?? 0) : 0;
            }
        } catch (\Throwable) {
            $isSqlite = false;
        }

        try {
            while (true) {
                $attempt++;
                if ($isSqlite) {
                    $elapsedSoFarMs = (hrtime(true) - $startedAtNs) / 1e6;
                    $remainingMs = (int) floor($maxElapsedMs - $elapsedSoFarMs);
                    if ($remainingMs <= 0) {
                        throw new RuntimeException('Sistem absensi sedang padat, silakan pindai ulang dalam beberapa detik.', 503);
                    }
                    // Bound SQLite per-attempt lock wait to remaining budget (capped at 500ms/attempt) so wall-clock deadline is honored
                    $attemptWaitMs = max(50, min(500, $remainingMs));
                    DB::connection()->statement("PRAGMA busy_timeout = {$attemptWaitMs}");
                }

                try {
                    return $operation();
                } catch (\Throwable $e) {
                    if (! self::isTransientDatabaseLockException($e)) {
                        throw $e;
                    }
                    $elapsedMs = (hrtime(true) - $startedAtNs) / 1e6;
                    if ($attempt >= $maxAttempts || $elapsedMs >= $maxElapsedMs) {
                        throw new RuntimeException('Sistem absensi sedang padat, silakan pindai ulang dalam beberapa detik.', 503);
                    }
                    // Transaction is already rolled back before sleeping; apply jittered backoff within remaining budget
                    $sleepMs = min((int) max(5, $maxElapsedMs - $elapsedMs), $baseBackoffMs * $attempt + random_int(5, 35));
                    usleep($sleepMs * 1000);
                }
            }
        } finally {
            if ($isSqlite && $originalBusyTimeout !== null) {
                try {
                    DB::connection()->statement("PRAGMA busy_timeout = {$originalBusyTimeout}");
                } catch (\Throwable) {
                    // Best-effort restore on connection teardown
                }
            }
        }
    }

    public static function isTransientDatabaseLockException(\Throwable $e): bool
    {
        $msg = strtolower($e->getMessage());
        $code = (string) $e->getCode();

        return str_contains($msg, 'database is locked')
            || str_contains($msg, 'database table is locked')
            || str_contains($msg, 'database is busy')
            || str_contains($msg, 'deadlock found')
            || str_contains($msg, 'lock wait timeout')
            || $code === '40001'
            || $code === '1213'
            || $code === '1205';
    }
}
