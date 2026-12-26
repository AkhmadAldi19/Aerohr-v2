<?php

namespace App\Services;

use App\Models\WebsiteArticle;
use App\Models\WebsiteMedia;
use App\Models\WebsitePublishAudit;
use App\Models\WebsiteSection;
use App\Models\WebsiteSetting;
use Illuminate\Database\QueryException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

class WebsiteMediaService
{
    public const MAX_FILE_SIZE_BYTES = 3145728; // 3 MB
    public const MIN_DIMENSION = 16;
    public const MAX_DIMENSION = 4096;
    public const MAX_PIXELS = 16777216; // 4096 * 4096

    /** @var array<string, string> */
    public const ALLOWED_MIMES = [
        'image/png' => 'png',
        'image/jpeg' => 'jpg',
        'image/webp' => 'webp',
    ];

    /**
     * Validate, decode, re-encode (strip EXIF/polyglot payloads), and store a website image.
     * Defaults to draft-only (`is_approved_public = false`) unless explicitly approved for public exposure.
     */
    public function storePublicImage(
        UploadedFile $file,
        string $altText,
        ?string $caption,
        int $actorId,
        bool $approvePublic = false
    ): WebsiteMedia {
        $size = (int) $file->getSize();
        if ($size <= 0 || $size > self::MAX_FILE_SIZE_BYTES) {
            throw ValidationException::withMessages([
                'file' => 'Ukuran gambar harus antara 1 byte hingga 3 MB.',
            ]);
        }

        $realPath = $file->getRealPath();
        if (! is_string($realPath) || ! is_file($realPath)) {
            throw ValidationException::withMessages([
                'file' => 'File unggahan tidak valid.',
            ]);
        }

        $rawBytes = (string) file_get_contents($realPath);
        if ($rawBytes === '') {
            throw ValidationException::withMessages([
                'file' => 'File gambar kosong atau tidak dapat dibaca.',
            ]);
        }

        // 1. Magic-byte signature check (rejects SVG, PHP, HTML, JS, spoofed headers)
        $detectedMime = $this->detectMimeBySignature($rawBytes);
        if ($detectedMime === null || ! isset(self::ALLOWED_MIMES[$detectedMime])) {
            throw ValidationException::withMessages([
                'file' => 'Format file tidak diizinkan. Hanya gambar PNG, JPG, atau WEBP valid yang diperbolehkan (SVG dan skrip ditolak).',
            ]);
        }

        // 2. Dimension & decompression-bomb pixel limit check before decoding
        $imageInfo = @getimagesizefromstring($rawBytes);
        if (! is_array($imageInfo) || empty($imageInfo[0]) || empty($imageInfo[1])) {
            throw ValidationException::withMessages([
                'file' => 'Dimensi gambar tidak valid atau file korup.',
            ]);
        }

        $width = (int) $imageInfo[0];
        $height = (int) $imageInfo[1];
        if (
            $width < self::MIN_DIMENSION
            || $height < self::MIN_DIMENSION
            || $width > self::MAX_DIMENSION
            || $height > self::MAX_DIMENSION
            || ($width * $height) > self::MAX_PIXELS
        ) {
            throw ValidationException::withMessages([
                'file' => 'Dimensi gambar harus antara 16×16 hingga 4096×4096 piksel.',
            ]);
        }

        // 3. Genuine decode + clean re-encode via GD (strips EXIF metadata & embedded polyglot payloads)
        $cleanBytes = $this->reencodeCleanImage($rawBytes, $detectedMime);

        $ext = self::ALLOWED_MIMES[$detectedMime];
        $subdir = 'website-media/' . now()->format('Y/m');
        $safeFilename = Str::uuid()->toString() . '.' . $ext;
        $storagePath = $subdir . '/' . $safeFilename;
        $sha256 = hash('sha256', $cleanBytes);

        // Store strictly on private 'local' disk (NEVER under public/storage) so direct URL bypass is impossible
        Storage::disk('local')->put($storagePath, $cleanBytes);

        return DB::transaction(function () use ($storagePath, $file, $detectedMime, $cleanBytes, $width, $height, $sha256, $altText, $caption, $approvePublic, $actorId): WebsiteMedia {
            $media = WebsiteMedia::create([
                'disk' => 'local',
                'storage_path' => $storagePath,
                'original_filename' => Str::limit(basename((string) $file->getClientOriginalName()), 240, ''),
                'mime_type' => $detectedMime,
                'file_size' => strlen($cleanBytes),
                'width' => $width,
                'height' => $height,
                'sha256' => $sha256,
                'alt_text' => trim($altText),
                'caption' => $caption !== null ? trim($caption) : null,
                'is_approved_public' => $approvePublic,
                'uploaded_by' => $actorId,
            ]);

            WebsitePublishAudit::create([
                'entity_type' => 'media',
                'entity_id' => $media->id,
                'action' => $approvePublic ? 'uploaded_public' : 'uploaded_draft',
                'actor_id' => $actorId,
                'summary' => 'Unggah aset media (' . ($approvePublic ? 'publik' : 'draft') . '): ' . $media->original_filename,
                'metadata' => [
                    'mime_type' => $detectedMime,
                    'width' => $width,
                    'height' => $height,
                    'file_size' => strlen($cleanBytes),
                    'reencoded' => true,
                ],
                'created_at' => now(),
            ]);

            return $media;
        });
    }

