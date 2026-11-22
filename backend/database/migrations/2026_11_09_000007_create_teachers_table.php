<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('teachers', function (Blueprint $table) {
            $table->id();

            // Optional 1-to-1 linkage to users authentication table
            $table->foreignId('user_id')->nullable()->unique()->constrained('users')->nullOnDelete();

            // Unique organizational employee identifier (strictly reserved even after soft deletion)
            $table->string('employee_number', 50)->unique();

            // Teacher naming (independent of users table)
            $table->string('name_ar', 255);
            $table->string('name_en', 255)->nullable();

            // Official identification (optional, unique, allows multiple NULLs, reserved after soft delete)
            $table->string('national_id', 50)->nullable()->unique();

            // Professional Profile
            $table->string('specialization', 150)->nullable();
            $table->string('qualification', 150)->nullable();
            $table->date('hire_date')->nullable();

            // Demographics
            $table->string('gender', 20)->nullable();
            $table->date('birth_date')->nullable();

            // Operational Status
            $table->boolean('is_active')->default(true);

            // Timestamps with Timezone (PostgreSQL TIMESTAMPTZ)
            $table->timestampTz('created_at')->useCurrent();
            $table->timestampTz('updated_at')->useCurrent();
            $table->softDeletesTz();
        });

        DB::statement("ALTER TABLE teachers ADD CONSTRAINT chk_teachers_gender CHECK (gender IS NULL OR gender IN ('male', 'female'));");
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('teachers');
    }
};
