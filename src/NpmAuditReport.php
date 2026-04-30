<?php

namespace Sector27\LaravelNpmHealthChecks;

use Sector27\LaravelNpmHealthChecks\Enums\NpmAuditSeverity;

class NpmAuditReport
{
    /**
     * @param  array<string, mixed>  $payload
     * @param  array<int, array<string, mixed>>  $vulnerabilities
     */
    public function __construct(
        public readonly string $path,
        public readonly array $payload,
        public readonly array $vulnerabilities,
    ) {}

    /** @param array<string, mixed> $payload */
    public static function fromPayload(string $path, array $payload): self
    {
        return new self(
            path: $path,
            payload: $payload,
            vulnerabilities: self::extractVulnerabilities($payload),
        );
    }

    /** @return array<int, array<string, mixed>> */
    public function vulnerabilitiesAtOrAbove(NpmAuditSeverity $severity): array
    {
        return array_values(array_filter(
            $this->vulnerabilities,
            fn (array $vulnerability) => self::vulnerabilitySeverityIsAtLeast($vulnerability, $severity),
        ));
    }

    /** @return array<string, mixed> */
    public function toMeta(): array
    {
        return [
            'path' => $this->path,
            'summary' => $this->summary(),
            'vulnerabilities' => $this->vulnerabilities,
        ];
    }

    /** @return array<string, mixed> */
    private function summary(): array
    {
        $metadata = $this->payload['metadata'] ?? null;

        if (! is_array($metadata)) {
            return [];
        }

        $vulnerabilities = $metadata['vulnerabilities'] ?? null;

        if (! is_array($vulnerabilities)) {
            return [];
        }

        return $this->stringKeyedArray($vulnerabilities);
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<int, array<string, mixed>>
     */
    private static function extractVulnerabilities(array $payload): array
    {
        $vulnerabilities = $payload['vulnerabilities'] ?? null;

        if (is_array($vulnerabilities)) {
            return self::extractCurrentVulnerabilities($vulnerabilities);
        }

        $advisories = $payload['advisories'] ?? null;

        if (is_array($advisories)) {
            return self::extractLegacyAdvisories($advisories);
        }

        return [];
    }

    /**
     * @param  array<mixed>  $vulnerabilities
     * @return array<int, array<string, mixed>>
     */
    private static function extractCurrentVulnerabilities(array $vulnerabilities): array
    {
        $mapped = [];

        foreach ($vulnerabilities as $packageName => $vulnerability) {
            if (! is_string($packageName)) {
                continue;
            }

            $vulnerability = self::currentVulnerabilityFor($packageName, $vulnerability);

            if ($vulnerability === null) {
                continue;
            }

            $mapped[] = $vulnerability;
        }

        return $mapped;
    }

    /** @return array<string, mixed>|null */
    private static function currentVulnerabilityFor(string $packageName, mixed $vulnerability): ?array
    {
        if (! is_array($vulnerability)) {
            return null;
        }

        $severity = $vulnerability['severity'] ?? null;

        if (! is_string($severity)) {
            return null;
        }

        return [
            'package' => $packageName,
            'severity' => $severity,
            'range' => $vulnerability['range'] ?? null,
            'fix_available' => $vulnerability['fixAvailable'] ?? null,
            'via' => $vulnerability['via'] ?? [],
            'nodes' => $vulnerability['nodes'] ?? [],
        ];
    }

    /**
     * @param  array<mixed>  $advisories
     * @return array<int, array<string, mixed>>
     */
    private static function extractLegacyAdvisories(array $advisories): array
    {
        $mapped = [];

        foreach ($advisories as $advisory) {
            if (! is_array($advisory)) {
                continue;
            }

            $severity = $advisory['severity'] ?? null;

            if (! is_string($severity)) {
                continue;
            }

            $mapped[] = [
                'package' => self::legacyPackageName($advisory),
                'severity' => $severity,
                'title' => $advisory['title'] ?? null,
                'url' => $advisory['url'] ?? null,
                'recommendation' => $advisory['recommendation'] ?? null,
            ];
        }

        return $mapped;
    }

    /** @param array<string, mixed> $vulnerability */
    private static function vulnerabilitySeverityIsAtLeast(array $vulnerability, NpmAuditSeverity $severity): bool
    {
        $vulnerabilitySeverity = $vulnerability['severity'] ?? null;

        if (! is_string($vulnerabilitySeverity)) {
            return false;
        }

        return NpmAuditSeverity::fromName($vulnerabilitySeverity)->isAtLeast($severity);
    }

    /** @param array<mixed> $advisory */
    private static function legacyPackageName(array $advisory): string
    {
        $moduleName = $advisory['module_name'] ?? null;

        if (is_string($moduleName)) {
            return $moduleName;
        }

        $name = $advisory['name'] ?? null;

        return is_string($name) ? $name : 'unknown';
    }

    /**
     * @param  array<mixed>  $array
     * @return array<string, mixed>
     */
    private function stringKeyedArray(array $array): array
    {
        $stringKeyedArray = [];

        foreach ($array as $key => $value) {
            if (! is_string($key)) {
                continue;
            }

            $stringKeyedArray[$key] = $value;
        }

        return $stringKeyedArray;
    }
}
