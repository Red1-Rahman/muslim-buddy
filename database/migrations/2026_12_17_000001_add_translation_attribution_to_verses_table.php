<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('verses', function (Blueprint $table) {
            $table->unsignedInteger('translation_source_id')->nullable()->after('translation_english');
            $table->string('translation_source_name')->nullable()->after('translation_source_id');
        });
    }

    public function down(): void
    {
        Schema::table('verses', function (Blueprint $table) {
            $table->dropColumn(['translation_source_id', 'translation_source_name']);
        });
    }
};
