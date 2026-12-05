<?php

declare(strict_types=1);

namespace MitinSany\RouterOS\Protocol;

/**
 * Builds command words and extracts response attributes without changing their bytes.
 *
 * @internal
 */
final class SentenceWords
{
    /**
     * Builds ordered command, attribute and query words without rewriting queries.
     *
     * @param string $command RouterOS command path.
     * @param array $attributes Attribute names and values.
     * @param string[] $queryWords Ordered raw query words.
     * @return string[]
     */
    public static function command($command, $attributes, array $queryWords = []): array
    {
        $words = [$command];
        foreach ($attributes as $key => $value) {
            $words[] = '=' . $key . '=' . $value;
        }
        foreach ($queryWords as $word) {
            $words[] = $word;
        }

        return $words;
    }

    /**
     * Extracts attribute values, preserving embedded equals and the last duplicate.
     *
     * @param array $sentence Raw sentence words; malformed non-attribute entries are skipped.
     * @param bool $excludeTag Exclude the .tag attribute when true.
     * @return string[]
     */
    public static function attributes(array $sentence, $excludeTag = false): array
    {
        $attributes = [];
        foreach ($sentence as $word) {
            if (!is_string($word) || substr($word, 0, 1) !== '=') {
                continue;
            }
            $parts = explode('=', substr($word, 1), 2);
            if (count($parts) === 2 && (!$excludeTag || $parts[0] !== '.tag')) {
                $attributes[$parts[0]] = $parts[1];
            }
        }

        return $attributes;
    }

    /**
     * Returns the first tag in either supported legacy representation.
     *
     * @param string[] $sentence Raw sentence words.
     * @return string|false
     */
    public static function tag(array $sentence): string|false
    {
        foreach ($sentence as $word) {
            if (substr($word, 0, 6) === '=.tag=') {
                return substr($word, 6);
            }
            if (substr($word, 0, 5) === '.tag=') {
                return substr($word, 5);
            }
        }

        return false;
    }

    /**
     * Returns the leading response word, or false for an empty sentence.
     *
     * @param string[] $sentence Raw sentence words.
     * @return string|false
     */
    public static function type(array $sentence)
    {
        return isset($sentence[0]) ? $sentence[0] : false;
    }
}
