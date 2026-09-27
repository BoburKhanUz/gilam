<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Domain\Factories\SetFactoryLogo;
use App\Models\Factory;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The factory as its own staff (and the Super Admin) see it.
 *
 * @mixin Factory
 */
class FactoryResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'legal_name' => $this->legal_name,
            'display_name' => $this->display_name,
            'phone' => $this->phone,
            'secondary_phone' => $this->secondary_phone,
            'email' => $this->email,
            'description' => $this->description,
            'address_line' => $this->address_line,
            'city' => $this->city,
            'district' => $this->district,
            'latitude' => $this->latitude === null ? null : (float) $this->latitude,
            'longitude' => $this->longitude === null ? null : (float) $this->longitude,
            'logo_url' => SetFactoryLogo::url($this->resource),
            'status' => $this->status->value,
            'settings' => self::settings($this->resource),
            'working_hours' => WorkingHourResource::collection($this->whenLoaded('workingHours')),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }

    /** @return array<string, mixed> */
    public static function settings(Factory $factory): array
    {
        return [
            'accepts_orders' => $factory->accepts_orders,
            'accepts_pickup' => $factory->accepts_pickup,
            'accepts_delivery' => $factory->accepts_delivery,
            'minimum_order_amount' => $factory->minimum_order_amount,
        ];
    }
}
