<?php

declare(strict_types=1);

namespace MitinSany\RouterOS\Tests\Synchronization;

use MitinSany\RouterOS\Synchronization\ReadOptions;
use PHPUnit\Framework\TestCase;

class ReadOptionsTest extends TestCase
{
    public function testUndeclaredOptionsCannotBeAdded()
    {
        $options = new ReadOptions();
        $this->expectException(\Error::class);
        @$options->extra = true;
    }

    public function testOptionsExposeOnlyInspectionMethods()
    {
        $reflection = new \ReflectionClass(ReadOptions::class);
        $this->assertSame([], $reflection->getProperties(\ReflectionProperty::IS_PUBLIC));
        $options = new ReadOptions(false, ['?comment=sync']);
        $queries = $options->getQueryWords();
        $queries[] = '?name=other';
        $this->assertSame(['?comment=sync'], $options->getQueryWords());
    }

    public function testOptionsKeepTheValidatedInputAndQueryOrder()
    {
        $queries = ['?comment=sync', '?name=one', '?#|'];
        $options = new ReadOptions(['.id', 'name'], $queries);
        $queries[] = '?disabled=no';

        $this->assertSame(['.id', 'name'], $options->getProplist());
        $this->assertSame(['?comment=sync', '?name=one', '?#|'], $options->getQueryWords());
        $this->assertFalse((new ReadOptions())->getProplist());
    }

    public function testValidatedQueriesCannotBeChangedAfterConstruction()
    {
        $options = new ReadOptions(false, ['?comment=sync']);
        $this->expectException(\Error::class);
        $options->queryWords[] = '?name=other';
    }
}
