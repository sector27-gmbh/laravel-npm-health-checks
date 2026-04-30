<?php

namespace Sector27\LaravelNpmHealthChecks;

use JsonException;
use RuntimeException;
use Sector27\LaravelNpmHealthChecks\Enums\NpmAuditSeverity;
use Spatie\Health\Checks\Check;
use Spatie\Health\Checks\Result;

class NpmAuditCheck extends Check
{
    protected ?NpmAuditSeverity $warningThreshold = null;

    protected ?NpmAuditSeverity $failureThreshold = null;

    /** @var array<int, string>|null */
    protected ?array $paths = null;

    protected ?bool $includeDevDependencies = null;

    protected ?string $npmBinary = null;

    protected ?int $timeout = null;

    protected ?NpmAuditRunner $runner = null;

    public function run(): Result
    {
        $audits = $this->auditConfiguredPaths();
        $result = $this->makeResult($audits['reports'], $audits['errors']);

        if ($audits['errors'] !== []) {
            return $result->failed('npm audit could not be executed.');
        }

        return $this->resultForAuditReports($result, $audits['reports']);
    }

    /** @return array{reports: array<int, NpmAuditReport>, errors: array<int, string>} */
    private function auditConfiguredPaths(): array
    {
        $reports = [];
        $errors = [];

        foreach ($this->configuredPaths() as $path) {
            try {
                $reports[] = $this->auditPath($this->normalizePath($path));
            } catch (JsonException) {
                $errors[] = "The npm audit output for [{$path}] could not be parsed as JSON.";
            } catch (RuntimeException $exception) {
                $errors[] = $exception->getMessage();
            }
        }

        return [
            'reports' => $reports,
            'errors' => $errors,
        ];
    }

    public function atPath(string $path): self
    {
        $this->paths = [$path];

        return $this;
    }

    /** @param array<int, string> $paths */
    public function atPaths(array $paths): self
    {
        $this->paths = array_values($paths);

        return $this;
    }

    public function includeDevDependencies(bool $includeDevDependencies = true): self
    {
        $this->includeDevDependencies = $includeDevDependencies;

        return $this;
    }

    public function productionDependenciesOnly(bool $productionDependenciesOnly = true): self
    {
        $this->includeDevDependencies = ! $productionDependenciesOnly;

        return $this;
    }

    public function warnWhenSeverityIsAtLeast(NpmAuditSeverity|string $severity): self
    {
        $this->warningThreshold = NpmAuditSeverity::fromName($severity);

        return $this;
    }

    public function failWhenSeverityIsAtLeast(NpmAuditSeverity|string $severity): self
    {
        $this->failureThreshold = NpmAuditSeverity::fromName($severity);

        return $this;
    }

    public function useNpmBinary(string $npmBinary): self
    {
        $this->npmBinary = $npmBinary;

        return $this;
    }

    public function timeout(int $seconds): self
    {
        $this->timeout = $seconds;

        return $this;
    }

    public function useRunner(NpmAuditRunner $runner): self
    {
        $this->runner = $runner;

        return $this;
    }

    private function auditPath(string $path): NpmAuditReport
    {
        $this->ensurePathCanBeAudited($path);

        return $this->runAudit($path);
    }

    private function runAudit(string $path): NpmAuditReport
    {
        $commandResult = $this->runner()->run(
            path: $path,
            includeDevDependencies: $this->configuredIncludeDevDependencies(),
            npmBinary: $this->configuredNpmBinary(),
            timeout: $this->configuredTimeout(),
        );

        if (trim($commandResult->output) === '') {
            throw new RuntimeException($commandResult->errorOutput ?: 'npm audit did not return JSON output.');
        }

        $payload = $this->decodeAuditPayload($commandResult->output);

        if ($this->isAuditError($payload)) {
            throw new RuntimeException($this->auditErrorMessage($payload));
        }

        if ($commandResult->exitCode > 1) {
            throw new RuntimeException($commandResult->errorOutput ?: $commandResult->output);
        }

        return NpmAuditReport::fromPayload($path, $payload);
    }

