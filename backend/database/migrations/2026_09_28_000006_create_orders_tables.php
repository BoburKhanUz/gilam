<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const STATUSES = ['pending', 'accepted', 'pickup', 'received', 'measuring', 'washing', 'drying',
        'ready', 'delivering', 'completed', 'cancelled', 'rejected'];

    public function up(): void
    {
        // Orders are never deleted (cancellation is a status). All money is
        // whole UZS (bigint). Estimated and final figures are kept side by side.
        Schema::create('orders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('factory_id')->constrained('factories')->restrictOnDelete();
            $table->string('order_number', 32)->unique();
            $table->unsignedBigInteger('factory_customer_id');
            $table->enum('source', ['app', 'manual']);
            $table->enum('status', self::STATUSES)->default('pending');
            $table->boolean('pickup_required')->default(false);
            $table->boolean('delivery_required')->default(false);
            $table->jsonb('pickup_address')->nullable();
            $table->jsonb('delivery_address')->nullable();
            $table->foreignId('pickup_address_id')->nullable()->constrained('customer_addresses')->nullOnDelete();
            $table->foreignId('delivery_address_id')->nullable()->constrained('customer_addresses')->nullOnDelete();
            $table->text('customer_note')->nullable();
            $table->text('internal_note')->nullable();

            $table->bigInteger('estimated_subtotal')->default(0);
            $table->bigInteger('estimated_additional_total')->default(0);
            $table->bigInteger('estimated_delivery_total')->default(0);
            $table->bigInteger('estimated_discount')->default(0);
            $table->bigInteger('estimated_total')->default(0);

            $table->bigInteger('final_subtotal')->nullable();
            $table->bigInteger('final_additional_total')->nullable();
            $table->bigInteger('final_delivery_total')->nullable();
            $table->bigInteger('final_discount')->nullable();
            $table->bigInteger('final_total')->nullable();

            $table->enum('discount_type', ['fixed', 'percent'])->nullable();
            $table->bigInteger('discount_value')->nullable();

            $table->bigInteger('paid_amount')->default(0);
            // Negative = money owed back to the customer (refund due).
            $table->bigInteger('remaining_amount')->storedAs('COALESCE(final_total, estimated_total) - paid_amount');

            $table->timestamp('final_priced_at')->nullable();
            $table->foreignId('final_priced_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('completed_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->string('cancellation_reason', 500)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamps();

            // An order's customer record must belong to the same factory.
            $table->foreign(['factory_id', 'factory_customer_id'])->references(['factory_id', 'id'])->on('factory_customers')->restrictOnDelete();
            $table->unique(['factory_id', 'id']);
            $table->index('factory_customer_id');
            $table->index(['factory_id', 'status']);
            $table->index(['factory_id', 'created_at']);
            $table->index(['factory_id', 'completed_at']);
        });

        foreach ([
            'orders_amounts_check' => 'estimated_subtotal >= 0 AND estimated_additional_total >= 0 AND estimated_delivery_total >= 0
                AND estimated_discount >= 0 AND estimated_total >= 0 AND paid_amount >= 0',
            'orders_estimated_total_check' => 'estimated_total = estimated_subtotal + estimated_additional_total + estimated_delivery_total - estimated_discount',
            'orders_estimated_discount_check' => 'estimated_discount <= estimated_subtotal + estimated_additional_total',
            'orders_final_complete_check' => '(final_subtotal IS NULL AND final_additional_total IS NULL AND final_delivery_total IS NULL
                AND final_discount IS NULL AND final_total IS NULL AND final_priced_at IS NULL)
                OR (final_subtotal IS NOT NULL AND final_additional_total IS NOT NULL AND final_delivery_total IS NOT NULL
                AND final_discount IS NOT NULL AND final_total IS NOT NULL AND final_priced_at IS NOT NULL)',
            'orders_final_total_check' => 'final_total IS NULL OR (
                final_subtotal >= 0 AND final_additional_total >= 0 AND final_delivery_total >= 0 AND final_discount >= 0
                AND final_discount <= final_subtotal + final_additional_total
                AND final_total = final_subtotal + final_additional_total + final_delivery_total - final_discount)',
            'orders_discount_check' => '(discount_type IS NULL) = (discount_value IS NULL)
                AND (discount_value IS NULL OR (discount_value >= 0 AND (discount_type <> \'percent\' OR discount_value <= 10000)))',
        ] as $name => $expression) {
            DB::statement("ALTER TABLE orders ADD CONSTRAINT {$name} CHECK ({$expression})");
        }

        // Customer-facing numbers: GW-2026-000001 (App\Models\Order). Owned by
        // the column so it is dropped together with the table.
        DB::statement('CREATE SEQUENCE order_number_seq');
        DB::statement('ALTER SEQUENCE order_number_seq OWNED BY orders.order_number');

        Schema::create('order_items', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('factory_id');
            $table->unsignedBigInteger('order_id');
            $table->unsignedBigInteger('service_id');
            $table->unsignedBigInteger('service_price_id');
            $table->foreignId('parent_item_id')->nullable()->constrained('order_items')->cascadeOnDelete();

            // Snapshot of the service and its price when the item was added.
            $table->string('service_name', 120);
            $table->enum('kind', ['main', 'additional', 'delivery']);
            $table->enum('pricing_unit', ['sqm', 'piece', 'fixed']);
            $table->bigInteger('unit_price');

            $table->decimal('estimated_length', 8, 2)->nullable();
            $table->decimal('estimated_width', 8, 2)->nullable();
            $table->decimal('estimated_quantity', 12, 4);
            $table->bigInteger('estimated_amount');

            $table->decimal('final_length', 8, 2)->nullable();
            $table->decimal('final_width', 8, 2)->nullable();
            $table->decimal('final_quantity', 12, 4)->nullable();
            $table->bigInteger('final_amount')->nullable();
            $table->foreignId('measured_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('measured_at')->nullable();

            $table->string('notes', 1000)->nullable();
            $table->smallInteger('sort_order')->default(0);
            $table->timestamps();

            $table->foreign(['factory_id', 'order_id'])->references(['factory_id', 'id'])->on('orders')->restrictOnDelete();
            // The service must belong to the order's factory, and the price to that service.
            $table->foreign(['factory_id', 'service_id'])->references(['factory_id', 'id'])->on('services')->restrictOnDelete();
            $table->foreign(['service_id', 'service_price_id'])->references(['service_id', 'id'])->on('service_prices')->restrictOnDelete();
            $table->index('order_id');
            $table->index(['factory_id', 'service_id']);
        });

        foreach ([
            'order_items_values_check' => 'unit_price >= 0 AND estimated_quantity > 0 AND estimated_amount >= 0
                AND (final_quantity IS NULL OR final_quantity > 0) AND (final_amount IS NULL OR final_amount >= 0)
                AND (estimated_length IS NULL OR (estimated_length > 0 AND estimated_width > 0))
                AND (final_length IS NULL OR (final_length > 0 AND final_width > 0))',
            'order_items_dimensions_check' => '(estimated_length IS NULL) = (estimated_width IS NULL)
                AND (final_length IS NULL) = (final_width IS NULL)
                AND (pricing_unit = \'sqm\' OR (estimated_length IS NULL AND final_length IS NULL))',
            'order_items_area_check' => '(estimated_length IS NULL OR estimated_quantity = estimated_length * estimated_width)
                AND (final_length IS NULL OR final_quantity = final_length * final_width)',
            'order_items_amount_check' => 'estimated_amount = round(estimated_quantity * unit_price)
                AND (final_amount IS NULL OR final_amount = round(final_quantity * unit_price))',
            'order_items_final_complete_check' => '(final_quantity IS NULL) = (final_amount IS NULL)
                AND (final_quantity IS NULL) = (measured_at IS NULL)',
            'order_items_unit_check' => '(pricing_unit <> \'fixed\' OR (estimated_quantity = 1 AND (final_quantity IS NULL OR final_quantity = 1)))
                AND (pricing_unit <> \'piece\' OR (estimated_quantity = trunc(estimated_quantity) AND (final_quantity IS NULL OR final_quantity = trunc(final_quantity))))
                AND (pricing_unit <> \'sqm\' OR final_quantity IS NULL OR final_length IS NOT NULL)',
        ] as $name => $expression) {
            DB::statement("ALTER TABLE order_items ADD CONSTRAINT {$name} CHECK ({$expression})");
        }

        // Append-only lifecycle log; powers order tracking.
        Schema::create('order_status_histories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained('orders')->restrictOnDelete();
            $table->enum('from_status', self::STATUSES)->nullable();
            $table->enum('to_status', self::STATUSES);
            $table->foreignId('changed_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('note', 500)->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['order_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('order_status_histories');
        Schema::dropIfExists('order_items');
        Schema::dropIfExists('orders');
    }
};
