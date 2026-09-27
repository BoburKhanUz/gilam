<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1\Organization;

use App\Enums\DiscountType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** PUT organization/orders/{order}/discount — {discount_type: null} clears it. */
class SetDiscountRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'discount_type' => ['present', 'nullable', Rule::enum(DiscountType::class)],
            'discount_value' => ['required_with:discount_type', 'nullable', 'integer', 'min:0'],
            'discount' => ['prohibited'],
            'total' => ['prohibited'],
        ];
    }

    public function discountType(): ?DiscountType
    {
        $type = $this->validated('discount_type');

        return $type === null ? null : DiscountType::from($type);
    }

    public function discountValue(): ?int
    {
        return $this->discountType() === null ? null : (int) $this->validated('discount_value');
    }
}
