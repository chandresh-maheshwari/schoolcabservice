<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Attribution only. This reference never grants access to a resource.
        Schema::create('mobile_activity_sessions', function (Blueprint $table) {
            $table->char('digest', 64)->primary();
            $table->unsignedBigInteger('user_id')->index();
            $table->string('actor_type', 32);
            $table->dateTime('expires_at')->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mobile_activity_sessions');
    }
};
