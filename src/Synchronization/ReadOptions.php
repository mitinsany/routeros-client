<?php

declare(strict_types=1);

namespace MitinSany\RouterOS\Synchronization;

/**
 * Immutable, validated read parameters for a configuration section.
 *
 * @internal
 */
final class ReadOptions
{
    public function __construct(
        private readonly array|string|false $proplist = false,
        private readonly array $queryWords = []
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
