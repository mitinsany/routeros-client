<?php

declare(strict_types=1);

namespace MitinSany\RouterOS\Enum;

/**
 * Synchronization event names used by diagnostic logs.
 */
final class SynchronizationEventType
{
    const ADD = 'add';
    const SET = 'set';
    const REMOVE = 'remove';
    const MOVE = 'move';
    const IGNORE = 'ignore';
    const NO_PASS = 'nopass';
    const ERROR = 'error';

    /**
     * Prevents instantiation of this constant collection.
     */
    private function __construct()
    {
    }
}
