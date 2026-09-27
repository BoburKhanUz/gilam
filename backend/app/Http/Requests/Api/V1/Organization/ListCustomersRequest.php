<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1\Organization;

/** ?status=registered|walk_in|with_balance */
class ListCustomersRequest extends ListRequest
{
    protected array $statuses = ['registered', 'walk_in', 'with_balance'];
}
