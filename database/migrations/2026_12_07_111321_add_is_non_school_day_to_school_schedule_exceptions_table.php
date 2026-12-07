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
        Schema::table('school_schedule_exceptions', function (Blueprint $table) {
            $table->time('exit_time')->nullable()->change();
            $table->boolean('is_non_school_day')->default(false)->after('exit_time');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('school_schedule_exceptions', function (Blueprint $table) {
            $table->dropColumn('is_non_school_day');
            $table->time('exit_time')->nullable(false)->change();
        });
    }
};