    public function setPublicApproval(WebsiteMedia $media, bool $approved, int $actorId): WebsiteMedia
    {
        return DB::transaction(function () use ($media, $approved, $actorId): WebsiteMedia {
            $media->update(['is_approved_public' => $approved]);

            WebsitePublishAudit::create([
                'entity_type' => 'media',
                'entity_id' => $media->id,
                'action' => $approved ? 'media_approved_public' : 'media_revoked_public',
                'actor_id' => $actorId,
                'summary' => ($approved ? 'Setujui media untuk publik: ' : 'Tarik media ke mode draft: ') . $media->original_filename,
                'created_at' => now(),
            ]);

            return $media->fresh();
        });
    }

    /**
     * Comprehensive reference check across ALL CMS tables, drafts, published payloads,
     * and restorable previous versions.
     *
     * @return list<string>
     */
    public function findReferences(WebsiteMedia $media): array
    {
        $refs = [];
        $id = (int) $media->id;

        // 1. Website Settings (direct columns + draft/published/previous payloads)
        $settingsRows = WebsiteSetting::query()->get([
            'id', 'logo_media_id', 'favicon_media_id', 'og_image_media_id',
            'draft_payload', 'published_payload', 'previous_published_payload',
        ]);
        foreach ($settingsRows as $st) {
            if (
                (int) $st->logo_media_id === $id
                || (int) $st->favicon_media_id === $id
                || (int) $st->og_image_media_id === $id
                || $this->payloadReferencesMediaId($st->draft_payload, $id)
                || $this->payloadReferencesMediaId($st->published_payload, $id)
                || $this->payloadReferencesMediaId($st->previous_published_payload, $id)
            ) {
                $refs[] = 'website_settings';
                break;
            }
        }

        // 2. Website Articles (cover_media_id + draft/published/previous payloads)
        $articles = WebsiteArticle::query()->get(['id', 'slug', 'cover_media_id', 'draft_payload', 'published_payload', 'previous_published_payload']);
        foreach ($articles as $art) {
            if (
                (int) $art->cover_media_id === $id
                || $this->payloadReferencesMediaId($art->draft_payload, $id)
                || $this->payloadReferencesMediaId($art->published_payload, $id)
                || $this->payloadReferencesMediaId($art->previous_published_payload, $id)
            ) {
                $refs[] = 'article:' . $art->slug;
            }
        }

        // 3. Website Sections (draft_payload, published_payload, previous_published_payload)
        $sections = WebsiteSection::query()->get(['id', 'section_key', 'draft_payload', 'published_payload', 'previous_published_payload']);
        foreach ($sections as $sec) {
            if (
                $this->payloadReferencesMediaId($sec->draft_payload, $id)
                || $this->payloadReferencesMediaId($sec->published_payload, $id)
                || $this->payloadReferencesMediaId($sec->previous_published_payload, $id)
            ) {
                $refs[] = 'section:' . $sec->section_key;
            }
        }

        return array_values(array_unique($refs));
    }

    public function deleteIfUnreferenced(WebsiteMedia $media, int $actorId): void
    {
        $path = $media->storage_path;
        $disk = $media->disk;
        $connection = DB::connection();
        $isSqlite = $connection->getDriverName() === 'sqlite';
        $maxAttempts = 4;
        $deletedInDb = false;

        for ($attempt = 1; $attempt <= $maxAttempts; $attempt++) {
            try {
                if ($isSqlite && DB::transactionLevel() === 0) {
                    $pdo = $connection->getPdo();
                    $pdo->exec('PRAGMA busy_timeout = 5000');
                    $pdo->exec('BEGIN IMMEDIATE');
                    try {
                        $this->performUnreferencedMediaDelete($media, $actorId);
                        $pdo->exec('COMMIT');
                    } catch (\Throwable $inner) {
                        if ($pdo->inTransaction()) {
                            $pdo->exec('ROLLBACK');
                        }
                        throw $inner;
                    }
                } else {
                    DB::transaction(function () use ($media, $actorId): void {
                        $this->performUnreferencedMediaDelete($media, $actorId);
                    });
                }

                $deletedInDb = true;
                break;
            } catch (ValidationException $e) {
                throw $e;
            } catch (QueryException|\PDOException $e) {
                if (! $this->isSqliteLockException($e)) {
                    throw $e;
                }

                if ($attempt < $maxAttempts) {
                    usleep($attempt * 40000);
                    continue;
                }

                throw new ConflictHttpException(
                    'Aset media sedang digunakan oleh proses lain. Silakan muat ulang halaman dan coba lagi.',
                    $e
                );
            }
        }

        // Delete physical file ONLY AFTER database transaction commits cleanly.
        if (
            $deletedInDb
            && str_starts_with($path, 'website-media/')
            && ! str_contains($path, '..')
            && Storage::disk($disk)->exists($path)
        ) {
            Storage::disk($disk)->delete($path);
        }
    }

