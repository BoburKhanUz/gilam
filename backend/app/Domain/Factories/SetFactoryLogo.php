<?php

declare(strict_types=1);

namespace App\Domain\Factories;

use App\Domain\Audit\AuditAction;
use App\Domain\Audit\AuditLogger;
use App\Models\Factory;
use App\Models\Media;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

/** Stores the logo privately in object storage; replaces any previous logo. */
final class SetFactoryLogo
{
    public const COLLECTION = 'logo';

    public function __construct(private readonly AuditLogger $audit) {}

    public function handle(User $actor, Factory $factory, UploadedFile $file): Media
    {
        $disk = (string) config('filesystems.default');
        $path = Storage::disk($disk)->putFileAs(
            "factories/{$factory->id}/logo",
            $file,
            Str::uuid().'.'.$file->extension(),
        );

        try {
            [$media, $previous] = DB::transaction(function () use ($actor, $factory, $file, $disk, $path) {
                $previous = $factory->media()->where('collection', self::COLLECTION)->get();

                $media = $factory->media()->make([
                    'collection' => self::COLLECTION,
                    'disk' => $disk,
                    'path' => $path,
                    'original_name' => mb_substr($file->getClientOriginalName(), 0, 255),
                    'mime_type' => (string) $file->getMimeType(),
                    'size_bytes' => $file->getSize(),
                ]);
                $media->forceFill(['uploaded_by' => $actor->id])->save();

                $previous->each->delete();

                $this->audit->record($actor, AuditAction::FACTORY_LOGO_UPDATED, $factory, ['mime_type' => $media->mime_type, 'size_bytes' => $media->size_bytes], factoryId: $factory->id);

                return [$media, $previous];
            });
        } catch (Throwable $e) {
            Storage::disk($disk)->delete($path); // no orphaned upload

            throw $e;
        }

        // Old files are removed only once the new logo is committed.
        foreach ($previous as $old) {
            Storage::disk($old->disk)->delete($old->path);
        }

        $factory->unsetRelation('media');

        return $media;
    }

    /** A short-lived signed URL (the bucket is private), or null. */
    public static function url(Factory $factory): ?string
    {
        $logo = $factory->relationLoaded('media')
            ? $factory->media->firstWhere('collection', self::COLLECTION)
            : $factory->media()->where('collection', self::COLLECTION)->latest('id')->first();

        return $logo === null ? null : Storage::disk($logo->disk)->temporaryUrl($logo->path, now()->addMinutes(30));
    }
}
