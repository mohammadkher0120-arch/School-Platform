<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('guardians', function (Blueprint $table) {
            $table->id();

            // Optional 1-to-1 linkage to users authentication account
            $table->foreignId('user_id')->nullable()->unique()->constrained('users')->nullOnDelete();

            // Guardian Identity (independent of users table)
            $table->string('name_ar', 255);
            $table->string('name_en', 255)->nullable();

            // Official identification (optional, unique, allows multiple NULLs, reserved after soft delete)
            $table->string('national_id', 50)->nullable()->unique();

            // Contact Information (phones are non-unique to allow shared family numbers)
            $table->string('primary_phone', 50)->nullable();
            $table->string('secondary_phone', 50)->nullable();
            $table->string('email', 255)->nullable();

            // Background & Residence Information
            $table->string('occupation', 150)->nullable();
            $table->text('address')->nullable();

            // Operational Status
            $table->boolean('is_active')->default(true);

            // Audit Timestamps with Timezone (PostgreSQL TIMESTAMPTZ)
            $table->timestampTz('created_at')->useCurrent();
            $table->timestampTz('updated_at')->useCurrent();
            $table->softDeletesTz();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('guardians');
    }
};
