<?php

declare(strict_types=1);

namespace App\Domain\Media;

use App\Models\Media;
use App\Models\User;
use Closure;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

/**
 * A media collection holding at most one file (factory logo, customer
 * avatar). Files live privately in object storage; clients get short-lived
 * signed URLs. The owning model must have a `media()` morphMany relation.
 */
final class SingleFileCollection
{
    public const URL_TTL_MINUTES = 30;

    /**
     * Stores the upload, records it, removes the previous file(s) once the
     * new one is committed. $inTransaction runs inside the DB transaction
     * (e.g. to write the audit entry).
     *
     * @param  Closure(Media): void  $inTransaction
     */
    public function replace(Model $owner, string $collection, string $directory, UploadedFile $file, User $actor, Closure $inTransaction): Media
    {
        $disk = (string) config('filesystems.default');
        $path = Storage::disk($disk)->putFileAs($directory, $file, Str::uuid().'.'.$file->extension());

        try {
            /** @var Collection<int, Media> $previous */
            [$media, $previous] = DB::transaction(function () use ($owner, $collection, $file, $actor, $disk, $path, $inTransaction) {
                $previous = $owner->media()->where('collection', $collection)->get();

                $media = $owner->media()->make([
                    'collection' => $collection,
                    'disk' => $disk,
                    'path' => $path,
                    'original_name' => mb_substr($file->getClientOriginalName(), 0, 255),
                    'mime_type' => (string) $file->getMimeType(),
                    'size_bytes' => $file->getSize(),
                ]);
                $media->forceFill(['uploaded_by' => $actor->id])->save();

                $previous->each->delete();
                $inTransaction($media);

                return [$media, $previous];
            });
        } catch (Throwable $e) {
            Storage::disk($disk)->delete($path); // no orphaned upload

            throw $e;
        }

        $this->deleteFiles($previous);
        $owner->unsetRelation('media');

        return $media;
    }

    /**
     * Removes the collection's file(s). Returns false when there was nothing to remove.
     *
     * @param  Closure(): void  $inTransaction
     */
    public function clear(Model $owner, string $collection, Closure $inTransaction): bool
    {
        $previous = DB::transaction(function () use ($owner, $collection, $inTransaction) {
            $previous = $owner->media()->where('collection', $collection)->get();

            if ($previous->isNotEmpty()) {
                $previous->each->delete();
                $inTransaction();
            }

            return $previous;
        });

        $this->deleteFiles($previous);
        $owner->unsetRelation('media');

        return $previous->isNotEmpty();
    }

    /** A short-lived signed URL (the bucket is private), or null. */
    public static function url(Model $owner, string $collection): ?string
    {
        $file = $owner->relationLoaded('media')
            ? $owner->getRelation('media')->where('collection', $collection)->sortByDesc('id')->first()
            : $owner->media()->where('collection', $collection)->latest('id')->first();

        return $file === null ? null : self::signingDisk($file->disk)->temporaryUrl($file->path, now()->addMinutes(self::URL_TTL_MINUTES));
    }

    /**
     * The disk that signs URLs: presigned against the public endpoint when one
     * is configured (Phase 13, D15) — signing is local, and the signature must
     * match the host the client will use — otherwise the disk itself.
     */
    public static function signingDisk(string $disk): FilesystemAdapter
    {
        $config = config("filesystems.disks.{$disk}", []);
        $public = $config['temporary_url_endpoint'] ?? null;

        if (($config['driver'] ?? null) !== 's3' || ! is_string($public) || $public === '') {
            return Storage::disk($disk);
        }

        return Storage::build(['endpoint' => rtrim($public, '/')] + $config);
    }

    /** @param Collection<int, Media> $files */
    private function deleteFiles(Collection $files): void
    {
        foreach ($files as $file) {
            Storage::disk($file->disk)->delete($file->path);
        }
    }
}
