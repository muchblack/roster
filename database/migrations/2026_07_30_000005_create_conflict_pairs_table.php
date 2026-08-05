<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('conflict_pairs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_a_id')->constrained('employees')->cascadeOnDelete();
            $table->foreignId('employee_b_id')->constrained('employees')->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['employee_a_id', 'employee_b_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('conflict_pairs');
    }
};
