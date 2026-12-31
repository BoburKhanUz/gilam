<?php

declare(strict_types=1);

namespace App\Models;

use Database\Factories\CustomerAddressFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CustomerAddress extends Model
{
    /** @use HasFactory<CustomerAddressFactory> */
    use HasFactory;

    /** is_default is set only by App\Domain\CustomerAccount\CustomerAddressBook. @var list<string> */
    protected $fillable = [
        'district_id', 'title', 'address_line', 'apartment', 'entrance', 'floor',
        'latitude', 'longitude', 'delivery_notes',
    ];

    /** @var array<string, mixed> */
    protected $attributes = ['is_default' => false];

    protected function casts(): array
    {
        return [
            'latitude' => 'decimal:6',
            'longitude' => 'decimal:6',
            'is_default' => 'boolean',
        ];
    }

    /** @return BelongsTo<CustomerProfile, $this> */
    public function customerProfile(): BelongsTo
    {
        return $this->belongsTo(CustomerProfile::class);
    }

    /**
     * What an order keeps: the address as it was when the order was placed,
     * so later edits or deletion of the address never change the order.
     *
     * @return array<string, string|null>
     */
    public function toSnapshot(?string $contactPhone = null): array
    {
        return [
            'title' => $this->title,
            'address_line' => $this->address_line,
            'apartment' => $this->apartment,
            'entrance' => $this->entrance,
            'floor' => $this->floor,
            'latitude' => $this->latitude,
            'longitude' => $this->longitude,
            'notes' => $this->delivery_notes,
            'contact_phone' => $contactPhone,
        ];
    }
}
