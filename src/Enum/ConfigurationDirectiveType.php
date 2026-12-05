<?php

declare(strict_types=1);

namespace MitinSany\RouterOS\Enum;

/**
 * Supported configuration file directives.
 */
enum ConfigurationDirectiveType: string
{
    case DEFINE = 'define';
    case CONFIG = 'config';
    case IGNORE = 'ignore';
    case PASS = 'pass';
}
