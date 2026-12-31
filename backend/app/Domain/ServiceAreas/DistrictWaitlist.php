<?php

declare(strict_types=1);

namespace App\Domain\ServiceAreas;

use App\Domain\DomainRuleViolation;
use App\Domain\Notifications\NotificationPublisher;
use App\Domain\Notifications\NotificationType;
use App\Enums\UserStatus;
use App\Models\District;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/** Customers of a closed district who asked to be told when it opens. */
final class DistrictWaitlist
{
    private const CHUNK = 200;

    public function __construct(private readonly NotificationPublisher $publisher) {}

    /** Asking twice counts once. */
    public function join(User $customer, District $district): void
    {
        if ($district->isServed()) {
            throw new DomainRuleViolation('The service is already open in this district.', DomainRuleViolation::DISTRICT_ALREADY_OPEN);
        }

        DB::table('district_waitlist')->insertOrIgnore(['district_id' => $district->id, 'user_id' => $customer->id, 'created_at' => now()]);
    }

    public function leave(User $customer, int $districtId): void
    {
        DB::table('district_waitlist')->where(['district_id' => $districtId, 'user_id' => $customer->id])->delete();
    }

    /** @return list<int> district ids, the first asked first */
    public function of(User $customer): array
    {
        return DB::table('district_waitlist')->where('user_id', $customer->id)
            ->orderBy('created_at')->orderBy('district_id')->pluck('district_id')->all();
    }

    /**
     * Tells everyone waiting and takes them off the list, each in one
     * transaction: an interrupted run goes on where it stopped and nobody
     * is told twice. A district closed again meanwhile tells nobody.
     *
     * @return int notifications created
     */
    public function notify(District $district): int
    {
        if (! $district->isServed()) {
            return 0;
        }

        $created = 0;
        $data = ['district_id' => $district->id, 'district_uz' => $district->name_uz, 'district_ru' => $district->name_ru];
        $source = "district:{$district->id}:opened:".max($district->opened_at, $district->region->opened_at)->getTimestamp();

        do {
            $users = $district->waiting()->orderBy('users.id')->limit(self::CHUNK)->get();

            foreach ($users as $user) {
                DB::transaction(function () use ($user, $district, $data, $source, &$created) {
                    if ($user->status === UserStatus::ACTIVE) {
                        $created += $this->publisher->publish(NotificationType::DISTRICT_OPENED, $data, null, $source, [$user]);
                    }
                    $this->leave($user, $district->id);
                });
            }
        } while ($users->count() === self::CHUNK);

        return $created;
    }
}
