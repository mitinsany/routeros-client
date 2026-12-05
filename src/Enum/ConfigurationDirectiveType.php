<?php

namespace MitinSany\RouterOS\Enum;

/**
 * Supported configuration file directives.
 */
final class ConfigurationDirectiveType
{
    const DEFINE = 'define';
    const CONFIG = 'config';
    const IGNORE = 'ignore';
    const PASS = 'pass';

    /**
     * Prevents instantiation of this constant collection.
     */
    private function __construct()
    {
    }
}
