<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('problem_categories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('brand_id')->constrained()->cascadeOnDelete();
            $table->string('label');
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('claims', function (Blueprint $table) {
            $table->id();
            $table->foreignId('brand_id')->constrained()->cascadeOnDelete();
            $table->string('number', 20);
            $table->foreignId('warranty_id')->constrained()->cascadeOnDelete();
            $table->foreignId('buyer_id')->constrained()->cascadeOnDelete();
            $table->foreignId('problem_category_id')->nullable()->constrained()->nullOnDelete();
            $table->text('description');
            $table->date('failure_date');
            $table->boolean('in_warranty')->default(true);
            $table->string('status', 15)->index();
            $table->string('resolution', 25)->nullable();
            $table->foreignId('service_center_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('assigned_user_id')->nullable()->constrained('staff_users')->nullOnDelete();
            $table->timestamp('first_response_at')->nullable();
            $table->timestamp('closed_at')->nullable();
            $table->timestamps();
            $table->unique(['brand_id', 'number']);
        });

        Schema::create('claim_attachments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('claim_id')->constrained()->cascadeOnDelete();
            $table->foreignId('claim_message_id')->nullable()->index();
            $table->string('uploaded_by_type', 10);
            $table->unsignedBigInteger('uploaded_by_id')->nullable();
            $table->string('path');
            $table->string('mime', 60);
            $table->unsignedInteger('size');
            $table->timestamps();
        });

        Schema::create('claim_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('claim_id')->constrained()->cascadeOnDelete();
            $table->string('author_type', 10);
            $table->unsignedBigInteger('author_id')->nullable();
            $table->text('body');
            $table->string('visibility', 10)->default('public');
            $table->timestamps();
        });

        Schema::create('claim_status_history', function (Blueprint $table) {
            $table->id();
            $table->foreignId('claim_id')->constrained()->cascadeOnDelete();
            $table->string('actor_type', 10);
            $table->unsignedBigInteger('actor_id')->nullable();
            $table->string('from_status', 15)->nullable();
            $table->string('to_status', 15);
            $table->text('note')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('claim_status_history');
        Schema::dropIfExists('claim_messages');
        Schema::dropIfExists('claim_attachments');
        Schema::dropIfExists('claims');
        Schema::dropIfExists('problem_categories');
    }
};
