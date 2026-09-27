<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Status history carries its factory (tenant scoping, composite FK to the
     * order) and structured metadata, and is append-only in PostgreSQL
     * (docs/architecture/ORDER_MANAGEMENT.md §3).
     */
    public function up(): void
    {
        DB::statement('ALTER TABLE order_status_histories ADD COLUMN factory_id bigint NULL, ADD COLUMN metadata jsonb NOT NULL DEFAULT \'{}\'');
        DB::statement('UPDATE order_status_histories h SET factory_id = o.factory_id FROM orders o WHERE o.id = h.order_id');
        DB::statement('ALTER TABLE order_status_histories ALTER COLUMN factory_id SET NOT NULL');
        DB::statement('ALTER TABLE order_status_histories ADD CONSTRAINT order_status_histories_order_factory_foreign
            FOREIGN KEY (factory_id, order_id) REFERENCES orders (factory_id, id) ON DELETE RESTRICT');
        DB::statement('CREATE INDEX order_status_histories_factory_id_id_index ON order_status_histories (factory_id, id)');

        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION order_status_histories_append_only() RETURNS trigger LANGUAGE plpgsql AS $$
            BEGIN
                RAISE EXCEPTION 'Order status history is append-only.' USING ERRCODE = 'check_violation';
            END $$;

            CREATE TRIGGER order_status_histories_append_only BEFORE UPDATE OR DELETE ON order_status_histories
                FOR EACH ROW EXECUTE FUNCTION order_status_histories_append_only();
            SQL);
    }

    public function down(): void
    {
        DB::unprepared('DROP TRIGGER order_status_histories_append_only ON order_status_histories;
            DROP FUNCTION order_status_histories_append_only();');
        DB::statement('ALTER TABLE order_status_histories DROP CONSTRAINT order_status_histories_order_factory_foreign');
        DB::statement('DROP INDEX order_status_histories_factory_id_id_index');
        DB::statement('ALTER TABLE order_status_histories DROP COLUMN factory_id, DROP COLUMN metadata');
    }
};
