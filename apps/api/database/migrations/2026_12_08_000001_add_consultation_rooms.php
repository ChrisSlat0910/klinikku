<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('consultation_rooms', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('clinic_id')->constrained()->cascadeOnDelete();
            $table->string('name', 100);
            $table->boolean('is_active')->default(true);
            $table->unique(['clinic_id', 'name']);
            $table->timestamps();
        });

        Schema::table('queue_items', function (Blueprint $table): void {
            $table->foreignId('room_id')->nullable()->constrained('consultation_rooms')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('queue_items', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('room_id');
        });
        Schema::dropIfExists('consultation_rooms');
    }
};
