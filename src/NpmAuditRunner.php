<?php

namespace Sector27\LaravelNpmHealthChecks;

interface NpmAuditRunner
{
    public function run(
        string $path,
        bool $includeDevDependencies,
        string $npmBinary,
        int $timeout,
    ): NpmAuditCommandResult;
}
