<?php

declare(strict_types=1);

namespace TresPontosTech\Billing\Core\Support;

/**
 * The plan description holds the subtitle on its first line and one benefit per line after
 * it (ADR billing/2026-12-01, D3).
 */
final readonly class PlanDescription
{
    /**
     * @param  list<string>  $benefits
     */
    private function __construct(
        public string $summary,
        public array $benefits,
    ) {}

    public static function fromText(?string $text): self
    {
        $lines = array_map(trim(...), explode("\n", (string) $text));
        $lines = array_values(array_filter($lines, fn (string $line): bool => $line !== ''));

        return new self($lines[0] ?? '', array_slice($lines, 1));
    }
}
