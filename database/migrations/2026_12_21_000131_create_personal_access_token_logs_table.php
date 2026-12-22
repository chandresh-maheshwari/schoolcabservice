<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('personal_access_token_logs', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('personal_access_token_id');
            $table->string('action', 100);
            $table->text('message');
            $table->unsignedBigInteger('performed_by')->nullable();
            $table->string('performed_by_type', 50);
            $table->json('old_values')->nullable();
            $table->json('new_values')->nullable();
            $table->string('source', 50);
            $table->timestamps();

            $table->index(['performed_by_type', 'performed_by'], 'personal_access_token_logs_actor_idx');
            $table->index(['action', 'created_at'], 'personal_access_token_logs_action_idx');
            $table->index('created_at', 'personal_access_token_logs_time_idx');
            $table->index(['personal_access_token_id', 'created_at'], 'personal_access_token_logs_record_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('personal_access_token_logs');
    }
};
