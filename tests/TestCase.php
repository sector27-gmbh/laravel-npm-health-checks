<?php

namespace Sector27\LaravelNpmHealthChecks\Tests;

use Illuminate\Database\Eloquent\Factories\Factory;
use Orchestra\Testbench\TestCase as Orchestra;
use Sector27\LaravelNpmHealthChecks\LaravelNpmHealthChecksServiceProvider;
use Sector27\LaravelNpmHealthChecks\NpmAuditCommandResult;

class TestCase extends Orchestra
{
    protected function setUp(): void
    {
        parent::setUp();

        Factory::guessFactoryNamesUsing(
            fn (string $modelName) => 'Sector27\\LaravelNpmHealthChecks\\Database\\Factories\\'.class_basename($modelName).'Factory'
        );
    }

    protected function getPackageProviders($app)
    {
        return [
            LaravelNpmHealthChecksServiceProvider::class,
        ];
    }

    public function getEnvironmentSetUp($app)
    {
        config()->set('database.default', 'testing');

        /*
         foreach (\Illuminate\Support\Facades\File::allFiles(__DIR__ . '/../database/migrations') as $migration) {
            (include $migration->getRealPath())->up();
         }
         */
    }

    protected function makeNpmProject(): string
    {
        $path = $this->makeDirectory();

        touch($path.'/package-lock.json');

        return $path;
    }

    protected function makeDirectory(): string
    {
        $path = sys_get_temp_dir().'/laravel-npm-health-checks-'.bin2hex(random_bytes(8));

        mkdir($path);

        return $path;
    }

    /** @param array<string, mixed> $payload */
    protected function successfulAudit(array $payload): NpmAuditCommandResult
    {
        return new NpmAuditCommandResult(
            exitCode: 0,
            output: json_encode($payload, JSON_THROW_ON_ERROR),
            errorOutput: '',
        );
    }
}
