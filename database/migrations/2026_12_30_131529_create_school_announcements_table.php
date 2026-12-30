<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('school_announcements', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('created_by_name');
            $table->uuid('request_id');
            $table->string('title', 100);
            $table->text('message');
            $table->json('course_ids');
            $table->json('course_names');
            $table->unsignedInteger('recipient_count')->default(0);
            $table->string('push_status')->default('pending');
            $table->unsignedInteger('push_sent')->default(0);
            $table->unsignedInteger('push_failed')->default(0);
            $table->timestamp('processing_started_at')->nullable();
            $table->timestamp('processed_at')->nullable();
            $table->timestamps();
            $table->unique(['school_id', 'request_id']);
            $table->index(['push_status', 'processing_started_at']);
        });

        Schema::create('guardian_school_announcement', function (Blueprint $table): void {
            $table->foreignId('school_announcement_id')->constrained()->cascadeOnDelete();
            $table->foreignId('guardian_id')->constrained()->cascadeOnDelete();
            $table->primary(['school_announcement_id', 'guardian_id']);
            $table->index('guardian_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('guardian_school_announcement');
        Schema::dropIfExists('school_announcements');
    }
};
