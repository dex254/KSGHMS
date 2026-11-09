<?php

namespace App\Console\Commands;

use App\Models\Campus;
use App\Models\Role;
use App\Models\User;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;

#[Signature('ksg:staff
    {email : Institutional email address}
    {--name= : Full name (required when creating)}
    {--role=* : Role key(s), e.g. system-administrator}
    {--campus=* : Campus code(s), e.g. LK. The first is the primary campus}
    {--staff-number= : Staff number}
    {--title= : Job title}
    {--department= : Department}
    {--deactivate : Deactivate the account}
    {--activate : Reactivate the account}')]
#[Description('Create or update a staff account and its roles and campuses')]
class ManageStaff extends Command
{
    public function handle(): int
    {
        $email = mb_strtolower(trim($this->argument('email')));

        if (Validator::make(['email' => $email], ['email' => 'email'])->fails()) {
            $this->error('Invalid email address.');

            return self::FAILURE;
        }

        $user = User::firstWhere('email', $email);

        if (! $user && ! $this->option('name')) {
            $this->error('New staff accounts need --name.');

            return self::FAILURE;
        }

        $user ??= new User(['email' => $email]);
        $user->fill(array_filter([
            'name' => $this->option('name'),
            'staff_number' => $this->option('staff-number'),
            'job_title' => $this->option('title'),
            'department' => $this->option('department'),
        ], fn ($v) => $v !== null));

        if ($this->option('deactivate')) {
            $user->is_active = false;
        } elseif ($this->option('activate') || ! $user->exists) {
            $user->is_active = true;
        }

        $user->save();

        if ($roleKeys = $this->option('role')) {
            $roles = Role::whereIn('key', $roleKeys)->get();
            if ($missing = array_diff($roleKeys, $roles->pluck('key')->all())) {
                $this->error('Unknown role(s): '.implode(', ', $missing).'. Available: '.Role::pluck('key')->join(', '));

                return self::FAILURE;
            }
            $user->roles()->sync($roles->pluck('id'));
        }

        if ($codes = $this->option('campus')) {
            $campuses = Campus::whereIn('code', $codes)->get()->keyBy('code');
            if ($missing = array_diff($codes, $campuses->keys()->all())) {
                $this->error('Unknown campus code(s): '.implode(', ', $missing).'. Available: '.Campus::pluck('code')->join(', '));

                return self::FAILURE;
            }
            $user->campuses()->sync(collect($codes)->mapWithKeys(fn ($code, $i) => [
                $campuses[$code]->id => ['is_primary' => $i === 0],
            ]));
        }

        $user->load('roles', 'campuses');

        $this->table(['Field', 'Value'], [
            ['Email', $user->email],
            ['Name', $user->name],
            ['Active', $user->is_active ? 'yes' : 'no'],
            ['Roles', $user->roles->pluck('key')->join(', ') ?: '(none — cannot sign in)'],
            ['Campuses', $user->campuses->pluck('code')->join(', ') ?: '(none)'],
        ]);

        return self::SUCCESS;
    }
}
