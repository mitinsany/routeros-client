<?php

declare(strict_types=1);

namespace MitinSany\RouterOS\Enum;

enum LoginMode: string
{
    case AUTO = 'auto';
    case PLAIN = 'plain';
    case LEGACY = 'legacy';
}
