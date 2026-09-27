<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1\Organization;

/** ?actor=customer|staff&order_id=&per_page=&page= */
class ListActivityRequest extends ListRequest
{
    public function rules(): array
    {
        return [
            ...array_diff_key(parent::rules(), ['status' => true, 'search' => true]),
            'actor' => ['sometimes', 'in:customer,staff'],
        ];
    }
}
