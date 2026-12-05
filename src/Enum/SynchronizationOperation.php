<?php

declare(strict_types=1);

namespace MitinSany\RouterOS\Enum;

/**
 * RouterOS mutations performed by synchronization.
 */
final class SynchronizationOperation
{
    const ADD = 'add';
    const SET = 'set';
    const REMOVE = 'remove';
    const MOVE = 'move';

    /**
     * Prevents instantiation of this constant collection.
     */
    private function __construct()
    {
    }
}
