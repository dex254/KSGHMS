<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Staff accounts are not seeded; add them with `php artisan ksg:staff`.
     */
    public function run(): void
    {
        $this->call([AccessControlSeeder::class, HostelSeeder::class]);
    }
}
