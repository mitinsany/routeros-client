<?php

declare(strict_types=1);

namespace MitinSany\RouterOS\Tests\Synchronization;

use MitinSany\RouterOS\ConfigurationSynchronizer;
use MitinSany\RouterOS\Enum\SectionType;
use MitinSany\RouterOS\Tests\Support\SynchronizingRouter;
use MitinSany\RouterOS\Tests\Support\EventRecorder;
use PHPUnit\Framework\TestCase;

class OperationFailureTest extends TestCase
{
    /** @dataProvider failureModes */
    public function testMutationFailuresRespectModeAndPreserveDiagnostics($operation, $tolerant)
    {
        $sync = new ConfigurationSynchronizer();
        $recorder = new EventRecorder($sync);
        $sync->continueOnError($tolerant);
        $type = $operation === 'value' ? SectionType::VALUE
            : ($operation === 'move' ? SectionType::ADD_SET_ORDER : SectionType::ADD_SET);
        $sync->section('records', '/records', $type, 'name', ['comment' => 'sync']);
        $sync->pass('records', ['comment' => 'sync']);
        $router = new SynchronizingRouter();
        $router->errorString = 'operation denied';
        $router->responses['/records'] = [];
        $actualOperation = $operation === 'value' ? 'set' : $operation;
        if ($operation === 'set' || $operation === 'value') {
            $sync->config('records', ['name' => 'one', 'target' => 'new']);
            $router->responses['/records'] = [
                ['.id' => '*1', 'name' => 'one', 'comment' => 'sync', 'target' => 'old']
            ];
        } elseif ($operation === 'add') {
            $sync->config('records', ['name' => 'one']);
        } elseif ($operation === 'remove') {
            $router->responses['/records'] = [['.id' => '*1', 'name' => 'old', 'comment' => 'sync']];
        } else {
            $sync->config('records', ['name' => 'one']);
            $sync->config('records', ['name' => 'two']);
            $router->responses['/records'] = [
                ['.id' => '*2', 'name' => 'two', 'comment' => 'sync'],
                ['.id' => '*1', 'name' => 'one', 'comment' => 'sync']
            ];
        }
        $router->failures[$actualOperation] = true;
        $sync->section('after', '/system/identity', SectionType::VALUE);
        $sync->config('after', ['name' => 'unchanged']);
        $router->responses['/system/identity'] = [['name' => 'unchanged']];

        $this->assertSame($tolerant, $sync->update($router));
        $id = $operation === 'value' || $operation === 'add' ? '' : ' *1';
        $errors = [$actualOperation . ' failed /records' . $id . ': operation denied'];
        if ($operation === 'move' && $tolerant) {
            $errors[] = 'move failed /records *2: operation denied';
        }
        $this->assertSame($errors, $recorder->getErrors());
        $this->assertSame($recorder->getErrors(), $recorder->getLogs());
        $last = end($router->records);
        $this->assertSame($tolerant ? 'getAll' : $actualOperation, $last[0]);
        $this->assertSame($tolerant ? '/system/identity' : '/records', $last[1]);
    }

    public function failureModes()
    {
        $cases = [];
        foreach (['set', 'value', 'add', 'remove', 'move'] as $operation) {
            $cases[] = [$operation, false];
            $cases[] = [$operation, true];
        }

        return $cases;
    }

    public function testStandaloneErrorsContinueWithCallerOwnedRecorder()
    {
        $sync = new ConfigurationSynchronizer();
        $recorder = new EventRecorder($sync);
        $sync->continueOnError();
        $sync->config('/first', ['name' => 'one']);
        $sync->config('/second', ['name' => 'two']);
        $router = new SynchronizingRouter();
        $router->failures['set'] = true;

        $this->assertTrue($sync->update($router));
        $this->assertSame(['set failed /first', 'set failed /second'], $recorder->getErrors());
        unset($router->failures['set']);
        $recorder->clear();
        $this->assertTrue($sync->update($router));
        $this->assertSame([], $recorder->getErrors());
        $this->assertSame(['set /first', 'set /second'], $recorder->getLogs());
    }
}
