<?php

use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Tests\LightTestCase;
use Tests\Support\TestingPrerequisites;
use Tests\TestCase;

TestingPrerequisites::prepareFilesystem();

pest()->extend(TestCase::class)
    ->in('Feature', 'Browser')
    ->beforeEach(function () {
        $this->withoutVite();
        $this->withoutMiddleware(PreventRequestForgery::class);
    });

pest()->extend(LightTestCase::class)
    ->in('Unit')
    ->beforeEach(function () {
        $this->withoutVite();
    });

require_once __DIR__.'/Helpers/TenantHelpers.php';
require_once __DIR__.'/Helpers/ConstrutorAgentFake.php';
