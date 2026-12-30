<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('attendance_insight_alerts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('student_id')->constrained()->cascadeOnDelete();
            $table->string('type');
            $table->date('starts_on');
            $table->date('last_seen_on');
            $table->date('resolved_on')->nullable();
            $table->unsignedInteger('days');
            $table->timestamps();
            $table->unique(['school_id', 'student_id', 'type', 'starts_on'], 'insight_alert_streak_unique');
            $table->index(['student_id', 'last_seen_on']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('attendance_insight_alerts');
    }
};
