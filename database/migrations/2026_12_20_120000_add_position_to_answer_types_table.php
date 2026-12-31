<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** The answer types naming a work (a game, a film, a series…): an entry of the work reads right after it. */
    private const WORK_TYPE_NAMES = ['Video game', 'Movie', 'Show', 'Anime', 'Cartoon', 'Drama', 'Documentary', 'Program', 'Musical'];

    private const ENTRY_TYPE_NAME = 'Entry';

    /**
     * Run the migrations.
     *
     * The order the answers of a track are shown in. It keeps the order of the ids, except that the work types
     * follow one another, then the entry: "Final Fantasy · VIII", not "Final Fantasy · Liberi Fatali · VIII".
     */
    public function up(): void
    {
        Schema::table('answer_types', function (Blueprint $table) {
            $table->unsignedInteger('position')->default(0)->after('name');
        });

        $types = DB::table('answer_types')->orderBy('id')->get(['id', 'name']);
        $grouped = $types->filter(fn (object $type) => in_array($type->name, [...self::WORK_TYPE_NAMES, self::ENTRY_TYPE_NAME], true))
            ->sortBy(fn (object $type) => $type->name === self::ENTRY_TYPE_NAME ? PHP_INT_MAX : $type->id);
        $firstGroupedIndex = $types->search(fn (object $type) => $grouped->contains('id', $type->id));

        $ordered = $types->reject(fn (object $type) => $grouped->contains('id', $type->id))->values()->all();

        if ($firstGroupedIndex !== false) {
            array_splice($ordered, $firstGroupedIndex, 0, $grouped->values()->all());
        }

        foreach ($ordered as $index => $type) {
            DB::table('answer_types')->where('id', $type->id)->update(['position' => ($index + 1) * 10]);
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('answer_types', function (Blueprint $table) {
            $table->dropColumn('position');
        });
    }
};
