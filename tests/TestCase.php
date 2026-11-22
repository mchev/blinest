<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        if (! $this->app->environment('testing')) {
            return;
        }

        $defaultConnection = (string) config('database.default');
        $databaseName = config('database.connections.'.$defaultConnection.'.database');

        $usesInMemorySqlite = $defaultConnection === 'sqlite' && $databaseName === ':memory:';

        if (! $usesInMemorySqlite) {
            $this->fail(sprintf(
                'Tests must not run against the "%s" database "%s". '
                .'Configure SQLite :memory: in phpunit.xml and .env.testing.',
                $defaultConnection,
                is_string($databaseName) ? $databaseName : json_encode($databaseName),
            ));
        }
    }
}