    private function performUnreferencedMediaDelete(WebsiteMedia $media, int $actorId): void
    {
        $current = WebsiteMedia::query()->find($media->id);
        if (! $current) {
            throw ValidationException::withMessages([
                'media' => 'Aset media sudah tidak tersedia atau telah dihapus oleh proses lain.',
            ]);
        }

        $refs = $this->findReferences($current);
        if ($refs !== []) {
            throw ValidationException::withMessages([
                'media' => 'Media masih direferensikan oleh (' . implode(', ', array_slice($refs, 0, 5)) . ') termasuk draft/versi sebelumnya dan tidak dapat dihapus.',
            ]);
        }

        $id = $current->id;
        $name = $current->original_filename;

        $current->delete();

        WebsitePublishAudit::create([
            'entity_type' => 'media',
            'entity_id' => $id,
            'action' => 'deleted',
            'actor_id' => $actorId,
            'summary' => 'Hapus aset media: ' . $name,
            'metadata' => null,
            'created_at' => now(),
        ]);
    }

    public function isSqliteLockException(\Throwable $e): bool
    {
        $msg = strtolower($e->getMessage());
        $code = (string) $e->getCode();

        return ($code === 'HY000' || $code === '5' || $code === '6' || $e instanceof QueryException || $e instanceof \PDOException)
            && (
                str_contains($msg, 'database is locked')
                || str_contains($msg, 'database table is locked')
                || str_contains($msg, 'sqlite_busy')
            );
    }

    private function payloadReferencesMediaId(mixed $payload, int $mediaId): bool
    {
        if (! is_array($payload)) {
            return false;
        }

        foreach ($payload as $key => $val) {
            if (is_array($val)) {
                if ($this->payloadReferencesMediaId($val, $mediaId)) {
                    return true;
                }
                continue;
            }

            if (is_string($key) && preg_match('/media_id$/i', $key) === 1 && is_numeric($val) && (int) $val === $mediaId) {
                return true;
            }
        }

        return false;
    }

    private function reencodeCleanImage(string $rawBytes, string $mime): string
    {
        if (! function_exists('imagecreatefromstring')) {
            throw ValidationException::withMessages([
                'file' => 'Ekstensi pemrosesan gambar GD tidak tersedia di server untuk memverifikasi gambar.',
            ]);
        }

        $img = @imagecreatefromstring($rawBytes);
        if ($img === false) {
            throw ValidationException::withMessages([
                'file' => 'Gambar korup, terpotong, atau gagal didekode dengan aman.',
            ]);
        }

        ob_start();
        $ok = false;
        if ($mime === 'image/png') {
            imagesavealpha($img, true);
            $ok = imagepng($img, null, 6);
        } elseif ($mime === 'image/jpeg') {
            $ok = imagejpeg($img, null, 88);
        } elseif ($mime === 'image/webp' && function_exists('imagewebp')) {
            $ok = imagewebp($img, null, 86);
        }
        $clean = (string) ob_get_clean();
        imagedestroy($img);

        if (! $ok || $clean === '') {
            throw ValidationException::withMessages([
                'file' => 'Gagal memproses ulang gambar secara aman.',
            ]);
        }

        return $clean;
    }

    private function detectMimeBySignature(string $bytes): ?string
    {
        if (str_starts_with($bytes, "\x89PNG\r\n\x1A\n")) {
            return 'image/png';
        }
        if (str_starts_with($bytes, "\xFF\xD8\xFF")) {
            return 'image/jpeg';
        }
        if (strlen($bytes) >= 12 && substr($bytes, 0, 4) === 'RIFF' && substr($bytes, 8, 4) === 'WEBP') {
            return 'image/webp';
        }

        return null;
    }
}
