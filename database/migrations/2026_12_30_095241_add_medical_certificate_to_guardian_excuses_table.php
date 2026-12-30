<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('guardian_excuses', function (Blueprint $table): void {
            $table->string('certificate_path')->nullable();
            $table->string('certificate_mime')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('guardian_excuses', function (Blueprint $table): void {
            $table->dropColumn(['certificate_path', 'certificate_mime']);
        });
    }
};
