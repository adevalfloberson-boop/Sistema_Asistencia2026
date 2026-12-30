<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('guardian_excuses', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('school_id')->constrained();
            $table->foreignId('student_id')->constrained();
            $table->foreignId('guardian_id')->constrained();
            $table->string('type');
            $table->date('starts_on');
            $table->date('ends_on')->nullable();
            $table->text('message');
            $table->string('voice_path');
            $table->string('voice_mime');
            $table->string('status')->default('pending');
            $table->string('reviewer_name')->nullable();
            $table->timestamp('reviewed_at')->nullable();
            $table->text('review_note')->nullable();
            $table->timestamps();
            $table->index(['student_id', 'status', 'starts_on', 'ends_on']);
            $table->index(['school_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('guardian_excuses');
    }
};
