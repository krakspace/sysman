<?php

namespace Tests;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;

abstract class LegacySopTestCase extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'database.default' => 'legacy_sop_test',
            'database.connections.legacy_sop_test' => [
                'driver' => 'sqlite',
                'database' => ':memory:',
                'prefix' => '',
                'foreign_key_constraints' => true,
            ],
        ]);

        DB::unprepared(File::get(__DIR__.'/Fixtures/legacy-sop-schema.sql'));
    }
}
