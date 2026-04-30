<?php

namespace Sector27\LaravelNpmHealthChecks;

use Spatie\LaravelPackageTools\Package;
use Spatie\LaravelPackageTools\PackageServiceProvider;

class LaravelNpmHealthChecksServiceProvider extends PackageServiceProvider
{
    public function configurePackage(Package $package): void
    {
        $package
            ->name('laravel-npm-health-checks')
            ->hasConfigFile('laravel-npm-health-checks');
    }
}
