<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Fixes a NULL-logic gap in the Phase 3 check: with exactly one of the two
     * coordinates NULL, "latitude BETWEEN … AND longitude BETWEEN …" evaluates
     * to NULL, which a CHECK treats as satisfied — so half a location could be
     * stored. The new check requires both or neither. A half location is
     * unusable (no position), so any such row is cleared rather than kept.
     */
    public function up(): void
    {
        DB::statement('UPDATE factories SET latitude = NULL, longitude = NULL WHERE (latitude IS NULL) <> (longitude IS NULL)');
        DB::statement('ALTER TABLE factories DROP CONSTRAINT factories_coordinates_check');
        DB::statement('ALTER TABLE factories ADD CONSTRAINT factories_coordinates_check CHECK (
            (latitude IS NULL) = (longitude IS NULL)
            AND (latitude IS NULL OR (latitude BETWEEN -90 AND 90 AND longitude BETWEEN -180 AND 180)))');
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE factories DROP CONSTRAINT factories_coordinates_check');
        DB::statement('ALTER TABLE factories ADD CONSTRAINT factories_coordinates_check CHECK (
            (latitude IS NULL AND longitude IS NULL)
            OR (latitude BETWEEN -90 AND 90 AND longitude BETWEEN -180 AND 180))');
    }
};
