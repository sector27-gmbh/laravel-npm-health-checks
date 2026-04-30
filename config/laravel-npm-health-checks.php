<?php

use Sector27\LaravelNpmHealthChecks\Enums\NpmAuditSeverity;

return [
    /*
     * The paths where `npm audit` should be executed.
     */
    'paths' => [
        base_path(),
    ],

    /*
     * By default only production dependencies are audited.
     */
    'include_dev_dependencies' => false,

    /*
     * The minimum severity that should make the check return a warning.
     */
    'warning_threshold' => NpmAuditSeverity::Moderate->value,

    /*
     * The minimum severity that should make the check fail.
     */
    'failure_threshold' => NpmAuditSeverity::High->value,

    /*
     * The npm executable that should be used.
     */
    'npm_binary' => 'npm',

    /*
     * The maximum number of seconds `npm audit` may run.
     */
    'timeout' => 60,
];
