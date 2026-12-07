<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('brands', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('slug')->unique();
            $table->string('logo_path')->nullable();
            $table->string('primary_color', 9)->default('#C2410C');
            $table->string('support_email')->nullable();
            $table->string('support_phone')->nullable();
            $table->string('website')->nullable();
            $table->text('warranty_terms_text')->nullable();
            $table->text('privacy_text')->nullable();
            $table->text('marketing_consent_text')->nullable();
            $table->json('alert_settings')->nullable();
            $table->unsignedInteger('registration_window_days')->default(365);
            $table->boolean('auto_approve')->default(true);
            $table->boolean('require_receipt')->default(true);
            $table->text('extension_offer_text')->nullable();
            $table->string('extension_offer_url')->nullable();
            $table->unsignedInteger('points_per_registration')->default(100);
            $table->unsignedInteger('points_expiry_months')->default(12);
            $table->timestamps();
        });

        Schema::create('service_centers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('brand_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('address')->nullable();
            $table->string('city')->nullable();
            $table->string('province')->nullable()->index();
            $table->string('phone')->nullable();
            $table->string('email')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('staff_users', function (Blueprint $table) {
            $table->id();
            $table->foreignId('brand_id')->constrained()->cascadeOnDelete();
            $table->foreignId('service_center_id')->nullable()->constrained()->nullOnDelete();
            $table->string('name');
            $table->string('email')->unique();
            $table->string('password');
            $table->string('role', 20);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('brand_sequences', function (Blueprint $table) {
            $table->id();
            $table->foreignId('brand_id')->constrained()->cascadeOnDelete();
            $table->string('name', 40);
            $table->unsignedSmallInteger('year');
            $table->unsignedInteger('value')->default(0);
            $table->timestamps();
            $table->unique(['brand_id', 'name', 'year']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('brand_sequences');
        Schema::dropIfExists('staff_users');
        Schema::dropIfExists('service_centers');
        Schema::dropIfExists('brands');
    }
};
