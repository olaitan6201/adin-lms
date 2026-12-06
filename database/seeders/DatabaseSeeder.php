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
        }
        if (app()->environment('local')) {
            $this->call(DemoInstitutionSeeder::class);
            $this->call(DemoOfferingSeeder::class);
            $this->call(DemoCourseDefinitionSeeder::class);
            $this->call(DemoCurriculumPlacementSeeder::class);
            $this->call(DemoScienceCurriculumSeeder::class);
            $this->call(DemoArtsCurriculumSeeder::class);
            $this->call(DemoBusinessCurriculumSeeder::class);
            $this->call(DemoPeopleSeeder::class);
            $this->call(DemoAdmissionSetSeeder::class);
            $this->call(DemoLeadershipSeeder::class);
            $this->call(DemoProgressSeeder::class);
            $this->call(DemoAssessmentSeeder::class);
            // Needs the prototype sitting above it: the paper is the blueprint that sitting keeps.
            $this->call(DemoExamPaperSeeder::class);
            $this->call(DemoOutcomeMappingSeeder::class);
        }
        // Runs after the admission sets so each demo gradebook pins the set scale it will use.
        if (app()->environment('local', 'testing')) {
            $this->call(DemoTeachingWeekSeeder::class);
            // After the teaching week because an examination item belongs to a gradebook, and the demo
            // gradebooks are only pinned there.
            $this->call(DemoQuestionBankSeeder::class);
        }
    }
}
