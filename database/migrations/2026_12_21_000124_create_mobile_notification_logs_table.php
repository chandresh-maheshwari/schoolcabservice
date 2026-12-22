<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mobile_notification_logs', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('mobile_notification_id');
            $table->string('action', 100);
            $table->text('message');
            $table->unsignedBigInteger('performed_by')->nullable();
            $table->string('performed_by_type', 50);
            $table->json('old_values')->nullable();
            $table->json('new_values')->nullable();
            $table->string('source', 50);
            $table->timestamps();

            $table->index(['performed_by_type', 'performed_by'], 'mobile_notification_logs_actor_idx');
            $table->index(['action', 'created_at'], 'mobile_notification_logs_action_idx');
            $table->index('created_at', 'mobile_notification_logs_time_idx');
            $table->index(['mobile_notification_id', 'created_at'], 'mobile_notification_logs_record_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mobile_notification_logs');
    }
};
