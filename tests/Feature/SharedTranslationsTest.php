<?php

namespace Tests\Feature;

use App\Http\Middleware\HandleInertiaRequests;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class SharedTranslationsTest extends TestCase
{
    public function test_translations_are_read_again_once_the_language_file_changes(): void
    {
        $path = lang_path('fr.json');
        $originalModifiedAt = filemtime($path);
        $middleware = app(HandleInertiaRequests::class);

        Cache::put("inertia_translations_fr_{$originalModifiedAt}-".filesize($path), ['Quit' => 'Stale'], now()->addDay());
        $this->assertSame('Stale', $middleware->translationsFor('fr')['Quit']);

        try {
            touch($path, $originalModifiedAt + 60);

            $this->assertSame('Quitter', $middleware->translationsFor('fr')['Quit']);
        } finally {
            touch($path, $originalModifiedAt);
        }
    }
}
