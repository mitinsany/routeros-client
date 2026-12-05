<?php

declare(strict_types=1);

namespace MitinSany\RouterOS\Synchronization;

/**
 * Looks up desired records while preserving legacy matching and duplicate order.
 *
 * @internal
 */
final class DesiredRecordIndex
{
    /**
     * @var array[] Desired attribute records.
     */
    private array $desired;
    /**
     * @var string[] Ordered matching fields.
     */
    private array $keys;
    /**
     * @var array Serialized keys mapped to queues of desired indexes.
     */
    private array $index;
    /**
     * @var bool[] Desired indexes already consumed by static matches.
     */
    private array $matched = [];
    /**
     * @var int[] Current bucket offsets keyed by serialized matching values.
     */
    private array $cursors = [];

    /**
     * Builds a desired-record index with queues for duplicate matching keys.
     *
     * @param array[] $desired Desired attribute records.
     * @param string[] $keys Ordered matching field names.
     */
    public function __construct(array $desired, array $keys)
    {
        $this->desired = $desired;
        $this->keys = $keys;
        $this->index = $this->buildDesiredIndex($desired, $keys);
    }

    /**
     * Finds an available desired index without consuming it.
     *
     * The caller marks a successful static match with markMatched().
     *
     * @param array $record Current record attributes.
     * @return int|string|false
     */
    public function find(array $record): int|string|false
    {
        $desired = $this->desired;
        $keys = $this->keys;
        $desiredIndex = $this->index;

        if (count($keys) === 0) {
            return false;
        }

        $matchKey = $this->matchKey($record, $keys);
        if ($matchKey !== false && isset($desiredIndex[$matchKey])) {
            $cursor = isset($this->cursors[$matchKey]) ? $this->cursors[$matchKey] : 0;
            $bucket = $desiredIndex[$matchKey];
            while (isset($bucket[$cursor])) {
                $index = $bucket[$cursor];
                if (isset($this->matched[$index])) {
                    $cursor++;
                    $this->cursors[$matchKey] = $cursor;
                    continue;
                }
                if ($this->keysMatch($record, $desired[$index], $keys)) {
                    return $index;
                }
                $cursor++;
            }
        }

        if (!$this->needsLegacyKeyFallback($record, $keys)) {
            return false;
        }

        foreach ($desired as $index => $attributes) {
            if (isset($this->matched[$index])) {
                continue;
            }
            if ($this->keysMatch($record, $attributes, $keys)) {
                return $index;
            }
        }

        return false;
    }

    /**
     * Consumes a matched desired index after a successful static-record match.
     *
     * Dynamic-record removal does not claim the desired slot.
     *
     * @param int|string $index Desired array key.
     * @return void
     */
    public function markMatched(int|string $index): void
    {
        $this->matched[$index] = true;
    }

    /**
     * Builds key buckets retaining desired-record order.
     *
     * @param array[] $desired Desired attribute records.
     * @param string[] $keys Matching field names.
     * @return array
     */
    private function buildDesiredIndex(array $desired, array $keys): array
    {
        $index = [];
        if (count($keys) === 0) {
            return $index;
        }

        foreach ($desired as $position => $attributes) {
            $matchKey = $this->matchKey($attributes, $keys);
            if ($matchKey === false) {
                continue;
            }
            if (!isset($index[$matchKey])) {
                $index[$matchKey] = [];
            }
            $index[$matchKey][] = $position;
        }

        return $index;
    }

    /**
     * Serializes normalized matching fields, preserving binary values.
     *
     * @param array $attributes Record attributes.
     * @param string[] $keys Ordered matching field names.
     * @return string|false
     */
    private function matchKey(array $attributes, array $keys): string|false
    {
        $values = [];
        foreach ($keys as $key) {
            if (!array_key_exists($key, $attributes)) {
                return false;
            }
            $values[] = ValueComparison::normalise($attributes[$key]);
        }

        return serialize($values);
    }

    /**
     * Checks every matching field using the legacy comparator.
     *
     * @param array $record Current attributes.
     * @param array $attributes Desired attributes.
     * @param string[] $keys Matching field names.
     * @return bool
     */
    private function keysMatch(array $record, array $attributes, array $keys): bool
    {
        foreach ($keys as $key) {
            if (
                !array_key_exists($key, $record)
                || !array_key_exists($key, $attributes)
                || !ValueComparison::equivalent($record[$key], $attributes[$key])
            ) {
                return false;
            }
        }

        return true;
    }

    /**
     * Detects keys requiring the legacy empty/false/no fallback search.
     *
     * @param array $record Current attributes.
     * @param string[] $keys Matching field names.
     * @return bool
     */
    private function needsLegacyKeyFallback(array $record, array $keys): bool
    {
        foreach ($keys as $key) {
            if (!array_key_exists($key, $record)) {
                return false;
            }
            $value = ValueComparison::normalise($record[$key]);
            if ($value === '' || $value === 'false' || $value === 'no') {
                return true;
            }
        }

        return false;
    }
}
