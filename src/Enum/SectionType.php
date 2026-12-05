<?php

declare(strict_types=1);

namespace MitinSany\RouterOS\Enum;

/**
 * Configuration section reconciliation modes.
 */
final class SectionType
{
    const VALUE = 'value';
    const SET = 'set';
    const ADD_SET = 'addset';
    const ADD_SET_ORDER = 'addset_order';

    /**
     * Prevents instantiation of this constant collection.
     */
    private function __construct()
    {
    }
}
