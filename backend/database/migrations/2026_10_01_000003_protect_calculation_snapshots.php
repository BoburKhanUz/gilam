<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Historical financial data is immutable in PostgreSQL itself, not only
     * in PHP (docs/architecture/PRICING_ENGINE.md §9):
     *  - an order item's price snapshot never changes;
     *  - once an order is finally priced, its items' measurements/amounts,
     *    its estimate, final totals, discount and minimum can never change;
     *  - an order's minimum-order snapshot never changes.
     */
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION order_items_snapshot_immutable() RETURNS trigger LANGUAGE plpgsql AS $$
            BEGIN
                IF (NEW.factory_id, NEW.order_id, NEW.service_id, NEW.service_price_id, NEW.service_name, NEW.kind, NEW.pricing_unit, NEW.unit_price)
                    IS DISTINCT FROM
                   (OLD.factory_id, OLD.order_id, OLD.service_id, OLD.service_price_id, OLD.service_name, OLD.kind, OLD.pricing_unit, OLD.unit_price) THEN
                    RAISE EXCEPTION 'The price snapshot of order item % is immutable.', OLD.id USING ERRCODE = 'check_violation';
                END IF;

                IF (NEW.estimated_length, NEW.estimated_width, NEW.estimated_quantity, NEW.estimated_amount,
                    NEW.final_length, NEW.final_width, NEW.final_quantity, NEW.final_amount)
                    IS DISTINCT FROM
                   (OLD.estimated_length, OLD.estimated_width, OLD.estimated_quantity, OLD.estimated_amount,
                    OLD.final_length, OLD.final_width, OLD.final_quantity, OLD.final_amount)
                   AND EXISTS (SELECT 1 FROM orders WHERE id = OLD.order_id AND final_priced_at IS NOT NULL) THEN
                    RAISE EXCEPTION 'Order item % belongs to a finally priced order and cannot change.', OLD.id USING ERRCODE = 'check_violation';
                END IF;

                RETURN NEW;
            END $$;

            CREATE TRIGGER order_items_snapshot_immutable BEFORE UPDATE ON order_items
                FOR EACH ROW EXECUTE FUNCTION order_items_snapshot_immutable();

            CREATE OR REPLACE FUNCTION orders_calculation_immutable() RETURNS trigger LANGUAGE plpgsql AS $$
            BEGIN
                IF NEW.minimum_order_amount IS DISTINCT FROM OLD.minimum_order_amount THEN
                    RAISE EXCEPTION 'The minimum-order snapshot of order % is immutable.', OLD.id USING ERRCODE = 'check_violation';
                END IF;

                IF OLD.final_priced_at IS NOT NULL AND
                   (NEW.estimated_subtotal, NEW.estimated_additional_total, NEW.estimated_delivery_total, NEW.estimated_discount,
                    NEW.estimated_minimum_adjustment, NEW.estimated_total,
                    NEW.final_subtotal, NEW.final_additional_total, NEW.final_delivery_total, NEW.final_discount,
                    NEW.final_minimum_adjustment, NEW.final_total, NEW.final_priced_at, NEW.final_priced_by,
                    NEW.discount_type, NEW.discount_value)
                    IS DISTINCT FROM
                   (OLD.estimated_subtotal, OLD.estimated_additional_total, OLD.estimated_delivery_total, OLD.estimated_discount,
                    OLD.estimated_minimum_adjustment, OLD.estimated_total,
                    OLD.final_subtotal, OLD.final_additional_total, OLD.final_delivery_total, OLD.final_discount,
                    OLD.final_minimum_adjustment, OLD.final_total, OLD.final_priced_at, OLD.final_priced_by,
                    OLD.discount_type, OLD.discount_value) THEN
                    RAISE EXCEPTION 'Order % is finally priced; its calculation is immutable.', OLD.id USING ERRCODE = 'check_violation';
                END IF;

                RETURN NEW;
            END $$;

            CREATE TRIGGER orders_calculation_immutable BEFORE UPDATE ON orders
                FOR EACH ROW EXECUTE FUNCTION orders_calculation_immutable();
            SQL);
    }

    public function down(): void
    {
        DB::unprepared('DROP TRIGGER orders_calculation_immutable ON orders;
            DROP FUNCTION orders_calculation_immutable();
            DROP TRIGGER order_items_snapshot_immutable ON order_items;
            DROP FUNCTION order_items_snapshot_immutable();');
    }
};
