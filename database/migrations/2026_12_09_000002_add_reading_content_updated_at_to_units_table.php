<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // FR-L39, AC-70: record future reading changes without inventing timestamps for legacy content.
    public function up(): void
    {
        Schema::table('units', function (Blueprint $table) {
            $table->timestamp('reading_content_updated_at')->nullable();
        });
    }

    // FR-L39, AC-70: rollback drops only the added nullable timestamp.
    public function down(): void
    {
        Schema::table('units', function (Blueprint $table) {
            $table->dropColumn('reading_content_updated_at');
        });
    }
};
