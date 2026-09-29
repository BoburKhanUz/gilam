<?php

namespace Tests\Concerns;

use App\Models\User;
use App\Models\UserNotification;

/** Phase 13 helpers: what a user received, as a sorted multiset of types. */
trait InspectsNotifications
{
    /** @return list<string> */
    protected function typesOf(User $user): array
    {
        $types = UserNotification::query()->for($user)->pluck('type')->all();
        sort($types);

        return $types;
    }

    protected function latestOf(User $user, string $type): UserNotification
    {
        return UserNotification::query()->for($user)->where('type', $type)->latest('created_at')->firstOrFail();
    }
}
