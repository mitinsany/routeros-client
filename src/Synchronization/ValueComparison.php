<?php

declare(strict_types=1);

namespace MitinSany\RouterOS\Synchronization;

/**
 * Legacy RouterOS value comparison shared by diffs and record matching.
 *
 * @internal
 */
final class ValueComparison
{
    /**
     * Applies legacy normalization and empty/false/no comparisons.
     *
     * @param mixed $left First attribute value.
     * @param mixed $right Second attribute value.
     * @return bool
     */
    public static function equivalent($left, $right): bool
    {
        $left = self::normalise($left);
        $right = self::normalise($right);
        if ($left === $right) {
            return true;
        }

        return ($left === '' && ($right === 'false' || $right === 'no'))
            || ($right === '' && ($left === 'false' || $left === 'no'));
    }

    /**
     * Normalizes booleans, null and separators without using JSON.
     *
     * @param mixed $value Attribute value to cast and normalize.
     * @return string
     */
    public static function normalise($value): string
    {
        if ($value === false) {
            $value = 'false';
        } elseif ($value === true) {
            $value = 'true';
        } elseif ($value === null) {
            $value = '';
        } else {
            $value = (string) $value;
        }

        return str_replace(';', ',', $value);
    }

    /**
     * Returns desired fields that are absent or different in the current record.
     *
     * Explicit false and empty-string values remain candidates even when a current
     * attribute is absent.
     *
     * @param array $current Current attribute map.
     * @param array $desired Explicit desired attribute map.
     * @return array
     */
    public static function changes(array $current, array $desired): array
    {
        $changes = [];
        foreach ($desired as $key => $value) {
            if (!array_key_exists($key, $current) || !self::equivalent($current[$key], $value)) {
                $changes[$key] = $value;
            }
        }

        return $changes;
    }
}
