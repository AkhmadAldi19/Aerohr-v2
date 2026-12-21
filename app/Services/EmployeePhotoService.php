<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Secure Official Employee Photo & Attendance Selfie Image Service (Checkpoints 7H.2, 7H.12).
 * Validates magic bytes, MIME, dimensions, re-encodes via GD (stripping EXIF metadata),
 * and stores privately per tenant — NEVER exposes public storage URLs.
 */
class EmployeePhotoService
{
    public const ALLOWED_MIMES = ['image/jpeg', 'image/png', 'image/webp'];

    public const MAX_DIMENSION_PX = 4000;

    /**
     * Validate raw image bytes strictly (rejects SVG, PHP, executables, malformed payloads, oversized files).
     *
     * @return array{mime: string, width: int, height: int}
     */
    public static function validateImagePayload(string $binary, int $maxKb = 2048): array
    {
        if ($binary === '') {
            throw new RuntimeException('File gambar kosong.');
        }
        if (strlen($binary) > ($maxKb * 1024)) {
            throw new RuntimeException("Ukuran gambar melebihi batas {$maxKb} KB.");
        }

        // Explicitly reject SVG / XML / script payloads regardless of extension
        $head = ltrim(substr($binary, 0, 512));
        if (str_starts_with($head, '<svg') || str_starts_with($head, '<?xml') || str_starts_with($head, '<?php') || stripos($head, '<script') !== false) {
            throw new RuntimeException('Format SVG, XML, atau skrip tidak diizinkan untuk foto.');
        }

        // Verify magic bytes (JPEG FF D8 FF, PNG 89 50 4E 47, WebP RIFF....WEBP)
        $isJpeg = substr($binary, 0, 3) === "\xFF\xD8\xFF";
        $isPng = substr($binary, 0, 8) === "\x89PNG\r\n\x1A\n";
        $isWebp = substr($binary, 0, 4) === 'RIFF' && substr($binary, 8, 4) === 'WEBP';
        if (! $isJpeg && ! $isPng && ! $isWebp) {
            throw new RuntimeException('Signature gambar tidak valid. Hanya JPEG, PNG, atau WebP yang diizinkan.');
        }

        $info = @getimagesizefromstring($binary);
        if (! is_array($info) || empty($info['mime']) || ! in_array($info['mime'], self::ALLOWED_MIMES, true)) {
            throw new RuntimeException('File gambar rusak atau MIME tidak didukung.');
        }

        $w = (int) ($info[0] ?? 0);
        $h = (int) ($info[1] ?? 0);
        if ($w < 16 || $h < 16 || $w > self::MAX_DIMENSION_PX || $h > self::MAX_DIMENSION_PX) {
            throw new RuntimeException('Dimensi gambar harus antara 16px hingga '.self::MAX_DIMENSION_PX.'px.');
        }

        return ['mime' => (string) $info['mime'], 'width' => $w, 'height' => $h];
    }

    /**
     * Store official employee profile photo + 160x160 thumbnail privately (re-encoded to strip EXIF).
     *
     * @return array{photo_path: string, thumb_path: string, status: string}
     */
    public static function storeOfficialPhoto(User $actor, User $employee, UploadedFile|string $source, bool $requireApproval = false): array
    {
        $binary = $source instanceof UploadedFile ? (string) file_get_contents($source->getRealPath()) : $source;
        $maxKb = max(256, (int) config('aerohr.limits.max_photo_kb', 2048));
        $meta = self::validateImagePayload($binary, $maxKb);

        $tenantId = (int) $employee->tenant_id;
        $uuid = Str::uuid()->toString();
        $mainPath = "private/tenants/{$tenantId}/photos/emp_{$employee->id}_{$uuid}.jpg";
        $thumbPath = "private/tenants/{$tenantId}/photos/emp_{$employee->id}_{$uuid}_thumb.jpg";

        [$mainBytes, $thumbBytes] = self::reencodeAndResize($binary, $meta['mime']);

        Storage::disk('local')->put($mainPath, $mainBytes);
        Storage::disk('local')->put($thumbPath, $thumbBytes);

        // Clean up old official photo files safely
        foreach ([$employee->official_photo_path, $employee->official_photo_thumb_path] as $old) {
            if ($old && Storage::disk('local')->exists($old)) {
                Storage::disk('local')->delete($old);
            }
        }

        $status = $requireApproval ? 'pending_approval' : 'approved';
        $employee->forceFill([
            'official_photo_path' => $mainPath,
            'official_photo_thumb_path' => $thumbPath,
            'official_photo_status' => $status,
            'official_photo_updated_at' => now(),
        ])->save();

        ActivityNotificationService::audit(
            $actor,
            'employee.photo_updated',
            $employee->name,
            "Foto resmi karyawan {$employee->name} diperbarui (status: {$status}).",
            User::class,
            $employee->id,
            ['employee_id' => $employee->id, 'status' => $status, 'mime' => $meta['mime']]
        );

        return ['photo_path' => $mainPath, 'thumb_path' => $thumbPath, 'status' => $status];
    }

