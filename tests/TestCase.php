<?php

namespace Tests;

use App\Models\Campus;
use App\Models\Permission;
use App\Models\User;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    /** A staff member with the given role, assigned to a campus, with optional individual permissions. */
    protected function staffMember(string $role, ?Campus $campus = null, array $permissions = []): User
    {
        $user = User::factory()->withRoles($role)->create();

        if ($campus) {
            $user->campuses()->attach($campus->id, ['is_primary' => true]);
        }
        if ($permissions) {
            $user->directPermissions()->sync(Permission::whereIn('key', $permissions)->pluck('id'));
        }

        return $user;
    }

    protected function campus(string $code = 'LK'): Campus
    {
        return Campus::where('code', $code)->firstOrFail();
    }
}
