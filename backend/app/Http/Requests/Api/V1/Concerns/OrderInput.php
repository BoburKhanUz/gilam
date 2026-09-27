<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1\Concerns;

use App\Support\PhoneNumber;

/** Shared rules of order requests (docs/architecture/ORDER_MANAGEMENT.md). */
final class OrderInput
{
    /**
     * Server-controlled order fields: never accepted from a client (422).
     *
     * @var list<string>
     */
    public const SERVER_FIELDS = ['id', 'factory_id', 'customer_id', 'user_id', 'status', 'order_number', 'source', 'role',
        'payment_status', 'payment_state', 'paid_amount', 'remaining_amount', 'credit_amount',
        'estimated_total', 'estimated_subtotal', 'final_total', 'final_subtotal', 'final_priced_at', 'final_confirmed_at',
        'minimum_order_amount', 'created_by', 'completed_at', 'cancelled_at', 'cancellation_reason'];

    /** @return array<string, list<string>> */
    public static function prohibited(array $extra = []): array
    {
        return array_fill_keys([...self::SERVER_FIELDS, ...$extra], ['prohibited']);
    }

    /** A fulfilment address given by staff (snapshotted on the order). @return array<string, list<mixed>> */
    public static function addressRules(string $field): array
    {
        return [
            $field => ['sometimes', 'nullable', 'array:address_line,apartment,entrance,floor,latitude,longitude,notes,contact_phone'],
            "{$field}.address_line" => ["required_with:{$field}", 'string', 'min:3', 'max:255'],
            "{$field}.apartment" => ['sometimes', 'nullable', 'string', 'max:20'],
            "{$field}.entrance" => ['sometimes', 'nullable', 'string', 'max:20'],
            "{$field}.floor" => ['sometimes', 'nullable', 'string', 'max:10'],
            "{$field}.latitude" => ["required_with:{$field}.longitude", 'nullable', 'numeric', 'between:-90,90', 'decimal:0,6'],
            "{$field}.longitude" => ["required_with:{$field}.latitude", 'nullable', 'numeric', 'between:-180,180', 'decimal:0,6'],
            "{$field}.notes" => ['sometimes', 'nullable', 'string', 'max:500'],
            "{$field}.contact_phone" => ['sometimes', 'nullable', 'string', 'regex:'.PhoneNumber::E164_PATTERN],
        ];
    }

    /**
     * Address contact phones to E.164 before validation (the same canonical
     * form as every other phone input, NormalizesContactInput).
     *
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public static function normalizeAddressPhones(array $input): array
    {
        foreach (['pickup_address', 'delivery_address'] as $field) {
            if (is_array($input[$field] ?? null) && is_string($input[$field]['contact_phone'] ?? null)) {
                $input[$field]['contact_phone'] = PhoneNumber::normalize($input[$field]['contact_phone']);
            }
        }

        return $input;
    }

    /** The snapshot stored on the order (same keys as CustomerAddress::toSnapshot). @return array<string, mixed>|null */
    public static function addressSnapshot(?array $address): ?array
    {
        if ($address === null) {
            return null;
        }

        return [
            'title' => null,
            'address_line' => $address['address_line'],
            'apartment' => $address['apartment'] ?? null,
            'entrance' => $address['entrance'] ?? null,
            'floor' => $address['floor'] ?? null,
            'latitude' => isset($address['latitude']) ? (string) $address['latitude'] : null,
            'longitude' => isset($address['longitude']) ? (string) $address['longitude'] : null,
            'notes' => $address['notes'] ?? null,
            'contact_phone' => $address['contact_phone'] ?? null,
        ];
    }
}
