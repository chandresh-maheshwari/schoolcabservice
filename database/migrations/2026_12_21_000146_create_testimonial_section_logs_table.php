<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('testimonial_section_logs', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('testimonial_section_id');
            $table->string('action', 100);
            $table->text('message');
            $table->unsignedBigInteger('performed_by')->nullable();
            $table->string('performed_by_type', 50);
            $table->json('old_values')->nullable();
            $table->json('new_values')->nullable();
            $table->string('source', 50);
            $table->timestamps();

            $table->index(['performed_by_type', 'performed_by'], 'testimonial_section_logs_actor_idx');
            $table->index(['action', 'created_at'], 'testimonial_section_logs_action_idx');
            $table->index('created_at', 'testimonial_section_logs_time_idx');
            $table->index(['testimonial_section_id', 'created_at'], 'testimonial_section_logs_record_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('testimonial_section_logs');
    }
};
