<?php

declare(strict_types=1);

namespace App\Domain\Factories;

use App\Domain\Audit\AuditAction;
use App\Domain\Audit\AuditLogger;
use App\Domain\Media\SingleFileCollection;
use App\Models\Factory;
use App\Models\Media;
use App\Models\User;
use Illuminate\Http\UploadedFile;

/** Stores the logo privately in object storage; replaces any previous logo. */
final class SetFactoryLogo
{
    public const COLLECTION = 'logo';

    public function __construct(private readonly SingleFileCollection $files, private readonly AuditLogger $audit) {}

    public function handle(User $actor, Factory $factory, UploadedFile $file): Media
    {
        return $this->files->replace($factory, self::COLLECTION, "factories/{$factory->id}/logo", $file, $actor,
            fn (Media $media) => $this->audit->record($actor, AuditAction::FACTORY_LOGO_UPDATED, $factory,
                ['mime_type' => $media->mime_type, 'size_bytes' => $media->size_bytes], factoryId: $factory->id));
    }

    /** A short-lived signed URL (the bucket is private), or null. */
    public static function url(Factory $factory): ?string
    {
        return SingleFileCollection::url($factory, self::COLLECTION);
    }
}
