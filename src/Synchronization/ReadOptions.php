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
    /**
     * Stores read options already validated by the synchronizer.
     *
     * The constructor itself does not validate query syntax.
     *
     * @param string[]|string|false $proplist Requested properties or no restriction.
     * @param string[] $queryWords Ordered RouterOS query words.
     */
    public function __construct(
        private readonly array|string|false $proplist = false,
        private readonly array $queryWords = []
    ) {
    }

    /**
     * Returns the requested properties or false for no restriction.
     *
     * @return string[]|string|false
     */
    public function getProplist(): array|string|false
    {
        return $this->proplist;
    }

    /**
     * Returns the ordered query-word array by value.
     *
     * @return string[]
     */
    public function getQueryWords(): array
    {
        return $this->queryWords;
    }
}
