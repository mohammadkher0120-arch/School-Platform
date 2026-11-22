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
        Schema::create('students', function (Blueprint $table) {
            $table->id();

            // Optional 1-to-1 linkage to users authentication account
            $table->foreignId('user_id')->nullable()->unique()->constrained('users')->nullOnDelete();

            // Permanent academic student number (strictly reserved even after soft deletion)
            $table->string('student_number', 50)->unique();

            // Student naming (independent of users table)
            $table->string('name_ar', 255);
            $table->string('name_en', 255)->nullable();

            // Official identification (optional, unique, allows multiple NULLs, reserved after soft delete)
            $table->string('national_id', 50)->nullable()->unique();

            // Demographics & Civil Data
            $table->string('gender', 20)->nullable();
            $table->date('birth_date')->nullable();
            $table->string('birth_place', 150)->nullable();
            $table->string('nationality', 100)->nullable();

            // Institutional Lifecycle Data
            $table->date('admission_date')->nullable();
            $table->string('status', 30)->default('active');

            // Audit Timestamps with Timezone (PostgreSQL TIMESTAMPTZ)
            $table->timestampTz('created_at')->useCurrent();
            $table->timestampTz('updated_at')->useCurrent();
            $table->softDeletesTz();
        });

        // Basic Check Constraints
        DB::statement("ALTER TABLE students ADD CONSTRAINT chk_students_gender CHECK (gender IS NULL OR gender IN ('male', 'female'));");
        DB::statement("ALTER TABLE students ADD CONSTRAINT chk_students_status CHECK (status IN ('active', 'graduated', 'transferred_out', 'withdrawn', 'suspended'));");
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('students');
    }
};
