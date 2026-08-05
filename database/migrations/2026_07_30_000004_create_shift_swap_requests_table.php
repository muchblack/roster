<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('shift_swap_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('requesting_employee_id')->constrained('employees')->cascadeOnDelete();
            $table->foreignId('source_shift_id')->constrained('shifts')->cascadeOnDelete();
            $table->enum('mode', ['swap', 'reassign']);
            $table->foreignId('target_shift_id')->nullable()->constrained('shifts')->cascadeOnDelete();
            $table->date('target_date')->nullable();
            $table->enum('target_slot', ['morning', 'evening'])->nullable();
            $table->enum('status', ['pending', 'approved', 'rejected'])->default('pending');
            $table->foreignId('reviewed_by_employee_id')->nullable()->constrained('employees')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('shift_swap_requests');
    }
};
