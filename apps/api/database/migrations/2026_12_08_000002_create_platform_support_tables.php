<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('platform_operators', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('email')->unique();
            $table->string('password');
            $table->string('role', 24);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('support_tickets', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('clinic_id')->constrained()->restrictOnDelete();
            $table->string('reporter_type', 12);
            $table->unsignedBigInteger('reporter_id');
            $table->string('title', 160);
            $table->text('message');
            $table->string('status', 24)->default('open');
            $table->timestamps();
            $table->index(['reporter_type', 'reporter_id', 'clinic_id', 'updated_at'], 'support_tickets_reporter_lookup');
            $table->index(['status', 'updated_at']);
        });

        Schema::create('support_ticket_messages', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('support_ticket_id')->constrained()->restrictOnDelete();
            $table->foreignId('operator_id')->nullable()->constrained('platform_operators')->restrictOnDelete();
            $table->text('message');
            $table->boolean('internal')->default(false);
            $table->timestamps();
        });

        Schema::create('support_diagnostic_grants', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('support_ticket_id')->constrained()->restrictOnDelete();
            $table->foreignId('requested_by')->constrained('platform_operators')->restrictOnDelete();
            $table->foreignId('approved_by')->nullable()->constrained('platform_operators')->restrictOnDelete();
            $table->string('status', 24)->default('requested');
            $table->string('reason', 500);
            $table->timestamp('expires_at');
            $table->timestamps();
        });

        Schema::create('platform_audit_entries', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('operator_id')->constrained('platform_operators')->restrictOnDelete();
            $table->foreignId('support_ticket_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('grant_id')->nullable()->constrained('support_diagnostic_grants')->restrictOnDelete();
            $table->string('event', 48);
            $table->string('reason', 500)->nullable();
            $table->timestamp('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('platform_audit_entries');
        Schema::dropIfExists('support_diagnostic_grants');
        Schema::dropIfExists('support_ticket_messages');
        Schema::dropIfExists('support_tickets');
        Schema::dropIfExists('platform_operators');
    }
};
