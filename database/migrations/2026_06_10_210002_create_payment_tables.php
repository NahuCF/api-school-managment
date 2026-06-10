<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('caja_sessions', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUlid('opened_by')->constrained('users')->cascadeOnDelete();
            $table->foreignUlid('closed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('opened_at');
            $table->timestamp('closed_at')->nullable();
            $table->bigInteger('opening_cents')->default(0);
            $table->bigInteger('expected_cents')->nullable();
            $table->bigInteger('counted_cents')->nullable();
            $table->bigInteger('difference_cents')->nullable();
            $table->string('status')->default('open');
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('payments', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUlid('family_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignUlid('student_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignUlid('caja_session_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignUlid('received_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('method');
            $table->string('channel');
            $table->bigInteger('amount_cents');
            $table->string('currency', 3)->default('MXN');
            $table->string('reference')->nullable();
            $table->string('processor')->nullable();
            $table->string('processor_payment_id')->nullable();
            $table->string('status')->default('completed');
            $table->timestamp('paid_at');
            $table->jsonb('metadata')->nullable();
            $table->timestamps();
            $table->index(['tenant_id', 'paid_at']);
            $table->index(['tenant_id', 'status']);
        });

        Schema::create('payment_allocations', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUlid('payment_id')->constrained()->cascadeOnDelete();
            $table->foreignUlid('charge_id')->constrained()->cascadeOnDelete();
            $table->bigInteger('amount_cents');
            $table->timestamps();
        });

        Schema::create('payment_links', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUlid('family_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignUlid('student_id')->nullable()->constrained()->nullOnDelete();
            $table->jsonb('charge_ids');
            $table->string('processor');
            $table->string('external_id')->nullable();
            $table->string('url')->nullable();
            $table->bigInteger('amount_cents');
            $table->string('status')->default('pending');
            $table->foreignUlid('payment_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('expires_at')->nullable();
            $table->timestamps();
        });

        Schema::create('webhook_events', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('tenant_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('processor');
            $table->string('external_id');
            $table->string('type');
            $table->jsonb('payload');
            $table->string('status')->default('received');
            $table->text('error')->nullable();
            $table->timestamp('processed_at')->nullable();
            $table->timestamps();
            $table->unique(['processor', 'external_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('webhook_events');
        Schema::dropIfExists('payment_links');
        Schema::dropIfExists('payment_allocations');
        Schema::dropIfExists('payments');
        Schema::dropIfExists('caja_sessions');
    }
};
