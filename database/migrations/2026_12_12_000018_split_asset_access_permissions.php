<?php

use App\Models\User;
use App\Services\AssetAccess;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    public function up(): void
    {
        $registrar = app(PermissionRegistrar::class);
        $registrar->forgetCachedPermissions();
        $newPermissions = collect(array_keys(AssetAccess::PERMISSIONS));
        foreach ($newPermissions as $name) {
            Permission::findOrCreate($name, 'web');
        }
        $registrar->forgetCachedPermissions();

        $workflow = DB::table('approval_workflows')->where('request_type', 'asset')->first();
        $actors = DB::table('approval_workflow_steps')->where('approval_workflow_id', $workflow?->id)->pluck('actor')
            ->merge(DB::table('approval_request_steps as steps')->join('approval_requests as requests', 'requests.id', '=', 'steps.approval_request_id')
                ->where('requests.request_type', 'asset')->where('requests.status', 'pending')->pluck('steps.actor'));
        $roles = $actors->filter(fn (string $actor) => str_starts_with($actor, 'role:'))->map(fn (string $actor) => substr($actor, 5))
            ->merge(['Warehouse', 'Atasan']);
        $approvers = $actors->filter(fn (string $actor) => str_starts_with($actor, 'user:'))->map(fn (string $actor) => (int) substr($actor, 5))
            ->push($workflow?->fallback_approver_id)->filter();
        if ($actors->contains(fn (string $actor) => in_array($actor, ['manager', 'manager_2'], true))) {
            $approvers = $approvers->merge(DB::table('employees')->whereIn('id', DB::table('employees')->whereNotNull('manager_id')->select('manager_id'))
                ->whereNotNull('user_id')->pluck('user_id'));
        }

        Role::where('guard_name', 'web')->with('permissions')->each(function (Role $role) use ($roles, $newPermissions) {
            $permissions = $role->permissions->pluck('name');
            $grants = $permissions->flatMap(fn (string $name) => AssetAccess::LEGACY[$name] ?? [])->merge(array_keys(AssetAccess::OWN));
            if ($roles->contains($role->name) || $permissions->contains('approval.override')) {
                $grants->push('asset.requests.approve');
            }
            if ($role->name === 'Atasan') {
                $grants->push('asset.requests.view_team');
            }
            $role->givePermissionTo(($role->name === 'Super Admin' ? $newPermissions : $grants)->unique()->all());
        });

        User::with(['roles.permissions', 'permissions'])->each(function (User $user) use ($approvers) {
            $permissions = $user->permissions->pluck('name');
            $grants = $permissions->flatMap(fn (string $name) => AssetAccess::LEGACY[$name] ?? []);
            if ($approvers->contains($user->id) || $permissions->contains('approval.override')) {
                $grants->push('asset.requests.approve');
            }
            if ($user->roles->isEmpty() && $user->employee()->exists()) {
                $grants = $grants->merge(array_keys(AssetAccess::OWN));
            }
            $user->givePermissionTo($grants->unique()->all());
        });

        $registrar->forgetCachedPermissions();
    }

    public function down(): void
    {
        Permission::where('guard_name', 'web')->whereIn('name', array_diff(array_keys(AssetAccess::PERMISSIONS), ['asset.view']))->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
