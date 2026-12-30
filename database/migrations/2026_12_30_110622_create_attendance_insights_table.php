<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('schools', function (Blueprint $table): void {
            $table->json('attendance_insight_settings')->nullable();
        });
        Schema::create('attendance_insights', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('student_id')->constrained()->cascadeOnDelete();
            $table->date('as_of');
            $table->json('metrics');
            $table->json('flags');
            $table->timestamps();
            $table->unique(['school_id', 'student_id', 'as_of']);
            $table->index(['school_id', 'as_of']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('attendance_insights');
        Schema::table('schools', function (Blueprint $table): void {
            $table->dropColumn('attendance_insight_settings');
        });
    }
};
