<?php

declare(strict_types=1);

namespace MitinSany\RouterOS\Enum;

/**
 * Synchronization event names used by diagnostic logs.
 */
final class SynchronizationEventType
{
    public const ADD = 'add';
    public const SET = 'set';
    public const REMOVE = 'remove';
    public const MOVE = 'move';
    public const IGNORE = 'ignore';
    public const NO_PASS = 'nopass';
    public const ERROR = 'error';

    /**
     * Prevents instantiation of this constant collection.
     */
    private function __construct()
    {
    }
}
