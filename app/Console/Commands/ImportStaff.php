<?php

namespace App\Console\Commands;

use App\Models\Campus;
use App\Models\Role;
use App\Models\User;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

#[Signature('ksg:import-staff
    {--database=ksgpas : Database holding the KSG staff register (staff + campuses tables)}
    {--super-admin=* : Email(s) to grant the super-admin role}')]
#[Description('Import staff records from the KSG staff register into the Staff Database')]
class ImportStaff extends Command
{
    public function handle(): int
    {
        $db = $this->option('database');

        if (! preg_match('/^[\w ]+$/', $db)) {
            $this->error('Invalid database name.');

            return self::FAILURE;
        }

        $rows = DB::table("{$db}.staff as s")
            ->leftJoin("{$db}.campuses as c", 'c.id', '=', 's.CampusID')
            ->select('s.id', 's.name', 's.email', 's.payrollno', 's.idnumber', 's.Employee_ID',
                's.phone', 's.department', 's.is_active', 's.status', 'c.name as campus_name')
            ->whereNotNull('s.email')
            ->get();

        $superAdmins = collect($this->option('super-admin'))->map(fn ($e) => mb_strtolower(trim($e)));
        $superAdminRole = Role::firstWhere('key', 'super-admin');

        if ($superAdmins->isNotEmpty() && ! $superAdminRole) {
            $this->error('The super-admin role is missing. Run: php artisan db:seed --class=AccessControlSeeder');

            return self::FAILURE;
        }

        $report = [];

        DB::transaction(function () use ($rows, $superAdmins, $superAdminRole, &$report) {
            foreach ($rows as $row) {
                $email = mb_strtolower(trim($row->email));

                $user = User::where('external_id', $row->id)->first()
                    ?? User::firstWhere('email', $email)
                    ?? new User;

                $user->fill([
                    'email' => $email,
                    'name' => $row->name,
                    'staff_number' => $row->payrollno,
                    'phone' => $row->phone,
                    'department' => is_string($row->department) ? $row->department : $user->department,
                    'is_active' => (bool) $row->is_active && (string) $row->status !== '0',
                ]);
                $user->forceFill([
                    'external_id' => $row->id,
                    'id_number' => $row->idnumber,
                    'employee_id' => $row->Employee_ID,
                ])->save();

                if ($row->campus_name) {
                    $campus = Campus::where('name', 'like', $row->campus_name.'%')->first();
                    if ($campus) {
                        $user->campuses()->syncWithoutDetaching([$campus->id => ['is_primary' => true]]);
                    }
                }

                if ($superAdmins->contains($email)) {
                    $user->roles()->syncWithoutDetaching([$superAdminRole->id]);
                }

                $user->load('roles', 'campuses');
                $report[] = [
                    $user->name,
                    $user->email,
                    $user->is_active ? 'yes' : 'no',
                    $user->roles->pluck('key')->join(', ') ?: '—',
                    $user->campuses->pluck('code')->join(', ') ?: '—',
                    $user->isAuthorisedForAccess() ? 'yes' : 'no (no role)',
                ];
            }
        });

        $this->table(['Name', 'Email', 'Active', 'Roles', 'Campus', 'Can sign in'], $report);
        $this->info(count($report).' staff record(s) imported.');

        return self::SUCCESS;
    }
}
