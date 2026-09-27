<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1\Organization;

use App\Http\Requests\Api\V1\Concerns\NormalizesContactInput;
use App\Support\PhoneNumber;
use App\Tenancy\TenantContext;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Unique;

/**
 * POST organization/customers — a walk-in (manual) customer record of this
 * factory. Never linked to, and never reveals, a platform account.
 */
class StoreCustomerRequest extends FormRequest
{
    use NormalizesContactInput;

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'min:2', 'max:120'],
            'phone' => ['required', 'string', 'regex:'.PhoneNumber::E164_PATTERN, self::uniqueManualPhone()],
            'notes' => ['nullable', 'string', 'max:2000'],
            ...self::prohibit(['id', 'factory_id', 'user_id', 'created_by', 'deleted_by']),
        ];
    }

    /** Unique among this factory's own manual records (index factory_customers_phone_unique). */
    public static function uniqueManualPhone(?int $ignoreId = null): Unique
    {
        return Rule::unique('factory_customers', 'phone')
            ->where('factory_id', app(TenantContext::class)->factoryId())
            ->whereNull('user_id')
            ->whereNull('deleted_at')
            ->ignore($ignoreId);
    }
}
