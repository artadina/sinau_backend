<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // FR-L36, AC-63: preserve certificate snapshots independently of module publication state.
    public function up(): void
    {
        Schema::create('certificates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('module_id')->nullable()->constrained()->nullOnDelete();
            $table->enum('type', ['module', 'milestone']);
            $table->unsignedTinyInteger('milestone_key')->nullable();
            $table->string('certificate_number', 40)->unique();
            $table->string('verification_code', 64)->unique();
            $table->string('learner_name', 100);
            $table->string('module_title', 180);
            $table->timestamp('issued_at');
            $table->unique(['user_id', 'module_id']);
            $table->unique(['user_id', 'milestone_key']);
        });
    }

    // FR-L36, AC-63: rollback removes only the newly introduced certificate table.
    public function down(): void
    {
        Schema::dropIfExists('certificates');
    }
};
