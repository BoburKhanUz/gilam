<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Minimum order (docs/architecture/PRICING_ENGINE.md §6): the factory's
     * minimum is snapshotted on the order, and the top-up is its own figure
     * in both calculations. Existing orders were never charged a minimum:
     * snapshot 0, adjustment 0.
     */
    public function up(): void
    {
        DB::statement('ALTER TABLE orders
            ADD COLUMN minimum_order_amount bigint NOT NULL DEFAULT 0,
            ADD COLUMN estimated_minimum_adjustment bigint NOT NULL DEFAULT 0,
            ADD COLUMN final_minimum_adjustment bigint NULL');
        DB::statement('UPDATE orders SET final_minimum_adjustment = 0 WHERE final_total IS NOT NULL');

        foreach (['orders_estimated_total_check', 'orders_final_complete_check', 'orders_final_total_check'] as $check) {
            DB::statement("ALTER TABLE orders DROP CONSTRAINT {$check}");
        }

        foreach ([
            'orders_estimated_total_check' => 'estimated_total = estimated_subtotal + estimated_additional_total
                + estimated_delivery_total - estimated_discount + estimated_minimum_adjustment',
            'orders_final_complete_check' => '(final_subtotal IS NULL AND final_additional_total IS NULL AND final_delivery_total IS NULL
                AND final_discount IS NULL AND final_minimum_adjustment IS NULL AND final_total IS NULL AND final_priced_at IS NULL)
                OR (final_subtotal IS NOT NULL AND final_additional_total IS NOT NULL AND final_delivery_total IS NOT NULL
                AND final_discount IS NOT NULL AND final_minimum_adjustment IS NOT NULL AND final_total IS NOT NULL AND final_priced_at IS NOT NULL)',
            'orders_final_total_check' => 'final_total IS NULL OR (
                final_subtotal >= 0 AND final_additional_total >= 0 AND final_delivery_total >= 0 AND final_discount >= 0
                AND final_discount <= final_subtotal + final_additional_total
                AND final_total = final_subtotal + final_additional_total + final_delivery_total - final_discount + final_minimum_adjustment)',
            // A top-up only ever lifts the service charge exactly to the snapshotted minimum.
            'orders_minimum_check' => 'minimum_order_amount >= 0
                AND estimated_minimum_adjustment >= 0
                AND (estimated_minimum_adjustment = 0
                    OR estimated_subtotal + estimated_additional_total - estimated_discount + estimated_minimum_adjustment = minimum_order_amount)
                AND (final_minimum_adjustment IS NULL OR final_minimum_adjustment = 0
                    OR (final_minimum_adjustment > 0
                        AND final_subtotal + final_additional_total - final_discount + final_minimum_adjustment = minimum_order_amount))',
        ] as $name => $expression) {
            DB::statement("ALTER TABLE orders ADD CONSTRAINT {$name} CHECK ({$expression})");
        }
    }

    public function down(): void
    {
        foreach (['orders_minimum_check', 'orders_estimated_total_check', 'orders_final_complete_check', 'orders_final_total_check'] as $check) {
            DB::statement("ALTER TABLE orders DROP CONSTRAINT {$check}");
        }

        DB::statement('ALTER TABLE orders DROP COLUMN minimum_order_amount, DROP COLUMN estimated_minimum_adjustment, DROP COLUMN final_minimum_adjustment');

        foreach ([
            'orders_estimated_total_check' => 'estimated_total = estimated_subtotal + estimated_additional_total + estimated_delivery_total - estimated_discount',
            'orders_final_complete_check' => '(final_subtotal IS NULL AND final_additional_total IS NULL AND final_delivery_total IS NULL
                AND final_discount IS NULL AND final_total IS NULL AND final_priced_at IS NULL)
                OR (final_subtotal IS NOT NULL AND final_additional_total IS NOT NULL AND final_delivery_total IS NOT NULL
                AND final_discount IS NOT NULL AND final_total IS NOT NULL AND final_priced_at IS NOT NULL)',
            'orders_final_total_check' => 'final_total IS NULL OR (
                final_subtotal >= 0 AND final_additional_total >= 0 AND final_delivery_total >= 0 AND final_discount >= 0
                AND final_discount <= final_subtotal + final_additional_total
                AND final_total = final_subtotal + final_additional_total + final_delivery_total - final_discount)',
        ] as $name => $expression) {
            DB::statement("ALTER TABLE orders ADD CONSTRAINT {$name} CHECK ({$expression})");
        }
    }
};
