<?php

declare(strict_types=1);

namespace MitinSany\RouterOS\Enum;

/**
 * RouterOS authentication exchange selection.
 */
enum LoginMode: string
{
    case AUTO = 'auto';
    case PLAIN = 'plain';
    case LEGACY = 'legacy';
}
