<?php

namespace Sector27\LaravelNpmHealthChecks;

class NpmAuditCommandResult
{
    public function __construct(
        public readonly int $exitCode,
        public readonly string $output,
        public readonly string $errorOutput,
    ) {}
}
