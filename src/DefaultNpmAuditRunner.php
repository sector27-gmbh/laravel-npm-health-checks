<?php

namespace Sector27\LaravelNpmHealthChecks;

use Symfony\Component\Process\Process;

class DefaultNpmAuditRunner implements NpmAuditRunner
{
    public function run(
        string $path,
        bool $includeDevDependencies,
        string $npmBinary,
        int $timeout,
    ): NpmAuditCommandResult {
        $command = [
            $npmBinary,
            'audit',
            '--json',
        ];

        if (! $includeDevDependencies) {
            $command[] = '--omit=dev';
        }

        $process = new Process($command, $path, timeout: $timeout);
        $process->run();

        return new NpmAuditCommandResult(
            exitCode: $process->getExitCode() ?? 1,
            output: $process->getOutput(),
            errorOutput: $process->getErrorOutput(),
        );
    }
}
