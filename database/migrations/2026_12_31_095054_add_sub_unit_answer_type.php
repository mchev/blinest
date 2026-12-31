<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const NAME = 'Sub-unit';

    private const SVG_ICON = <<<'SVG'
<svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" fill="currentColor" viewBox="0 0 16 16">
  <path fill-rule="evenodd" d="M6 3.5A1.5 1.5 0 0 1 7.5 2h1A1.5 1.5 0 0 1 10 3.5v1A1.5 1.5 0 0 1 8.5 6v1H11a.5.5 0 0 1 .5.5v1a.5.5 0 0 1-1 0V8h-5v.5a.5.5 0 0 1-1 0v-1A.5.5 0 0 1 5 7h2.5V6A1.5 1.5 0 0 1 6 4.5zM8.5 5a.5.5 0 0 0 .5-.5v-1a.5.5 0 0 0-.5-.5h-1a.5.5 0 0 0-.5.5v1a.5.5 0 0 0 .5.5zM3 11.5A1.5 1.5 0 0 1 4.5 10h1A1.5 1.5 0 0 1 7 11.5v1A1.5 1.5 0 0 1 5.5 14h-1A1.5 1.5 0 0 1 3 12.5zm1.5-.5a.5.5 0 0 0-.5.5v1a.5.5 0 0 0 .5.5h1a.5.5 0 0 0 .5-.5v-1a.5.5 0 0 0-.5-.5zm4.5.5a1.5 1.5 0 0 1 1.5-1.5h1a1.5 1.5 0 0 1 1.5 1.5v1a1.5 1.5 0 0 1-1.5 1.5h-1A1.5 1.5 0 0 1 9 12.5zm1.5-.5a.5.5 0 0 0-.5.5v1a.5.5 0 0 0 .5.5h1a.5.5 0 0 0 .5-.5v-1a.5.5 0 0 0-.5-.5z"/>
</svg>
SVG;

    /**
     * Run the migrations.
     *
     * The sub-unit of a group (K-pop), shown right after the artist: "NCT · NCT 127 · Kick It".
     */
    public function up(): void
    {
        $artistPosition = DB::table('answer_types')->where('name', 'Artist')->value('position');

        // On a new database the seeder creates it: inserted here, it would take the id 1, which is the artist's.
        if ($artistPosition === null || DB::table('answer_types')->where('name', self::NAME)->exists()) {
            return;
        }

        DB::table('answer_types')->insert([
            'name' => self::NAME,
            'pronoun' => 'the',
            'svg_icon' => self::SVG_ICON,
            'position' => $artistPosition + 5,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->forgetCaches();
    }

    /**
     * Reverse the migrations.
     *
     * Kept when tracks already use it: their answers would be left without a type.
     */
    public function down(): void
    {
        $id = DB::table('answer_types')->where('name', self::NAME)->value('id');

        if ($id === null || DB::table('track_answers')->where('answer_type_id', (string) $id)->exists()) {
            return;
        }

        DB::table('answer_types')->where('id', $id)->delete();

        $this->forgetCaches();
    }

    /**
     * The names used by the game, and the list of the playlist editor (one per locale).
     */
    private function forgetCaches(): void
    {
        Cache::forget('answer_types:names');

        foreach (config('app.available_locales', []) as $locale) {
            Cache::forget("answer_types_{$locale}");
        }
    }
};
