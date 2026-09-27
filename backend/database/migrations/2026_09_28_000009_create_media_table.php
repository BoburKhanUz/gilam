<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // File metadata only; bytes live in private S3-compatible storage (D5).
        // Access is authorized through the owning record (logo, item photos,
        // expense receipts, avatars).
        Schema::create('media', function (Blueprint $table) {
            $table->id();
            $table->string('model_type');
            $table->unsignedBigInteger('model_id');
            $table->string('collection', 32);
            $table->string('disk', 32);
            $table->string('path', 500)->unique();
            $table->string('original_name')->nullable();
            $table->string('mime_type', 100);
            $table->bigInteger('size_bytes');
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamps();

            $table->index(['model_type', 'model_id', 'collection']);
        });
        DB::statement('ALTER TABLE media ADD CONSTRAINT media_size_check CHECK (size_bytes > 0)');
    }

    public function down(): void
    {
        Schema::dropIfExists('media');
    }
};
