<?php

namespace Tests\Unit;

use Tests\TestCase;

class DatabaseTestEnvironmentTest extends TestCase
{
    public function test_suite_uses_in_memory_sqlite_not_local_mysql(): void
    {
        $this->assertSame('testing', config('app.env'));
        $this->assertSame('sqlite', config('database.default'));
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));
    }
}
