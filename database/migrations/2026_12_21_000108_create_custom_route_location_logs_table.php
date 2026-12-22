<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('custom_route_location_logs', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('custom_route_location_id');
            $table->string('action', 100);
            $table->text('message');
            $table->unsignedBigInteger('performed_by')->nullable();
            $table->string('performed_by_type', 50);
            $table->json('old_values')->nullable();
            $table->json('new_values')->nullable();
            $table->string('source', 50);
            $table->timestamps();

            $table->index(['performed_by_type', 'performed_by'], 'custom_route_location_logs_actor_idx');
            $table->index(['action', 'created_at'], 'custom_route_location_logs_action_idx');
            $table->index('created_at', 'custom_route_location_logs_time_idx');
            $table->index(['custom_route_location_id', 'created_at'], 'custom_route_location_logs_record_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('custom_route_location_logs');
    }
};
