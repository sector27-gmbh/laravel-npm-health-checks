<?php

use Sector27\LaravelNpmHealthChecks\Enums\NpmAuditSeverity;
use Sector27\LaravelNpmHealthChecks\NpmAuditCheck;
use Sector27\LaravelNpmHealthChecks\Tests\Support\FakeNpmAuditRunner;
use Spatie\Health\Enums\Status;

it('loads the package config file', function (): void {
    expect(config('laravel-npm-health-checks.failure_threshold'))->toBe(NpmAuditSeverity::High->value);
});

it('passes without a notification message when npm audit reports no vulnerabilities', function (): void {
    $path = $this->makeNpmProject();
    $runner = new FakeNpmAuditRunner([
        $this->successfulAudit([
            'metadata' => [
                'vulnerabilities' => [
                    'info' => 0,
                    'low' => 0,
                    'moderate' => 0,
                    'high' => 0,
                    'critical' => 0,
                    'total' => 0,
                ],
            ],
            'vulnerabilities' => [],
        ]),
    ]);

    $result = NpmAuditCheck::new()
        ->atPath($path)
        ->useRunner($runner)
        ->run();

    expect($result->status)->toEqual(Status::ok())
        ->and($result->notificationMessage)->toBe('')
        ->and($runner->calls[0]['includeDevDependencies'])->toBeFalse();
});

it('warns for vulnerabilities at or above the configured warning threshold', function (): void {
    $path = $this->makeNpmProject();
    $runner = new FakeNpmAuditRunner([
        $this->successfulAudit([
            'metadata' => [
                'vulnerabilities' => [
                    'moderate' => 1,
                    'total' => 1,
                ],
            ],
            'vulnerabilities' => [
                'vite' => [
                    'severity' => 'moderate',
                    'range' => '<5.0.0',
                    'fixAvailable' => true,
                    'via' => [],
                    'nodes' => ['node_modules/vite'],
                ],
            ],
        ]),
    ]);

    $result = NpmAuditCheck::new()
        ->atPath($path)
        ->useRunner($runner)
        ->run();

    expect($result->status)->toEqual(Status::warning())
        ->and($result->notificationMessage)->toContain('vite')
        ->and($result->shortSummary)->toBe('1 vulnerable package');
});

it('fails for vulnerabilities at or above the configured failure threshold', function (): void {
    $path = $this->makeNpmProject();
    $runner = new FakeNpmAuditRunner([
        $this->successfulAudit([
            'vulnerabilities' => [
                'webpack' => [
                    'severity' => 'high',
                    'range' => '<5.94.0',
                    'fixAvailable' => true,
                ],
            ],
        ]),
    ]);

    $result = NpmAuditCheck::new()
        ->atPath($path)
        ->useRunner($runner)
        ->run();

    expect($result->status)->toEqual(Status::failed())
        ->and($result->notificationMessage)->toContain('webpack');
});

it('allows the thresholds and dev dependency scope to be configured fluently', function (): void {
    $path = $this->makeNpmProject();
    $runner = new FakeNpmAuditRunner([
        $this->successfulAudit([
            'vulnerabilities' => [
                'eslint' => [
                    'severity' => 'high',
                ],
            ],
        ]),
    ]);

    $result = NpmAuditCheck::new()
        ->atPath($path)
        ->includeDevDependencies()
        ->warnWhenSeverityIsAtLeast('moderate')
        ->failWhenSeverityIsAtLeast('critical')
        ->useRunner($runner)
        ->run();

    expect($result->status)->toEqual(Status::warning())
        ->and($runner->calls[0]['includeDevDependencies'])->toBeTrue();
});

it('fails when a configured path has no npm lock file', function (): void {
    $path = $this->makeDirectory();
    $runner = new FakeNpmAuditRunner;

    $result = NpmAuditCheck::new()
        ->atPath($path)
        ->useRunner($runner)
        ->run();

    expect($result->status)->toEqual(Status::failed())
        ->and($runner->calls)->toBeEmpty()
        ->and($result->meta['errors'][0])->toContain('package-lock.json');
});

it('does not prefix windows absolute paths with the application base path', function (): void {
    $path = 'C:\\missing-laravel-npm-health-checks-project';

    $result = NpmAuditCheck::new()
        ->atPath($path)
        ->useRunner(new FakeNpmAuditRunner)
        ->run();

    expect($result->meta['errors'][0])->toBe("The npm audit path [{$path}] does not exist.");
});
