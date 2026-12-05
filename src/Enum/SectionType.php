<?php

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

    private function __construct()
    {
    }
}
