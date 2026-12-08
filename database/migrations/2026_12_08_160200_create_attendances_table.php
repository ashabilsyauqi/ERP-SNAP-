<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('attendances')) {
            Schema::create('attendances', function (Blueprint $table) {
                $table->id();
                $table->foreignId('employee_id')->constrained('employees')->onDelete('cascade');
                $table->foreignId('branch_id')->constrained('branches')->onDelete('cascade');
                $table->date('attendance_date');

                // Clock In
                $table->timestamp('clock_in_at')->nullable();
                $table->string('clock_in_photo_path')->nullable();
                $table->decimal('clock_in_lat', 10, 7)->nullable();
                $table->decimal('clock_in_lng', 10, 7)->nullable();
                $table->integer('clock_in_distance_m')->nullable();
                $table->decimal('clock_in_face_score', 5, 2)->nullable();
                $table->foreignId('clock_in_by')->nullable()->constrained('users')->nullOnDelete();

                // Clock Out
                $table->timestamp('clock_out_at')->nullable();
                $table->string('clock_out_photo_path')->nullable();
                $table->decimal('clock_out_lat', 10, 7)->nullable();
                $table->decimal('clock_out_lng', 10, 7)->nullable();
                $table->integer('clock_out_distance_m')->nullable();
                $table->decimal('clock_out_face_score', 5, 2)->nullable();
                $table->foreignId('clock_out_by')->nullable()->constrained('users')->nullOnDelete();

                // Summary & Tracking
                $table->integer('work_duration_minutes')->nullable();
                $table->string('status', 30)->default('clocked_in');
                $table->text('notes')->nullable();
                $table->timestamps();
                $table->softDeletes();

                $table->index(['branch_id', 'attendance_date']);
                $table->index(['employee_id', 'attendance_date']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('attendances');
    }
};
