<?php

declare(strict_types=1);

namespace MitinSany\RouterOS\Protocol;

use InvalidArgumentException;
use UnexpectedValueException;

/**
 * Encodes and decodes RouterOS API words and variable-length prefixes.
 */
class WordCodec
{
    private const int SINGLE_BYTE_LIMIT = 0x80;
    private const int TWO_BYTE_LIMIT = 0x4000;
    private const int THREE_BYTE_LIMIT = 0x200000;
    private const int FOUR_BYTE_LIMIT = 0x10000000;
    private const int|float MAX_WORD_LENGTH = 0xffffffff;

    /**
     * Encodes an unsigned RouterOS word length.
     *
     * @param int $length Non-negative length through 0xffffffff within the integer range.
     * @return string
     * @throws \InvalidArgumentException The supplied length is invalid.
     */
    public static function encodeLength($length)
    {
        if (!is_int($length) || $length < 0 || $length > self::MAX_WORD_LENGTH) {
            throw new InvalidArgumentException('RouterOS word length is out of range.');
        }

        if ($length < self::SINGLE_BYTE_LIMIT) {
            return chr($length);
        }

        if ($length < self::TWO_BYTE_LIMIT) {
            return chr(($length >> 8) | 0x80) . chr($length & 0xff);
        }

        if ($length < self::THREE_BYTE_LIMIT) {
            return chr(($length >> 16) | 0xc0)
                . chr(($length >> 8) & 0xff)
                . chr($length & 0xff);
        }

        if ($length < self::FOUR_BYTE_LIMIT) {
            return chr(($length >> 24) | 0xe0)
                . chr(($length >> 16) & 0xff)
                . chr(($length >> 8) & 0xff)
                . chr($length & 0xff);
        }

        return "\xf0"
            . chr(($length >> 24) & 0xff)
            . chr(($length >> 16) & 0xff)
            . chr(($length >> 8) & 0xff)
            . chr($length & 0xff);
    }

    /**
     * Decodes a length prefix using the reader for any trailing bytes.
     *
     * @param string $first Exactly one initial prefix byte.
     * @param callable $reader Reads and returns the requested exact number of bytes.
     * @return int
     * @throws \InvalidArgumentException The prefix is invalid/reserved or the reader is not callable.
     * @throws \UnexpectedValueException The reader returns an incomplete or non-string value.
     * @throws \Throwable A reader exception propagates to the caller.
     */
    public static function decodeLength($first, $reader)
    {
        if (!is_string($first) || strlen($first) !== 1) {
            throw new InvalidArgumentException('RouterOS word length prefix must be one byte.');
        }

        $value = ord($first);
        if ($value < 0x80) {
            return $value;
        }

        if ($value < 0xc0) {
            $suffix = self::readExactly($reader, 1);

            return (($value & 0x3f) << 8) | ord($suffix);
        }

        if ($value < 0xe0) {
            $suffix = self::readExactly($reader, 2);

            return (($value & 0x1f) << 16)
                | (ord($suffix[0]) << 8)
                | ord($suffix[1]);
        }

        if ($value < 0xf0) {
            $suffix = self::readExactly($reader, 3);

            return (($value & 0x0f) << 24)
                | (ord($suffix[0]) << 16)
                | (ord($suffix[1]) << 8)
                | ord($suffix[2]);
        }

        if ($value === 0xf0) {
            $suffix = self::readExactly($reader, 4);

            return (ord($suffix[0]) << 24)
                | (ord($suffix[1]) << 16)
                | (ord($suffix[2]) << 8)
                | ord($suffix[3]);
        }

        throw new InvalidArgumentException('RouterOS control byte is reserved.');
    }

    /**
     * Prefixes a binary string with its RouterOS word length.
     *
     * @param string $value Binary word bytes.
     * @return string
     * @throws \InvalidArgumentException The value or its length is invalid.
     */
    public static function encodeWord($value)
    {
        if (!is_string($value)) {
            throw new InvalidArgumentException('RouterOS word must be a string.');
        }

        return self::encodeLength(strlen($value)) . $value;
    }

    /**
     * Reads and decodes one complete binary RouterOS word.
     *
     * @param callable $reader Reads and returns the requested exact number of bytes.
     * @return string
     * @throws \InvalidArgumentException The prefix is invalid/reserved or the reader is not callable.
     * @throws \UnexpectedValueException The reader returns an incomplete word.
     * @throws \Throwable A reader exception propagates to the caller.
     */
    public static function decodeWord($reader)
    {
        $first = self::readExactly($reader, 1);
        $length = self::decodeLength($first, $reader);

        return self::readExactly($reader, $length);
    }

    /**
     * Obtains the requested byte count, returning an empty string for zero.
     *
     * @param callable $reader Byte reader.
     * @param int $length Required byte count.
     * @return string
     * @throws \InvalidArgumentException A non-zero read requires a callable reader.
     * @throws \UnexpectedValueException The reader does not return exactly the requested bytes.
     * @throws \Throwable A reader exception propagates to the caller.
     */
    private static function readExactly($reader, $length)
    {
        if ($length === 0) {
            return '';
        }

        if (!is_callable($reader)) {
            throw new InvalidArgumentException('RouterOS reader must be callable.');
        }

        $value = call_user_func($reader, $length);
        if (!is_string($value) || strlen($value) !== $length) {
            throw new UnexpectedValueException('RouterOS word is incomplete.');
        }

        return $value;
    }
}
