<?php

declare(strict_types=1);

namespace MitinSany\RouterOS\Tests;

use PHPUnit\Framework\TestCase;

class SynchronizationEnumsTest extends TestCase
{
    /** @dataProvider enumerationContracts */
    public function testEnumerationValuesAreStable($name, array $expected)
    {
        $class = 'MitinSany\\RouterOS\\Enum\\' . $name;
        $this->assertTrue(class_exists($class), $class . ' must be autoloadable.');
        $reflection = new \ReflectionClass($class);
        $this->assertTrue($reflection->isFinal());
        $this->assertSame($expected, $reflection->getConstants());
        $this->assertTrue($reflection->getConstructor()->isPrivate());
    }

    public function enumerationContracts()
    {
        return [
            ['SectionType', ['VALUE' => 'value', 'SET' => 'set', 'ADD_SET' => 'addset',
                'ADD_SET_ORDER' => 'addset_order']],
            ['ConfigurationDirectiveType', ['DEFINE' => 'define', 'CONFIG' => 'config',
                'IGNORE' => 'ignore', 'PASS' => 'pass']],
            ['SynchronizationOperation', ['ADD' => 'add', 'SET' => 'set', 'REMOVE' => 'remove', 'MOVE' => 'move']],
            ['SynchronizationEventType', ['ADD' => 'add', 'SET' => 'set', 'REMOVE' => 'remove',
                'MOVE' => 'move', 'IGNORE' => 'ignore', 'NO_PASS' => 'nopass', 'ERROR' => 'error']]
        ];
    }
}
