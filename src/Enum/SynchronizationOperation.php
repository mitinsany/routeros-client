<?php

declare(strict_types=1);

namespace MitinSany\RouterOS\Enum;

/**
 * RouterOS mutations performed by synchronization.
 */
final class SynchronizationOperation
{
    public const ADD = 'add';
    public const SET = 'set';
    public const REMOVE = 'remove';
    public const MOVE = 'move';

    private function __construct()
    {
    }
}
