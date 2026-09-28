<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Domain\Expenses\ManageExpense;
use App\Models\Expense;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * An expense (amount: whole soʻm; spent_on: business date). The list gives
 * `has_receipt`; the detail adds `receipt` with a short-lived signed URL.
 *
 * @mixin Expense
 */
class ExpenseResource extends JsonResource
{
    private bool $detail = false;

    public function detailed(): static
    {
        $this->detail = true;

        return $this;
    }

    public function toArray(Request $request): array
    {
        $receipt = $this->relationLoaded('media')
            ? $this->media->where('collection', ManageExpense::RECEIPT)->sortByDesc('id')->first()
            : null;

        return [
            'id' => $this->id,
            'category' => $this->category->value,
            'amount' => $this->amount,
            'spent_on' => $this->spent_on->format('Y-m-d'),
            'description' => $this->description,
            'has_receipt' => $receipt !== null,
            'receipt' => $this->when($this->detail, fn () => $receipt === null ? null : [
                'url' => ManageExpense::receiptUrl($this->resource),
                'mime_type' => $receipt->mime_type,
                'size_bytes' => $receipt->size_bytes,
                'original_name' => $receipt->original_name,
            ]),
            'created_by' => self::person($this->whenLoaded('creator', fn () => $this->creator, null)),
            'updated_by' => self::person($this->whenLoaded('editor', fn () => $this->editor, null)),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }

    /** @return array{id: int, name: string}|null */
    private static function person(mixed $user): ?array
    {
        return $user instanceof User ? ['id' => $user->id, 'name' => $user->name] : null;
    }
}
