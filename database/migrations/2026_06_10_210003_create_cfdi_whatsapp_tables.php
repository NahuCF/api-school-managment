<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cfdi_documents', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUlid('student_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignUlid('payment_id')->nullable()->constrained()->nullOnDelete();
            $table->ulid('related_cfdi_id')->nullable();
            $table->string('type');
            $table->string('status')->default('draft');
            $table->jsonb('charge_ids')->nullable();
            $table->string('receptor_rfc');
            $table->string('receptor_name');
            $table->string('receptor_zip')->nullable();
            $table->string('receptor_tax_regime')->nullable();
            $table->string('cfdi_use')->nullable();
            $table->string('series')->nullable();
            $table->string('folio')->nullable();
            $table->uuid('uuid')->nullable();
            $table->bigInteger('total_cents');
            $table->string('currency', 3)->default('MXN');
            $table->string('payment_form')->nullable();
            $table->string('payment_method')->nullable();
            $table->jsonb('iedu')->nullable();
            $table->jsonb('items')->nullable();
            $table->string('xml_path')->nullable();
            $table->string('pdf_path')->nullable();
            $table->text('error')->nullable();
            $table->timestamp('stamped_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->timestamps();
            $table->index(['tenant_id', 'type', 'status']);
        });

        Schema::table('cfdi_documents', function (Blueprint $table) {
            $table->foreign('related_cfdi_id')->references('id')->on('cfdi_documents')->nullOnDelete();
        });

        Schema::create('wa_templates', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('tenant_id')->constrained()->cascadeOnDelete();
            $table->string('key');
            $table->string('name');
            $table->text('body');
            $table->string('language', 5)->default('es');
            $table->string('status')->default('active');
            $table->string('external_id')->nullable();
            $table->timestamps();
            $table->unique(['tenant_id', 'key']);
        });

        Schema::create('wa_messages', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUlid('guardian_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignUlid('student_id')->nullable()->constrained()->nullOnDelete();
            $table->string('phone');
            $table->string('template_key')->nullable();
            $table->text('body');
            $table->string('direction')->default('out');
            $table->string('status')->default('queued');
            $table->string('external_id')->nullable();
            $table->text('error')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamps();
            $table->index(['tenant_id', 'status']);
        });

        Schema::create('reminder_rules', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('tenant_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->integer('offset_days');
            $table->string('template_key');
            $table->boolean('active')->default(true);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('reminder_rules');
        Schema::dropIfExists('wa_messages');
        Schema::dropIfExists('wa_templates');
        Schema::dropIfExists('cfdi_documents');
    }
};
