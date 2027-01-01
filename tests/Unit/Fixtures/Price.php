<?php

declare(strict_types=1);

namespace JardisSupport\Data\Tests\Unit\Fixtures;

use JardisSupport\Data\Attribute\Column;

/**
 * Entity with the same kind of value in decimal, numeric and varchar columns.
 */
class Price
{
    #[Column(name: 'amount', type: 'decimal', precision: 20, scale: 2, nullable: true)]
    private ?string $amount = null;

    #[Column(name: 'tax_rate', type: 'NUMERIC', nullable: true)]
    private ?string $taxRate = null;

    #[Column(name: 'label', type: 'varchar', nullable: true)]
    private ?string $label = null;

    private ?string $plain = null;

    /** @var array<string, mixed> */
    private array $__snapshot = [];
}
