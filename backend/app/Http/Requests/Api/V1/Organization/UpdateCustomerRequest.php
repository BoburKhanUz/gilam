<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1\Organization;

use App\Http\Requests\Api\V1\Concerns\NormalizesContactInput;
use App\Models\FactoryCustomer;
use App\Support\PhoneNumber;
use Illuminate\Foundation\Http\FormRequest;

/** PATCH organization/customers/{customer} — the factory's own contact card. */
class UpdateCustomerRequest extends FormRequest
{
    use NormalizesContactInput;

    public function rules(): array
    {
        /** @var FactoryCustomer $customer */
        $customer = $this->route('customer');
        $phone = ['sometimes', 'string', 'regex:'.PhoneNumber::E164_PATTERN];

        if ($customer->user_id === null) {
            $phone[] = StoreCustomerRequest::uniqueManualPhone($customer->id);
        }

        return [
            'name' => ['sometimes', 'string', 'min:2', 'max:120'],
            'phone' => $phone,
            'notes' => ['sometimes', 'nullable', 'string', 'max:2000'],
            ...self::prohibit(['id', 'factory_id', 'user_id', 'created_by', 'deleted_by']),
        ];
    }
}
