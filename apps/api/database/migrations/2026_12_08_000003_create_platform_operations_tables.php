<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('platform_settings', function (Blueprint $table): void {
            $table->id();
            $table->boolean('onboarding_enabled');
        });
        DB::table('platform_settings')->insert(['id' => 1, 'onboarding_enabled' => true]);

        Schema::create('platform_onboarding', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('slug')->unique();
            $table->string('clinic_type', 24);
            $table->string('timezone', 64);
            $table->string('owner_name');
            $table->string('owner_email')->unique();
            $table->string('status', 16);
            $table->foreignId('clinic_id')->nullable()->unique()->constrained()->restrictOnDelete();
            $table->foreignId('owner_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('invite_hash', 64)->nullable()->unique();
            $table->timestamp('invite_expires_at')->nullable();
            $table->timestamps();
        });

        Schema::create('platform_incidents', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('clinic_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('title', 160);
            $table->text('description');
            $table->string('severity', 16);
            $table->string('status', 16);
            $table->string('resolution', 500)->nullable();
            $table->timestamps();
        });

        Schema::create('platform_subscriptions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('clinic_id')->constrained()->restrictOnDelete();
            $table->string('plan', 100);
            $table->string('period', 7);
            $table->unsignedInteger('amount');
            $table->date('due_on');
            $table->string('status', 16);
            $table->string('payment_reference', 120)->nullable()->unique();
            $table->timestamp('paid_at')->nullable();
            $table->timestamps();
            $table->unique(['clinic_id', 'period']);
        });

        Schema::table('platform_audit_entries', function (Blueprint $table): void {
            $table->unsignedBigInteger('subject_id')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('platform_audit_entries', function (Blueprint $table): void {
            $table->dropColumn('subject_id');
        });
        Schema::dropIfExists('platform_subscriptions');
        Schema::dropIfExists('platform_incidents');
        Schema::dropIfExists('platform_onboarding');
        Schema::dropIfExists('platform_settings');
    }
};
