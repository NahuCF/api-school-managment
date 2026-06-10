<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('charge_concepts', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('tenant_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('code')->nullable();
            $table->string('kind');
            $table->string('sat_product_key')->default('86121500');
            $table->boolean('iedu_eligible')->default(false);
            $table->boolean('taxable')->default(false);
            $table->boolean('active')->default(true);
            $table->timestamps();
        });

        Schema::create('fee_schedules', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUlid('charge_concept_id')->constrained()->cascadeOnDelete();
            $table->string('cycle');
            $table->string('level');
            $table->string('grade')->nullable();
            $table->bigInteger('amount_cents');
            $table->unsignedTinyInteger('due_day')->default(10);
            $table->unsignedTinyInteger('early_payment_before_day')->nullable();
            $table->unsignedSmallInteger('early_payment_discount_bp')->nullable();
            $table->boolean('active')->default(true);
            $table->timestamps();
            $table->index(['tenant_id', 'cycle', 'level']);
        });

        Schema::create('scholarships', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUlid('student_id')->constrained()->cascadeOnDelete();
            $table->foreignUlid('charge_concept_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('kind');
            $table->string('type');
            $table->bigInteger('value');
            $table->string('reason')->nullable();
            $table->date('starts_on')->nullable();
            $table->date('ends_on')->nullable();
            $table->boolean('active')->default(true);
            $table->timestamps();
        });

        Schema::create('late_fee_rules', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUlid('charge_concept_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('type');
            $table->bigInteger('value');
            $table->unsignedTinyInteger('grace_days')->default(0);
            $table->boolean('active')->default(true);
            $table->timestamps();
        });

        Schema::create('payment_plans', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUlid('student_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->bigInteger('total_cents');
            $table->string('status')->default('active');
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('charges', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUlid('student_id')->constrained()->cascadeOnDelete();
            $table->foreignUlid('charge_concept_id')->constrained()->cascadeOnDelete();
            $table->foreignUlid('fee_schedule_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignUlid('payment_plan_id')->nullable()->constrained()->nullOnDelete();
            $table->string('description');
            $table->string('period')->nullable();
            $table->bigInteger('amount_cents');
            $table->bigInteger('discount_cents')->default(0);
            $table->bigInteger('late_fee_cents')->default(0);
            $table->bigInteger('paid_cents')->default(0);
            $table->string('status')->default('pending');
            $table->date('due_date');
            $table->timestamp('late_fee_applied_at')->nullable();
            $table->timestamps();
            $table->index(['tenant_id', 'status', 'due_date']);
            $table->index(['tenant_id', 'student_id', 'status']);
            $table->index(['tenant_id', 'period']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('charges');
        Schema::dropIfExists('payment_plans');
        Schema::dropIfExists('late_fee_rules');
        Schema::dropIfExists('scholarships');
        Schema::dropIfExists('fee_schedules');
        Schema::dropIfExists('charge_concepts');
    }
};
