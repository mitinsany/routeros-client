<?php

declare(strict_types=1);

namespace MitinSany\RouterOS\Enum;

/**
 * Synchronization event names used by diagnostic logs.
 */
enum SynchronizationEventType: string
{
    case ADD = 'add';
    case SET = 'set';
    case REMOVE = 'remove';
    case MOVE = 'move';
    case IGNORE = 'ignore';
    case NO_PASS = 'nopass';
    case ERROR = 'error';
}
