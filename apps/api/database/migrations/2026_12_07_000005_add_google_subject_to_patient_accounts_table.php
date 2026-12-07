<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('patient_accounts', function (Blueprint $table): void {
            $table->string('google_subject')->nullable()->unique();
        });
    }

    public function down(): void
    {
        Schema::table('patient_accounts', function (Blueprint $table): void {
            $table->dropUnique(['google_subject']);
            $table->dropColumn('google_subject');
        });
    }
};