    /** @return array<string, mixed> */
    private function decodeAuditPayload(string $output): array
    {
        $payload = json_decode($output, true, flags: JSON_THROW_ON_ERROR);

        if (! is_array($payload)) {
            throw new JsonException('npm audit did not return a JSON object.');
        }

        $this->ensureStringKeyedPayload($payload);

        return $payload;
    }

    /**
     * @param  array<mixed>  $payload
     *
     * @phpstan-assert array<string, mixed> $payload
     */
    private function ensureStringKeyedPayload(array $payload): void
    {
        foreach (array_keys($payload) as $key) {
            if (! is_string($key)) {
                throw new JsonException('npm audit did not return a JSON object.');
            }
        }
    }

    /** @param array<int, NpmAuditReport> $reports */
    private function resultForAuditReports(Result $result, array $reports): Result
    {
        $failingVulnerabilities = $this->vulnerabilitiesAtOrAbove($reports, $this->configuredFailureThreshold());

        if ($failingVulnerabilities !== []) {
            return $this->failedResult($result, $failingVulnerabilities);
        }

        $warningVulnerabilities = $this->vulnerabilitiesAtOrAbove($reports, $this->configuredWarningThreshold());

        if ($warningVulnerabilities !== []) {
            return $this->warningResult($result, $warningVulnerabilities);
        }

        return $result
            ->shortSummary('No npm vulnerabilities')
            ->ok();
    }

    /**
     * @param  array<int, NpmAuditReport>  $reports
     * @param  array<int, string>  $errors
     */
    private function makeResult(array $reports, array $errors): Result
    {
        return Result::make()->meta([
            'paths' => $this->configuredPaths(),
            'include_dev_dependencies' => $this->configuredIncludeDevDependencies(),
            'audits' => array_map(fn (NpmAuditReport $report) => $report->toMeta(), $reports),
            'errors' => $errors,
        ]);
    }

    /** @param array<int, array<string, mixed>> $vulnerabilities */
    private function failedResult(Result $result, array $vulnerabilities): Result
    {
        return $result
            ->shortSummary($this->shortSummary($vulnerabilities))
            ->failed($this->notificationMessage($vulnerabilities, $this->configuredFailureThreshold()));
    }

    /** @param array<int, array<string, mixed>> $vulnerabilities */
    private function warningResult(Result $result, array $vulnerabilities): Result
    {
        return $result
            ->shortSummary($this->shortSummary($vulnerabilities))
            ->warning($this->notificationMessage($vulnerabilities, $this->configuredWarningThreshold()));
    }

    /**
     * @param  array<int, NpmAuditReport>  $reports
     * @return array<int, array<string, mixed>>
     */
    private function vulnerabilitiesAtOrAbove(array $reports, NpmAuditSeverity $severity): array
    {
        return collect($reports)
            ->flatMap(fn (NpmAuditReport $report) => $this->vulnerabilitiesForReport($report, $severity))
            ->values()
            ->all();
    }

    /** @return array<int, array<string, mixed>> */
    private function vulnerabilitiesForReport(NpmAuditReport $report, NpmAuditSeverity $severity): array
    {
        return array_map(
            fn (array $vulnerability) => [
                ...$vulnerability,
                'path' => $report->path,
            ],
            $report->vulnerabilitiesAtOrAbove($severity),
        );
    }

    /** @param array<int, array<string, mixed>> $vulnerabilities */
    private function notificationMessage(array $vulnerabilities, NpmAuditSeverity $severity): string
    {
        $packageNames = collect($vulnerabilities)
            ->pluck('package')
            ->unique()
            ->sort()
            ->take(5)
            ->implode(', ');

        $remainingPackageCount = max(0, collect($vulnerabilities)->pluck('package')->unique()->count() - 5);
        $suffix = $remainingPackageCount > 0 ? " and {$remainingPackageCount} more" : '';

        return sprintf(
            'npm audit found %d vulnerable %s at or above %s severity: %s%s.',
            count($vulnerabilities),
            count($vulnerabilities) === 1 ? 'package' : 'packages',
            $severity->label(),
            $packageNames,
            $suffix,
        );
    }

