<?php

namespace Tests\Feature;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use ReflectionClass;
use Symfony\Component\Finder\Finder;
use Tests\TestCase;

final class ModelTimestampPolicyTest extends TestCase
{
    use RefreshDatabase;

    public function test_every_eloquent_model_records_both_write_instants(): void
    {
        $problems = [];
        $checked = 0;

        foreach ($this->modelClasses() as $class) {
            $model = new $class;
            $createdAt = $model->getCreatedAtColumn();
            $updatedAt = $model->getUpdatedAtColumn();

            if (! $model->usesTimestamps()) {
                $problems[] = "$class disables Eloquent timestamps";

                continue;
            }

            if ($createdAt === null || $updatedAt === null) {
                $problems[] = "$class suppresses one of its write instants";

                continue;
            }

            $table = $model->getTable();

            if (! Schema::hasTable($table)) {
                $problems[] = "$class is backed by the missing table $table";

                continue;
            }

            if (! Schema::hasColumns($table, [$createdAt, $updatedAt])) {
                $problems[] = "$table lacks $createdAt/$updatedAt";
            }

            $checked++;
        }

        $this->assertSame([], $problems, implode(PHP_EOL, $problems));
        $this->assertGreaterThan(60, $checked, 'The model sweep found suspiciously few models.');
    }

    /**
     * @return list<class-string<Model>>
     */
    private function modelClasses(): array
    {
        $classes = [];

        $files = (new Finder)
            ->files()
            ->in(app_path('Models'))
            ->name('*.php')
            ->sortByName();

        foreach ($files as $file) {
            $relative = str_replace(['/', '.php'], ['\\', ''], $file->getRelativePathname());
            $class = 'App\\Models\\'.$relative;

            if (! class_exists($class)) {
                continue;
            }

            $reflection = new ReflectionClass($class);

            if ($reflection->isAbstract() || ! $reflection->isSubclassOf(Model::class)) {
                continue;
            }

            $classes[] = $class;
        }

        return $classes;
    }
}
