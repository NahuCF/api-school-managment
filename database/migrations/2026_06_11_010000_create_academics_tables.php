<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('subjects', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('tenant_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('level');
            $table->string('grade')->nullable();
            $table->boolean('active')->default(true);
            $table->timestamps();
        });

        Schema::create('attendance_records', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUlid('student_id')->constrained()->cascadeOnDelete();
            $table->foreignUlid('registered_by')->nullable()->constrained('users')->nullOnDelete();
            $table->date('date');
            $table->string('status');
            $table->string('notes')->nullable();
            $table->timestamps();
            $table->unique(['student_id', 'date']);
            $table->index(['tenant_id', 'date']);
        });

        Schema::create('grade_entries', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUlid('student_id')->constrained()->cascadeOnDelete();
            $table->foreignUlid('subject_id')->constrained()->cascadeOnDelete();
            $table->foreignUlid('graded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('term');
            $table->decimal('score', 5, 2);
            $table->text('comments')->nullable();
            $table->timestamps();
            $table->unique(['student_id', 'subject_id', 'term']);
        });

        Schema::create('assignments', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUlid('subject_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignUlid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('title');
            $table->text('description')->nullable();
            $table->string('level');
            $table->string('grade')->nullable();
            $table->string('group')->nullable();
            $table->date('due_date');
            $table->timestamps();
            $table->index(['tenant_id', 'due_date']);
        });

        Schema::create('school_events', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('tenant_id')->constrained()->cascadeOnDelete();
            $table->string('title');
            $table->text('description')->nullable();
            $table->string('type');
            $table->date('starts_on');
            $table->date('ends_on')->nullable();
            $table->string('audience')->default('all');
            $table->timestamps();
            $table->index(['tenant_id', 'starts_on']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('school_events');
        Schema::dropIfExists('assignments');
        Schema::dropIfExists('grade_entries');
        Schema::dropIfExists('attendance_records');
        Schema::dropIfExists('subjects');
    }
};
