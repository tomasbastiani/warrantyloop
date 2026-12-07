<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('buyers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('brand_id')->constrained()->cascadeOnDelete();
            $table->string('email');
            $table->string('name')->nullable();
            $table->string('phone', 40)->nullable();
            $table->string('province')->nullable()->index();
            $table->string('city')->nullable();
            $table->timestamp('privacy_consent_at')->nullable();
            $table->boolean('marketing_consent')->default(false);
            $table->timestamp('marketing_consent_at')->nullable();
            $table->timestamp('last_login_at')->nullable();
            $table->timestamp('deleted_requested_at')->nullable();
            $table->timestamps();
            $table->unique(['brand_id', 'email']);
        });

        Schema::create('buyer_login_codes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('brand_id')->constrained()->cascadeOnDelete();
            $table->string('email')->index();
            $table->string('code_hash');
            $table->dateTime('expires_at'); // dateTime: MariaDB adds ON UPDATE to a NOT NULL timestamp
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->timestamp('used_at')->nullable();
            $table->string('ip_hash', 64)->nullable()->index();
            $table->timestamps();
        });

        Schema::create('warranties', function (Blueprint $table) {
            $table->id();
            $table->foreignId('brand_id')->constrained()->cascadeOnDelete();
            $table->foreignId('buyer_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_model_id')->constrained()->cascadeOnDelete();
            $table->foreignId('serial_number_id')->nullable()->constrained()->nullOnDelete();
            $table->string('serial', 80)->index();
            // = serial while the warranty is active/pending_review, NULL otherwise.
            // Enforces "one current warranty per serial and brand" at DB level.
            $table->string('serial_lock', 80)->nullable();
            $table->date('purchase_date');
            $table->string('retailer_name')->nullable();
            $table->string('retailer_city')->nullable();
            $table->string('receipt_path')->nullable();
            $table->char('receipt_sha256', 64)->nullable()->index();
            $table->string('status', 20)->index();
            $table->date('warranty_start');
            $table->date('warranty_end')->nullable()->index();
            $table->timestamp('registered_at')->nullable();
            $table->string('source', 10)->default('web');
            $table->json('review_flags')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('staff_users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->string('rejection_reason')->nullable();
            $table->timestamps();
            $table->unique(['brand_id', 'serial_lock']);
        });

        Schema::create('warranty_extensions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('warranty_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('months');
            $table->string('source', 20);
            $table->string('reference')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('staff_users')->nullOnDelete();
            $table->text('notes')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('warranty_extensions');
        Schema::dropIfExists('warranties');
        Schema::dropIfExists('buyer_login_codes');
        Schema::dropIfExists('buyers');
    }
};
