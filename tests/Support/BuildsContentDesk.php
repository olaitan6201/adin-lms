<?php

namespace Tests\Support;

use App\Models\LearningMaterial;
use App\Models\MaterialVersion;
use App\Models\Module;
use App\Models\Offering;
use Database\Seeders\DemoCampusSeeder;

/**
 * The demo campus rows the admin content desk reads: one offering with a published
 * lesson, resource and version, plus an offering with no content at all.
 */
trait BuildsContentDesk
{
    private Offering $offering;

    private Offering $empty;

    private Module $lesson;

    private LearningMaterial $material;

    private MaterialVersion $version;

    protected function seedContentDesk(): void
    {
        $this->seed(DemoCampusSeeder::class);
        $this->offering = Offering::whereExternalOfferingId('DEMO-CSC101-2026-1')->firstOrFail();
        $this->empty = Offering::whereExternalOfferingId('DEMO-CSC101-2026-2')->firstOrFail();
        $this->lesson = Module::where('offering_id', $this->offering->id)->orderBy('position')->firstOrFail();
        $this->material = LearningMaterial::where('module_id', $this->lesson->id)->firstOrFail();
        $this->version = MaterialVersion::where('material_id', $this->material->id)->firstOrFail();
    }
}
