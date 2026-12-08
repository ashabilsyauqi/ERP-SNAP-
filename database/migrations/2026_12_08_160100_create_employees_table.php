<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('employees')) {
            Schema::create('employees', function (Blueprint $table) {
                $table->id();
                $table->foreignId('branch_id')->constrained('branches')->onDelete('cascade');
                $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->string('employee_code', 30)->unique();
                $table->string('full_name');
                $table->string('position')->nullable();
                $table->string('department')->nullable();
                $table->string('employment_status', 30)->default('tetap');
                $table->date('join_date')->nullable();
                $table->string('phone', 30)->nullable();
                $table->string('nik', 30)->nullable();
                $table->text('address')->nullable();
                $table->string('bank_name', 60)->nullable();
                $table->string('bank_account_number', 60)->nullable();
                $table->string('bank_account_holder', 120)->nullable();
                $table->string('face_photo_path')->nullable();
                $table->longText('face_descriptors')->nullable();
                $table->timestamp('face_registered_at')->nullable();
                $table->foreignId('registered_by')->nullable()->constrained('users')->nullOnDelete();
                $table->boolean('is_active')->default(true);
                $table->timestamps();
                $table->softDeletes();

                $table->index(['branch_id', 'is_active']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('employees');
    }
};