    /** @param array<int, array<string, mixed>> $vulnerabilities */
    private function shortSummary(array $vulnerabilities): string
    {
        return sprintf(
            '%d vulnerable %s',
            count($vulnerabilities),
            count($vulnerabilities) === 1 ? 'package' : 'packages',
        );
    }

    /** @return array<int, string> */
    private function configuredPaths(): array
    {
        if ($this->paths !== null) {
            return $this->paths;
        }

        $paths = config('laravel-npm-health-checks.paths', [base_path()]);

        if (is_string($paths)) {
            return [$paths];
        }

        if (! is_array($paths)) {
            return [base_path()];
        }

        return array_values(array_filter($paths, is_string(...)));
    }

    private function configuredIncludeDevDependencies(): bool
    {
        if ($this->includeDevDependencies !== null) {
            return $this->includeDevDependencies;
        }

        $includeDevDependencies = config('laravel-npm-health-checks.include_dev_dependencies', false);

        return is_bool($includeDevDependencies) ? $includeDevDependencies : false;
    }

    private function configuredWarningThreshold(): NpmAuditSeverity
    {
        return $this->warningThreshold
            ?? $this->configuredSeverity('warning_threshold', NpmAuditSeverity::Moderate);
    }

    private function configuredFailureThreshold(): NpmAuditSeverity
    {
        return $this->failureThreshold
            ?? $this->configuredSeverity('failure_threshold', NpmAuditSeverity::High);
    }

    private function configuredSeverity(string $key, NpmAuditSeverity $default): NpmAuditSeverity
    {
        $severity = config("laravel-npm-health-checks.{$key}", $default->value);

        if ($severity instanceof NpmAuditSeverity) {
            return $severity;
        }

        if (! is_string($severity)) {
            return $default;
        }

        return NpmAuditSeverity::fromName($severity);
    }

    private function configuredNpmBinary(): string
    {
        if ($this->npmBinary !== null) {
            return $this->npmBinary;
        }

        $npmBinary = config('laravel-npm-health-checks.npm_binary', 'npm');

        return is_string($npmBinary) && $npmBinary !== '' ? $npmBinary : 'npm';
    }

    private function configuredTimeout(): int
    {
        if ($this->timeout !== null) {
            return $this->timeout;
        }

        $timeout = config('laravel-npm-health-checks.timeout', 60);

        return is_int($timeout) && $timeout > 0 ? $timeout : 60;
    }

    private function runner(): NpmAuditRunner
    {
        return $this->runner ??= new DefaultNpmAuditRunner;
    }

    private function normalizePath(string $path): string
    {
        if ($this->isAbsolutePath($path)) {
            return $path;
        }

        return base_path($path);
    }

    private function isAbsolutePath(string $path): bool
    {
        return str_starts_with($path, '/')
            || str_starts_with($path, '\\')
            || preg_match('/^[A-Z]:[\/\\\\]/i', $path) === 1;
    }

    private function ensurePathCanBeAudited(string $path): void
    {
        if (! is_dir($path)) {
            throw new RuntimeException("The npm audit path [{$path}] does not exist.");
        }

        if (! $this->hasLockFile($path)) {
            throw new RuntimeException("The npm audit path [{$path}] does not contain a package-lock.json or npm-shrinkwrap.json file.");
        }
    }

    private function hasLockFile(string $path): bool
    {
        return file_exists($path.'/package-lock.json')
            || file_exists($path.'/npm-shrinkwrap.json');
    }

    /** @param array<string, mixed> $payload */
    private function isAuditError(array $payload): bool
    {
        return isset($payload['error'])
            && ! isset($payload['vulnerabilities'])
            && ! isset($payload['advisories']);
    }

    /** @param array<string, mixed> $payload */
    private function auditErrorMessage(array $payload): string
    {
        $error = $payload['error'];

        if (! is_array($error)) {
            return 'npm audit failed.';
        }

        $summary = $error['summary'] ?? null;
        $detail = $error['detail'] ?? null;

        return collect([$summary, $detail])
            ->filter(fn (mixed $message) => is_string($message) && $message !== '')
            ->implode(' ') ?: 'npm audit failed.';
    }
}
