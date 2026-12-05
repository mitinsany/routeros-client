<?php

declare(strict_types=1);

namespace MitinSany\RouterOS\Tests;

use MitinSany\RouterOS\Tests\Support\EventRecorder;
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
        $this->assertTrue($reflection->isEnum());
        $actual = [];
        foreach ($class::cases() as $case) {
            $actual[$case->name] = $case->value;
        }
        $this->assertSame($expected, $actual);
    }

    public function testSectionRejectsStringsAndOtherNonEnumInputs()
    {
        foreach (['value', 'set', 'addset', 'addset_order', null, false, 0, [], new \stdClass()] as $input) {
            $sync = new \MitinSany\RouterOS\ConfigurationSynchronizer();
            $recorder = new EventRecorder($sync);
            try {
                $sync->section('items', '/queue/simple', $input);
                $this->fail('section() requires a SectionType case.');
            } catch (\TypeError $exception) {
                $this->assertSame([], $recorder->getErrors());
            }
        }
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
