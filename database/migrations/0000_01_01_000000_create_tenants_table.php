<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tenants', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->string('name');
            $table->string('legal_name')->nullable();
            $table->string('rfc')->nullable();
            $table->string('tax_regime')->nullable();
            $table->string('tax_zip_code')->nullable();
            $table->jsonb('rvoe_by_level')->nullable();
            $table->string('phone')->nullable();
            $table->string('email')->nullable();
            $table->string('address')->nullable();
            $table->string('school_cycle')->nullable();
            $table->string('csd_certificate_path')->nullable();
            $table->string('csd_key_path')->nullable();
            $table->text('csd_passphrase')->nullable();
            $table->timestamp('csd_uploaded_at')->nullable();
            $table->string('pac_driver')->default('fake');
            $table->string('payment_processor')->default('fake');
            $table->jsonb('processor_credentials')->nullable();
            $table->string('whatsapp_driver')->default('fake');
            $table->jsonb('whatsapp_credentials')->nullable();
            $table->jsonb('settings')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tenants');
    }
};
