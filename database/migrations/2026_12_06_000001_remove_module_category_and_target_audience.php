<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // PS-04: remove obsolete module metadata while allowing rollback to restore nullable columns.
    public function up(): void
    {
        $columns = array_values(array_filter(
            ['category', 'target_audience'],
            fn (string $column): bool => Schema::hasColumn('modules', $column),
        ));

        if ($columns !== []) {
            Schema::table('modules', function (Blueprint $table) use ($columns): void {
                $table->dropColumn($columns);
            });
        }
    }

    public function down(): void
    {
        $columns = array_values(array_filter(
            ['category', 'target_audience'],
            fn (string $column): bool => ! Schema::hasColumn('modules', $column),
        ));

        if ($columns === []) {
            return;
        }

        Schema::table('modules', function (Blueprint $table) use ($columns): void {
            if (in_array('category', $columns, true)) {
                $table->string('category', 100)->nullable();
            }

            if (in_array('target_audience', $columns, true)) {
                $table->text('target_audience')->nullable();
            }
        });
    }
};
