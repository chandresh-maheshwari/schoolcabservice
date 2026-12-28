<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void
    {
        $this->shift(330);
    }

    public function down(): void
    {
        $this->shift(-330);
    }

    private function shift(int $minutes): void
    {
        $values = [];
        foreach (['created_at', 'updated_at', 'expires_at', 'refresh_expires_at'] as $column) {
            $values[$column] = DB::raw(DB::getDriverName() === 'sqlite'
                ? "datetime($column, '$minutes minutes')"
                : "DATE_ADD($column, INTERVAL $minutes MINUTE)");
        }
        DB::table('jwt_tokens')->update($values);
    }
};
