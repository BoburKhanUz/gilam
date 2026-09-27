<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1\Concerns;

use App\Support\PhoneNumber;

/** Validation of factory profile and settings fields (shared by owner and Super Admin). */
final class FactoryFieldRules
{
    public const MAX_MONEY = 1_000_000_000_000;

    /** @return array<string, list<mixed>> */
    public static function profile(bool $creating, string $prefix = ''): array
    {
        $required = $creating ? 'required' : 'sometimes';

        return [
            $prefix.'legal_name' => [$required, 'string', 'min:2', 'max:255'],
            $prefix.'display_name' => [$required, 'string', 'min:2', 'max:120'],
            $prefix.'phone' => [$required, 'string', 'regex:'.PhoneNumber::E164_PATTERN],
            $prefix.'secondary_phone' => ['nullable', 'string', 'regex:'.PhoneNumber::E164_PATTERN],
            $prefix.'email' => ['nullable', 'string', 'email:rfc', 'max:255'],
            $prefix.'description' => ['nullable', 'string', 'max:2000'],
            $prefix.'address_line' => ['nullable', 'string', 'max:255'],
            $prefix.'city' => ['nullable', 'string', 'max:80'],
            $prefix.'district' => ['nullable', 'string', 'max:80'],
            // Both or neither (database check factories_coordinates_check).
            // Sent together or not at all, so a partial update can never leave one of them null.
            $prefix.'latitude' => ['present_with:'.$prefix.'longitude', 'nullable', 'required_with:'.$prefix.'longitude', 'numeric', 'between:-90,90', 'decimal:0,6'],
            $prefix.'longitude' => ['present_with:'.$prefix.'latitude', 'nullable', 'required_with:'.$prefix.'latitude', 'numeric', 'between:-180,180', 'decimal:0,6'],
        ];
    }

    /** @return array<string, list<mixed>> */
    public static function settings(string $prefix = ''): array
    {
        return [
            $prefix.'accepts_orders' => ['sometimes', 'boolean'],
            $prefix.'accepts_pickup' => ['sometimes', 'boolean'],
            $prefix.'accepts_delivery' => ['sometimes', 'boolean'],
            $prefix.'minimum_order_amount' => ['sometimes', 'integer', 'min:0', 'max:'.self::MAX_MONEY],
        ];
    }

    /** Server-controlled factory columns. @var list<string> */
    public const PROHIBITED = ['id', 'factory_id', 'owner_id', 'status', 'created_by', 'deleted_by', 'created_at', 'updated_at', 'deleted_at'];
}
