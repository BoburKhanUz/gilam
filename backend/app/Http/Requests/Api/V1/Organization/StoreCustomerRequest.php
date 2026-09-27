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
            ...self::optionalFields(),
            ...self::prohibit(self::PROHIBITED),
        ];
    }

    /**
     * Server-controlled or derived: the link to an account, the relationship
     * status (own endpoints), where the record came from, and every
     * financial figure (derived from orders — never editable).
     *
     * @var list<string>
     */
    public const PROHIBITED = ['id', 'factory_id', 'user_id', 'customer_profile_id', 'created_by', 'deleted_by',
        'source', 'type', 'is_registered', 'status', 'blocked_at', 'blocked_reason',
        'orders_count', 'total_billed', 'total_paid', 'outstanding', 'balance', 'last_order_at'];

    /** @return array<string, list<mixed>> */
    public static function optionalFields(): array
    {
        return [
            'email' => ['sometimes', 'nullable', 'string', 'email:rfc', 'max:255'],
            'address_line' => ['sometimes', 'nullable', 'string', 'max:255'],
            // Both or neither (database check factory_customers_coordinates_check).
            'latitude' => ['present_with:longitude', 'nullable', 'required_with:longitude', 'numeric', 'between:-90,90', 'decimal:0,6'],
            'longitude' => ['present_with:latitude', 'nullable', 'required_with:latitude', 'numeric', 'between:-180,180', 'decimal:0,6'],
            'notes' => ['sometimes', 'nullable', 'string', 'max:2000'],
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
