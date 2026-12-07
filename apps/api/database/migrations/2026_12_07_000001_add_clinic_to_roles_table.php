<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('roles', function (Blueprint $table): void {
            $table->foreignId('clinic_id')->nullable()->constrained()->cascadeOnDelete();
        });

        $assignments = DB::table('model_has_roles')
            ->join('users', 'users.id', '=', 'model_has_roles.model_id')
            ->join('roles', 'roles.id', '=', 'model_has_roles.role_id')
            ->where('model_has_roles.model_type', 'App\\Models\\User')
            ->whereNotIn('roles.name', ['owner', 'dokter', 'dokter_pj', 'perawat', 'apoteker', 'kasir', 'analis', 'admin'])
            ->groupBy('model_has_roles.role_id')
            ->havingRaw('MIN(users.clinic_id) = MAX(users.clinic_id)')
            ->selectRaw('model_has_roles.role_id, MIN(users.clinic_id) AS clinic_id')
            ->get();

        foreach ($assignments as $assignment) {
            DB::table('roles')->where('id', $assignment->role_id)->update(['clinic_id' => $assignment->clinic_id]);
        }
    }

    public function down(): void
    {
        Schema::table('roles', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('clinic_id');
        });
    }
};
