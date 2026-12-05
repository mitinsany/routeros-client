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
        public array|string|false $proplist = false,
        public array $queryWords = []
    ) {
    }
}
