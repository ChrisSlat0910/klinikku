<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

return new class extends Migration
{
    public function up(): void
    {
        DB::transaction(function (): void {
            $frontDesk = Role::where('name', 'front_desk')->where('guard_name', 'web')->whereNull('clinic_id')->firstOrFail();
            foreach (['billing.view', 'billing.process'] as $name) {
                $frontDesk->givePermissionTo(Permission::firstOrCreate(['name' => $name, 'guard_name' => 'web']));
            }

            $cashier = Role::where('name', 'kasir')->where('guard_name', 'web')->whereNull('clinic_id')->first();
            if (! $cashier) {
                return;
            }

            $table = config('permission.table_names.model_has_roles');
            DB::table($table)->insertOrIgnoreUsing(['role_id', 'model_type', 'model_id'], DB::table($table)
                ->selectRaw('? AS role_id, model_type, model_id', [$frontDesk->id])->where('role_id', $cashier->id));
            $cashier->delete();
        });
    }

    public function down(): void
    {
        throw new LogicException('Restore the role assignments from backup before reverting the cashier consolidation.');
    }
};
