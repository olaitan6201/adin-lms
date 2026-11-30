<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * Local-only demo campus sized like the prototype. It seeds ordinary domain
 * records only; every dashboard figure is computed from them at read time.
 */
final class PrototypeCampusSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment('local')) {
            throw new LogicException('The prototype campus is for the local demo database only.');
        }
        if (DB::table('users')->where('email', 'prototype.student.0001@demo.example.test')->exists()) {
            return;
        }

        $this->call(DemoCampusSeeder::class);
        $this->call(PrototypeCampusInstitutionSeeder::class);
        $this->call(PrototypeCampusOfferingSeeder::class);
        $this->call(PrototypeCampusPeopleSeeder::class);
        $this->call(PrototypeCampusAuthoritySeeder::class);
        $this->call(PrototypeCampusProgressSeeder::class);
        $this->call(PrototypeCampusAssessmentSeeder::class);
    }
}
