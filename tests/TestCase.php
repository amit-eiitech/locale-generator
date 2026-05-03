<?php

namespace Eii\LocaleGenerator\Tests;

use Orchestra\Testbench\TestCase as Orchestra;
use Eii\LocaleGenerator\LocaleGeneratorServiceProvider;

class TestCase extends Orchestra
{
    protected function getPackageProviders($app)
    {
        return [
            LocaleGeneratorServiceProvider::class,
        ];
    }
}
