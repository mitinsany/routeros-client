<?php

declare(strict_types=1);

namespace MitinSany\RouterOS\Enum;

/**
 * RouterOS mutations performed by synchronization.
 */
enum SynchronizationOperation: string
{
    case ADD = 'add';
    case SET = 'set';
    case REMOVE = 'remove';
    case MOVE = 'move';
}
