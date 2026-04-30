<?php

namespace Sector27\LaravelNpmHealthChecks\Tests\Support;

use Sector27\LaravelNpmHealthChecks\NpmAuditCommandResult;
use Sector27\LaravelNpmHealthChecks\NpmAuditRunner;

class FakeNpmAuditRunner implements NpmAuditRunner
{
    /** @var array<int, array<string, mixed>> */
    public array $calls = [];

    /** @param array<int, NpmAuditCommandResult> $results */
    public function __construct(private array $results = []) {}

    public function run(
        string $path,
        bool $includeDevDependencies,
        string $npmBinary,
        int $timeout,
    ): NpmAuditCommandResult {
        $this->calls[] = [
            'path' => $path,
            'includeDevDependencies' => $includeDevDependencies,
            'npmBinary' => $npmBinary,
            'timeout' => $timeout,
        ];

        return array_shift($this->results) ?? new NpmAuditCommandResult(
            exitCode: 0,
            output: json_encode(['vulnerabilities' => []], JSON_THROW_ON_ERROR),
            errorOutput: '',
        );
    }
}
