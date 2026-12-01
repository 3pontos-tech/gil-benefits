<?php

declare(strict_types=1);

namespace TresPontosTech\PanelAdmin\DTOs\Financial;

use Illuminate\Support\Collection;

/**
 * The story's third alert, "two declined charges in a row", became the delinquency
 * alert (STORY-237, D-04): a renewal that fails shows up as a `defaulter`
 * subscription, not as a declined charge.
 */
final readonly class BillingAlert
{
    /**
     * @param  Collection<int, ContractRow>  $companies
     */
    public function __construct(
        public string $key,
        public string $severity,
        public Collection $companies,
        public int $totalCents,
        public bool $isEstimatedDate = false,
    ) {}

    public function count(): int
    {
        return $this->companies->count();
    }

    public function isEmpty(): bool
    {
        return $this->companies->isEmpty();
    }
}
