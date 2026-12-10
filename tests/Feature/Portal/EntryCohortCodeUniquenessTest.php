<?php

namespace Tests\Feature\Portal;

use App\Models\EntryCohort;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class EntryCohortCodeUniquenessTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function the_intake_code_is_indexed_as_a_key(): void
    {
        $this->assertTrue(Schema::hasIndex('entry_cohorts', 'entry_cohorts_code_uq'));
    }

    #[Test]
    public function one_code_names_one_intake(): void
    {
        EntryCohort::factory()->create(['code' => '2026-CSC-100']);

        $this->expectException(QueryException::class);

        EntryCohort::factory()->create(['code' => '2026-CSC-100']);
    }

    #[Test]
    public function a_different_intake_keeps_its_own_row(): void
    {
        $first = EntryCohort::factory()->create(['code' => '2026-CSC-100', 'label' => '2026 Computer Science 100']);
        $second = EntryCohort::factory()->create(['code' => '2027-CSC-100', 'label' => '2027 Computer Science 100']);

        $this->assertSame(2, EntryCohort::query()->whereIn('code', ['2026-CSC-100', '2027-CSC-100'])->count());
        $this->assertSame($first->id, EntryCohort::query()->where('code', '2026-CSC-100')->value('id'));
        $this->assertNotSame($first->id, $second->id);
    }
}
