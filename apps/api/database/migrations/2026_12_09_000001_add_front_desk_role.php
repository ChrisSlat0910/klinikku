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
            $role = Role::firstOrCreate(['name' => 'front_desk', 'guard_name' => 'web', 'clinic_id' => null]);
            $permissions = collect(['queue.view', 'queue.register', 'queue.call'])
                ->map(fn (string $name) => Permission::firstOrCreate(['name' => $name, 'guard_name' => 'web']));

            $role->syncPermissions($permissions);
        });
    }

    public function down(): void
    {
        Role::where('name', 'front_desk')->where('guard_name', 'web')->whereNull('clinic_id')->first()?->delete();
    }
};
