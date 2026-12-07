<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('product_models', function (Blueprint $table) {
            $table->id();
            $table->foreignId('brand_id')->constrained()->cascadeOnDelete();
            $table->string('sku', 60);
            $table->string('name');
            $table->string('category')->nullable();
            $table->string('image_path')->nullable();
            $table->text('description')->nullable();
            $table->unsignedSmallInteger('warranty_months')->default(12);
            $table->date('launch_date')->nullable();
            $table->string('serial_validation', 10)->default('none');
            $table->string('serial_pattern')->nullable();
            $table->string('serial_hint')->nullable();
            $table->char('public_token', 32)->unique();
            $table->boolean('is_registrable')->default(true);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->unique(['brand_id', 'sku']);
        });

        Schema::create('serial_imports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('brand_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('staff_users')->nullOnDelete();
            $table->string('file_path')->nullable();
            $table->string('status', 15)->default('preview');
            $table->unsignedInteger('rows_total')->default(0);
            $table->unsignedInteger('rows_ok')->default(0);
            $table->unsignedInteger('rows_error')->default(0);
            $table->json('errors')->nullable();
            $table->timestamps();
        });

        Schema::create('serial_numbers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('brand_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_model_id')->constrained()->cascadeOnDelete();
            $table->foreignId('serial_import_id')->nullable()->constrained()->nullOnDelete();
            $table->string('serial', 80);
            $table->string('batch', 40)->nullable()->index();
            $table->date('manufactured_at')->nullable();
            $table->char('unit_token', 32)->nullable()->unique();
            $table->string('status', 12)->default('available');
            $table->timestamps();
            $table->unique(['brand_id', 'serial']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('serial_numbers');
        Schema::dropIfExists('serial_imports');
        Schema::dropIfExists('product_models');
    }
};
