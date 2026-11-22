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
        Schema::create('guardian_student', function (Blueprint $table) {
            $table->id();

            // Foreign Keys to respective entity tables
            $table->foreignId('guardian_id')->constrained('guardians')->restrictOnDelete();
            $table->foreignId('student_id')->constrained('students')->restrictOnDelete();

            // Relationship categorization (e.g., father, mother, legal_guardian, brother, uncle)
            $table->string('relationship_type', 50);

            // Operational & Communication Flags (defaulting strictly to false for security)
            $table->boolean('is_primary_contact')->default(false);
            $table->boolean('is_emergency_contact')->default(false);

            // Legal & Authorization Permissions (defaulting strictly to false for security)
            $table->boolean('has_custody')->default(false);
            $table->boolean('can_pickup')->default(false);

            // Administrative Status
            $table->boolean('is_active')->default(true);

            // Audit Timestamps with Timezone (PostgreSQL TIMESTAMPTZ)
            $table->timestampTz('created_at')->useCurrent();
            $table->timestampTz('updated_at')->useCurrent();

            // Prevent duplicate guardian-student pairing
            $table->unique(['guardian_id', 'student_id'], 'uq_guardian_student_pair');

            // Index for efficient reverse lookups (finding all guardians for a given student)
            $table->index('student_id', 'idx_guardian_student_student_id');
        });

        // Enforce at most one ACTIVE primary contact per student
        // Inactive records (is_active = false) or secondary contacts (is_primary_contact = false) are excluded.
        DB::statement('CREATE UNIQUE INDEX idx_guardian_student_single_active_primary ON guardian_student (student_id) WHERE is_primary_contact = true AND is_active = true;');
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('guardian_student');
    }
};
