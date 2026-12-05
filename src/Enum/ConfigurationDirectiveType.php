<?php

declare(strict_types=1);

namespace MitinSany\RouterOS\Enum;

/**
 * Supported configuration file directives.
 */
final class ConfigurationDirectiveType
{
    public const DEFINE = 'define';
    public const CONFIG = 'config';
    public const IGNORE = 'ignore';
    public const PASS = 'pass';

    /**
     * Prevents instantiation of this constant collection.
     */
    private function __construct()
    {
    }
}
