<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('staff_members', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->restrictOnDelete();
            $table->foreignId('teacher_id')->nullable()->unique()->constrained('users')->restrictOnDelete();
            $table->string('name');
            $table->string('job_title')->nullable();
            $table->string('id_lector', 14)->nullable();
            $table->timestamp('pin_assigned_at')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->unique(['school_id', 'id_lector']);
        });

        Schema::table('adms_events', function (Blueprint $table) {
            $table->foreignId('staff_member_id')->nullable()->constrained()->restrictOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('adms_events', function (Blueprint $table) {
            $table->dropConstrainedForeignId('staff_member_id');
        });
        Schema::dropIfExists('staff_members');
    }
};
