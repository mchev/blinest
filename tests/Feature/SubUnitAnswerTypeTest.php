<?php

namespace Tests\Feature;

use App\Models\AnswerType;
use App\Services\AssistedAnswerTypes;
use Database\Seeders\AnswerTypesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SubUnitAnswerTypeTest extends TestCase
{
    use RefreshDatabase;

    public function test_migration_adds_the_sub_unit_right_after_the_artist_once(): void
    {
        AnswerType::create(['name' => 'Artist', 'position' => 10]);
        AnswerType::create(['name' => 'Title', 'position' => 20]);
        app(AssistedAnswerTypes::class)->name(1);

        $this->runMigration();
        $this->runMigration();

        $this->assertSame(['Artist', 'Sub-unit', 'Title'], AnswerType::orderBy('position')->pluck('name')->all());

        $subUnit = AnswerType::firstWhere('name', 'Sub-unit');
        $this->assertSame('Sub-unit', (new AssistedAnswerTypes)->name($subUnit->id));
    }

    public function test_new_database_keeps_the_first_ids_for_the_artist_and_the_title(): void
    {
        $this->assertDatabaseEmpty('answer_types');

        $this->seed(AnswerTypesSeeder::class);

        $this->assertSame(['Artist', 'Title'], AnswerType::orderBy('id')->limit(2)->pluck('name')->all());
        $this->assertSame(['Artist', 'Sub-unit', 'Title'], AnswerType::orderBy('position')->limit(3)->pluck('name')->all());
    }

    private function runMigration(): void
    {
        (require database_path('migrations/2026_12_31_095054_add_sub_unit_answer_type.php'))->up();
    }
}
