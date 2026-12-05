<?php

declare(strict_types=1);

namespace MitinSany\RouterOS\Enum;

/**
 * Configuration section reconciliation modes.
 */
enum SectionType: string
{
    case VALUE = 'value';
    case SET = 'set';
    case ADD_SET = 'addset';
    case ADD_SET_ORDER = 'addset_order';
}
