<?php

declare(strict_types=1);

namespace App\Domain\Expenses;

use App\Domain\Audit\AuditAction;
use App\Domain\Audit\AuditLogger;
use App\Domain\Media\SingleFileCollection;
use App\Models\Expense;
use App\Models\Media;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

/**
 * Factory expenses (BUSINESS_RULES §14): fixed categories, integer soʻm,
 * a business date, an optional private receipt. Deleting is a soft delete
 * (the row stays traceable; it leaves every figure). Every change is
 * audited — amounts and ids only, never URLs.
 */
final class ManageExpense
{
    public const RECEIPT = 'receipt';

    public function __construct(private readonly SingleFileCollection $files, private readonly AuditLogger $audit) {}

    /** @param array{category: string, amount: int, spent_on: string, description?: string|null} $data */
    public function create(User $actor, int $factoryId, array $data, ?UploadedFile $receipt = null): Expense
    {
        return DB::transaction(function () use ($actor, $factoryId, $data, $receipt) {
            $expense = new Expense;
            $expense->fill(self::fields($data));
            $expense->forceFill(['factory_id' => $factoryId, 'created_by' => $actor->id])->save();

            $this->audit->record($actor, AuditAction::EXPENSE_CREATED, $expense, [
                'category' => $expense->category->value, 'amount' => $expense->amount,
                'spent_on' => $expense->spent_on->format('Y-m-d'), 'receipt' => $receipt !== null,
            ], factoryId: $factoryId);

            if ($receipt !== null) {
                $this->storeReceipt($expense, $receipt, $actor, audit: false);
            }

            return $expense;
        });
    }

    /** @param array{category?: string, amount?: int, spent_on?: string, description?: string|null} $data */
    public function update(User $actor, Expense $expense, array $data): Expense
    {
        return DB::transaction(function () use ($actor, $expense, $data) {
            $expense->fill(self::fields($data));

            if ($expense->isDirty()) {
                $changes = AuditLogger::changes($expense);
                $expense->forceFill(['updated_by' => $actor->id])->save();
                $this->audit->record($actor, AuditAction::EXPENSE_UPDATED, $expense, ['changes' => $changes], factoryId: $expense->factory_id);
            }

            return $expense;
        });
    }

    public function delete(User $actor, Expense $expense): void
    {
        DB::transaction(function () use ($actor, $expense) {
            $expense->forceFill(['deleted_by' => $actor->id])->save();
            $expense->delete();

            $this->audit->record($actor, AuditAction::EXPENSE_DELETED, $expense, [
                'category' => $expense->category->value, 'amount' => $expense->amount, 'spent_on' => $expense->spent_on->format('Y-m-d'),
            ], factoryId: $expense->factory_id);
        });
    }

    public function replaceReceipt(User $actor, Expense $expense, UploadedFile $file): Media
    {
        return $this->storeReceipt($expense, $file, $actor, audit: true);
    }

    /** False when there was no receipt. */
    public function removeReceipt(User $actor, Expense $expense): bool
    {
        return $this->files->clear($expense, self::RECEIPT, fn () => $this->audit->record(
            $actor, AuditAction::EXPENSE_RECEIPT_REMOVED, $expense, [], factoryId: $expense->factory_id));
    }

    /** A short-lived signed URL (the bucket is private), or null. */
    public static function receiptUrl(Expense $expense): ?string
    {
        return SingleFileCollection::url($expense, self::RECEIPT);
    }

    private function storeReceipt(Expense $expense, UploadedFile $file, User $actor, bool $audit): Media
    {
        return $this->files->replace($expense, self::RECEIPT, "factories/{$expense->factory_id}/expenses/{$expense->id}", $file, $actor,
            function (Media $media) use ($audit, $actor, $expense) {
                if ($audit) {
                    $this->audit->record($actor, AuditAction::EXPENSE_RECEIPT_UPDATED, $expense,
                        ['mime_type' => $media->mime_type, 'size_bytes' => $media->size_bytes], factoryId: $expense->factory_id);
                }
            });
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private static function fields(array $data): array
    {
        return array_intersect_key($data, array_flip(['category', 'amount', 'spent_on', 'description']));
    }
}
