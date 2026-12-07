<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('patient_account_claims', function (Blueprint $table): void {
            $table->foreignId('patient_id')->constrained()->cascadeOnDelete();
            $table->primary('patient_id');
            $table->foreignId('verified_by')->constrained('users')->restrictOnDelete();
            $table->string('token_hash', 64)->unique();
            $table->timestamp('expires_at');
            $table->timestamp('used_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('patient_account_claims');
    }
};
