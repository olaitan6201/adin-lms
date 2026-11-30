<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        $this->call(AuthoritySeeder::class);
        if (app()->environment('local', 'testing')) {
            $this->call(DemoCampusSeeder::class);
            $this->call(DemoStaffAuthoritySeeder::class);
            $this->call(DemoAccountSeeder::class);
            $this->call(DemoTeachingWeekSeeder::class);
            $this->call(DemoQuestionBankSeeder::class);
        }
        if (app()->environment('local')) {
            $this->call(PrototypeCampusSeeder::class);
        }
    }
}
