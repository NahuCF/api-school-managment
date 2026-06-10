<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('leads', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUlid('assigned_to')->nullable()->constrained('users')->nullOnDelete();
            $table->string('contact_name');
            $table->string('phone')->nullable();
            $table->string('email')->nullable();
            $table->string('student_name')->nullable();
            $table->string('level')->nullable();
            $table->string('grade')->nullable();
            $table->string('source')->nullable();
            $table->string('status')->default('nuevo');
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->index(['tenant_id', 'status']);
        });

        Schema::create('interviews', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUlid('lead_id')->constrained()->cascadeOnDelete();
            $table->timestamp('scheduled_at');
            $table->string('location')->nullable();
            $table->string('status')->default('scheduled');
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('enrollment_campaigns', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUlid('charge_concept_id')->nullable()->constrained()->nullOnDelete();
            $table->string('name');
            $table->string('cycle');
            $table->bigInteger('fee_cents');
            $table->date('deadline')->nullable();
            $table->text('contract_text')->nullable();
            $table->jsonb('required_documents')->nullable();
            $table->string('status')->default('draft');
            $table->timestamps();
        });

        Schema::create('enrollment_offers', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUlid('enrollment_campaign_id')->constrained()->cascadeOnDelete();
            $table->foreignUlid('student_id')->constrained()->cascadeOnDelete();
            $table->foreignUlid('charge_id')->nullable()->constrained()->nullOnDelete();
            $table->string('token')->unique();
            $table->string('status')->default('invited');
            $table->jsonb('form_data')->nullable();
            $table->timestamps();
            $table->unique(['enrollment_campaign_id', 'student_id']);
        });

        Schema::create('enrollment_documents', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUlid('enrollment_offer_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('path');
            $table->timestamps();
        });

        Schema::create('contract_acceptances', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUlid('enrollment_offer_id')->constrained()->cascadeOnDelete();
            $table->string('guardian_name');
            $table->string('ip')->nullable();
            $table->longText('contract_snapshot');
            $table->timestamp('accepted_at');
            $table->timestamps();
        });

        Schema::create('imports', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUlid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('type');
            $table->string('original_filename');
            $table->string('path');
            $table->jsonb('mapping')->nullable();
            $table->string('status')->default('pending');
            $table->unsignedInteger('total_rows')->default(0);
            $table->unsignedInteger('processed_rows')->default(0);
            $table->unsignedInteger('error_rows')->default(0);
            $table->jsonb('errors')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('imports');
        Schema::dropIfExists('contract_acceptances');
        Schema::dropIfExists('enrollment_documents');
        Schema::dropIfExists('enrollment_offers');
        Schema::dropIfExists('enrollment_campaigns');
        Schema::dropIfExists('interviews');
        Schema::dropIfExists('leads');
    }
};
