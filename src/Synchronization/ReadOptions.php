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
        public readonly array|string|false $proplist = false,
        public readonly array $queryWords = []
    ) {
    }
}