    /**
     * Remove official employee photograph safely (authorized HR/Owner action).
     */
    public static function removeOfficialPhoto(User $actor, User $employee): void
    {
        foreach ([$employee->official_photo_path, $employee->official_photo_thumb_path] as $old) {
            if ($old && Storage::disk('local')->exists($old)) {
                Storage::disk('local')->delete($old);
            }
        }

        $employee->forceFill([
            'official_photo_path' => null,
            'official_photo_thumb_path' => null,
            'official_photo_status' => 'approved',
            'official_photo_updated_at' => now(),
        ])->save();

        ActivityNotificationService::audit(
            $actor,
            'employee.photo_removed',
            $employee->name,
            "Foto resmi karyawan {$employee->name} dihapus.",
            User::class,
            $employee->id
        );
    }

    /**
     * Store private attendance selfie evidence (strictly separate from official_photo_path).
     */
    public static function storeAttendanceSelfie(int $tenantId, int $userId, string $binary): string
    {
        $meta = self::validateImagePayload($binary, 2048);
        [$mainBytes] = self::reencodeAndResize($binary, $meta['mime'], 800, 160);
        $path = "private/tenants/{$tenantId}/attendance-selfies/u{$userId}_".Str::uuid()->toString().'.jpg';
        Storage::disk('local')->put($path, $mainBytes);

        return $path;
    }

    /**
     * Safely decode & re-encode via GD to strip EXIF/metadata and normalize dimensions.
     *
     * @return array{0: string, 1: string}
     */
    private static function reencodeAndResize(string $binary, string $mime, int $maxMain = 600, int $thumbSize = 160): array
    {
        if (! function_exists('imagecreatefromstring')) {
            return [$binary, $binary];
        }

        $img = @imagecreatefromstring($binary);
        if ($img === false) {
            throw new RuntimeException('Gagal mendekode payload gambar.');
        }

        $w = imagesx($img);
        $h = imagesy($img);

        $scale = min(1.0, $maxMain / max($w, $h));
        $nw = max(1, (int) round($w * $scale));
        $nh = max(1, (int) round($h * $scale));

        $main = imagecreatetruecolor($nw, $nh);
        $white = imagecolorallocate($main, 255, 255, 255);
        imagefill($main, 0, 0, $white);
        imagecopyresampled($main, $img, 0, 0, 0, 0, $nw, $nh, $w, $h);
        ob_start();
        imagejpeg($main, null, 85);
        $mainBytes = (string) ob_get_clean();
        imagedestroy($main);

        // Center-crop square thumbnail
        $side = min($w, $h);
        $sx = (int) floor(($w - $side) / 2);
        $sy = (int) floor(($h - $side) / 2);
        $thumb = imagecreatetruecolor($thumbSize, $thumbSize);
        $tWhite = imagecolorallocate($thumb, 255, 255, 255);
        imagefill($thumb, 0, 0, $tWhite);
        imagecopyresampled($thumb, $img, 0, 0, $sx, $sy, $thumbSize, $thumbSize, $side, $side);
        ob_start();
        imagejpeg($thumb, null, 82);
        $thumbBytes = (string) ob_get_clean();
        imagedestroy($thumb);
        imagedestroy($img);

        return [$mainBytes, $thumbBytes];
    }
}
