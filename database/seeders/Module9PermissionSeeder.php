<?php

namespace Database\Seeders;

use App\Models\Permission;
use App\Models\Role;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class Module9PermissionSeeder extends Seeder
{
    public function run(): void
    {
        DB::transaction(function (): void {
            $permissions = collect([
                ['accounting.view', 'View accounting records'],
                ['accounting.post', 'Post accounting journals'],
                ['accounting.reverse', 'Reverse posted accounting journals'],
            ])->mapWithKeys(function (array $permission): array {
                [$slug, $name] = $permission;
                $record = Permission::query()->firstOrCreate(
                    ['slug' => $slug],
                    ['name' => $name, 'module' => 'accounts', 'description' => $name]
                );

                return [$slug => $record->id];
            });

            foreach (['business-owner', 'accounts-officer'] as $roleSlug) {
                Role::query()->where('slug', $roleSlug)->firstOrFail()
                    ->permissions()->syncWithoutDetaching($permissions->values()->all());
            }
        });
    }
}
