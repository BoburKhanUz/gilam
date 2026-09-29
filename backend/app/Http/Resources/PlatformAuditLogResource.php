<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Domain\Platform\PlatformAuditScope;
use App\Models\AuditLog;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A platform audit log entry (Phase 12, G3, decision D2). Platform actions
 * carry their details; factory-internal actions show only what happened,
 * where and when — metadata and the actor's name are withheld.
 *
 * @mixin AuditLog
 */
class PlatformAuditLogResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $platform = PlatformAuditScope::isPlatform($this->action);

        return [
            'id' => $this->id,
            'action' => $this->action,
            'scope' => $platform ? PlatformAuditScope::PLATFORM : PlatformAuditScope::FACTORY,
            'factory' => $this->factory === null ? null : ['id' => $this->factory->id, 'display_name' => $this->factory->display_name],
            'actor' => $this->actor === null ? null : [
                'id' => $this->actor->id,
                'name' => $platform ? $this->actor->name : null,
                'role' => $this->actor->role->value,
            ],
            'subject_type' => $this->subject_type,
            'subject_id' => $this->subject_id,
            'metadata' => $platform ? (object) ($this->metadata ?? []) : null,
            'details_withheld' => ! $platform,
            'request_id' => $this->request_id,
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
