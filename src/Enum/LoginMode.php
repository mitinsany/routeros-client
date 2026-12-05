<?php

declare(strict_types=1);

namespace MitinSany\RouterOS\Enum;

final class LoginMode
{
    public const AUTO = 'auto';
    public const PLAIN = 'plain';
    public const LEGACY = 'legacy';

    private function __construct()
    {
    }
}
