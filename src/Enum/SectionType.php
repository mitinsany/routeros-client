<?php

declare(strict_types=1);

namespace MitinSany\RouterOS\Enum;

/**
 * Configuration section reconciliation modes.
 */
final class SectionType
{
    public const VALUE = 'value';
    public const SET = 'set';
    public const ADD_SET = 'addset';
    public const ADD_SET_ORDER = 'addset_order';

    /**
     * Prevents instantiation of this constant collection.
     */
    private function __construct()
    {
    }
}
