<?php

declare(strict_types=1);

namespace MitinSany\RouterOS\Enum;

/**
 * RouterOS authentication exchange selection.
 */
final class LoginMode
{
    public const AUTO = 'auto';
    public const PLAIN = 'plain';
    public const LEGACY = 'legacy';

    /**
     * Prevents instantiation of this constant collection.
     */
    private function __construct()
    {
    }
}
