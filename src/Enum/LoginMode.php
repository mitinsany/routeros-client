<?php

declare(strict_types=1);

namespace MitinSany\RouterOS\Enum;

/**
 * RouterOS authentication exchange selection.
 */
final class LoginMode
{
    const AUTO = 'auto';
    const PLAIN = 'plain';
    const LEGACY = 'legacy';

    /**
     * Prevents instantiation of this constant collection.
     */
    private function __construct()
    {
    }
}
