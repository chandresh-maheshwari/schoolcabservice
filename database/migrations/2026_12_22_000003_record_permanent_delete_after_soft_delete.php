<?php

use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        // Restore physical delete events without changing the source selection.
        (require __DIR__.'/2026_12_22_000001_skip_activity_on_deleted_record_cleanup.php')->down();
    }

    public function down(): void
    {
        (require __DIR__.'/2026_12_22_000001_skip_activity_on_deleted_record_cleanup.php')->up();
    }
};
