<?php

namespace Sector27\LaravelNpmHealthChecks\Enums;

use InvalidArgumentException;

enum NpmAuditSeverity: string
{
    case Info = 'info';
    case Low = 'low';
    case Moderate = 'moderate';
    case High = 'high';
    case Critical = 'critical';

    public static function fromName(self|string $severity): self
    {
        if ($severity instanceof self) {
            return $severity;
        }

        return match (strtolower($severity)) {
            'info' => self::Info,
            'low' => self::Low,
            'moderate' => self::Moderate,
            'high' => self::High,
            'critical' => self::Critical,
            default => throw new InvalidArgumentException("Invalid npm audit severity [{$severity}]."),
        };
    }

    public function label(): string
    {
        return $this->value;
    }

    public function isAtLeast(self $severity): bool
    {
        return $this->weight() >= $severity->weight();
    }

    private function weight(): int
    {
        return match ($this) {
            self::Info => 0,
            self::Low => 1,
            self::Moderate => 2,
            self::High => 3,
            self::Critical => 4,
        };
    }
}
