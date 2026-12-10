<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // FR-L08, FR-L26: persist attempt activity time for learner module ordering.
    public function up(): void
    {
        Schema::table('test_attempts', function (Blueprint $table): void {
            $table->timestamp('last_activity_at')->nullable()->after('completed_at');
        });

        DB::table('test_attempts')
            ->whereNotNull('completed_at')
            ->update(['last_activity_at' => DB::raw('completed_at')]);
    }

    public function down(): void
    {
        Schema::table('test_attempts', function (Blueprint $table): void {
            $table->dropColumn('last_activity_at');
        });
    }
};
