<?php

declare(strict_types=1);

namespace MitinSany\RouterOS\Synchronization;

/**
 * Immutable, validated read parameters for a configuration section.
 *
 * @internal
 */
final readonly class ReadOptions
{
    public function __construct(
        private array|string|false $proplist = false,
        private array $queryWords = []
    ) {
    }

    public function getProplist(): array|string|false
    {
        return $this->proplist;
    }

    public function getQueryWords(): array
    {
        return $this->queryWords;
    }
}
