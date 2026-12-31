<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1\Customer;

use Illuminate\Foundation\Http\FormRequest;

/** POST customer/orders/{order}/review — whole stars only. */
class ReviewOrderRequest extends FormRequest
{
    public function rules(): array
    {
        return ['rating' => ['required', 'integer', 'between:1,5']];
    }

    public function rating(): int
    {
        return (int) $this->validated('rating');
    }
}
