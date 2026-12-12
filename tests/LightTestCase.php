<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Tests\Support\TestingPrerequisites;
use Tests\Support\TestingSQLiteDatabaseManager;

abstract class LightTestCase extends BaseTestCase
{
    public function createApplication()
    {
        TestingPrerequisites::ensureSqliteFile();

        $app = parent::createApplication();

        if ($app->environment('testing')) {
            $app['config']->set(
                'tenancy.database.managers.sqlite',
                TestingSQLiteDatabaseManager::class,
            );
        }

        return $app;
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        TestingPrerequisites::ensureSchema();
    }
}
