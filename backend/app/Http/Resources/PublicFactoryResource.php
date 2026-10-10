<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Domain\Directory\OpeningHours;
use App\Domain\Factories\SetFactoryLogo;
use App\Models\Factory;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * What anyone may see about a factory (docs/architecture/FACTORY_MANAGEMENT.md §7).
 * Explicit allow-list: never the owner, employees, legal/finance data,
 * permissions, audit or subscription.
 *
 * @mixin Factory
 */
class PublicFactoryResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'display_name' => $this->display_name,
            'description' => $this->description,
            'logo_url' => SetFactoryLogo::url($this->resource),
            'phone' => $this->phone,
            'secondary_phone' => $this->secondary_phone,
            'email' => $this->email,
            'address_line' => $this->address_line,
            'city' => $this->city,
            'district' => $this->district,
            'latitude' => $this->latitude === null ? null : (float) $this->latitude,
            'longitude' => $this->longitude === null ? null : (float) $this->longitude,
            'distance_km' => $this->when(isset($this->distance_km), fn () => round((float) $this->distance_km, 2)),
            'accepts_orders' => $this->acceptsAppOrders(),
            'accepts_pickup' => $this->accepts_pickup,
            'accepts_delivery' => $this->accepts_delivery,
            'minimum_order_amount' => $this->minimum_order_amount,
            'open_now' => OpeningHours::isOpenAt($this->resource),
            'working_hours' => WorkingHourResource::collection($this->whenLoaded('workingHours')),
            'services' => PublicServiceResource::collection($this->whenLoaded('services')),
            // Only when the directory is filtered by ?category_id= (FactoryDirectory::offering).
            'category_offer' => $this->when(array_key_exists('category_offer_id', $this->resource->getAttributes()), fn () => [
                'category_id' => (int) $this->category_offer_id,
                'from_price' => (int) $this->category_from_price,
                'pricing_unit' => $this->category_pricing_unit,
            ]),
            'rating' => null,
        ];
    }
}
