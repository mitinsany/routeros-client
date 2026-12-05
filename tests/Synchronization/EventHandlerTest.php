<?php

declare(strict_types=1);

namespace MitinSany\RouterOS\Tests\Synchronization;

use MitinSany\RouterOS\ConfigurationSynchronizer;
use MitinSany\RouterOS\Enum\SectionType;
use MitinSany\RouterOS\Enum\SynchronizationEventType;
use MitinSany\RouterOS\Enum\SynchronizationOperation;
use MitinSany\RouterOS\Synchronization\SynchronizationEvent;
use MitinSany\RouterOS\Tests\Support\SynchronizingRouter;
use PHPUnit\Framework\TestCase;

class EventHandlerTest extends TestCase
{
    public function testSynchronizerExposesACallbackInsteadOfLogStorage()
    {
        $sync = new ConfigurationSynchronizer();
        $this->assertTrue(method_exists($sync, 'setEventHandler'));
        $this->assertFalse(method_exists($sync, 'getLogs'));
        $this->assertFalse(method_exists($sync, 'getErrors'));
        $reflection = new \ReflectionClass($sync);
        $this->assertFalse($reflection->hasProperty('logs'));
        $this->assertFalse($reflection->hasProperty('errors'));
    }

    public function testEventIsAnImmutableSnapshot()
    {
        $this->assertTrue(class_exists('MitinSany\\RouterOS\\Synchronization\\SynchronizationEvent'));
        $event = new SynchronizationEvent(
            SynchronizationEventType::ERROR,
            '/records',
            '*1',
            null,
            SynchronizationOperation::SET,
            'denied'
        );
        $this->assertSame(SynchronizationEventType::ERROR, $event->getType());
        $this->assertSame('/records', $event->getPath());
        $this->assertSame('*1', $event->getId());
        $this->assertNull($event->getBeforeId());
        $this->assertSame(SynchronizationOperation::SET, $event->getOperation());
        $this->assertSame('denied', $event->getMessage());
        $reflection = new \ReflectionClass($event);
        $this->assertTrue($reflection->isFinal());
        foreach ($reflection->getProperties() as $property) {
            $this->assertTrue($property->isPrivate());
        }
        foreach ($reflection->getMethods(\ReflectionMethod::IS_PUBLIC) as $method) {
            $this->assertFalse(strpos($method->getName(), 'set') === 0);
        }
    }

    public function testSetEmitsAnEventWithoutConfigurationValues()
    {
        $events = [];
        $sync = new ConfigurationSynchronizer();
        $sync->setEventHandler(function (SynchronizationEvent $event) use (&$events) {
            $events[] = $event;
        });
        $sync->section('items', '/records', SectionType::SET, 'name');
        $sync->config('items', ['name' => 'one', 'password' => 'do-not-log']);
        $router = new SynchronizingRouter();
        $router->responses['/records'] = [['.id' => '*1', 'name' => 'one']];

        $this->assertTrue($sync->update($router));
        $this->assertCount(1, $events);
        $this->assertSame(SynchronizationEventType::SET, $events[0]->getType());
        $this->assertSame('/records', $events[0]->getPath());
        $this->assertSame('*1', $events[0]->getId());
        $this->assertNull($events[0]->getMessage());
        $this->assertFalse(strpos(serialize($events[0]), 'do-not-log') !== false);
    }

    public function testFailureCarriesOperationAndRouterDiagnostic()
    {
        $events = [];
        $sync = new ConfigurationSynchronizer();
        $sync->setEventHandler(function ($event) use (&$events) {
            $events[] = $event;
        });
        $sync->config('/records', ['name' => 'one']);
        $router = new SynchronizingRouter();
        $router->failures['set'] = true;
        $router->errorString = 'denied';

        $this->assertFalse($sync->update($router));
        $this->assertCount(1, $events);
        $this->assertSame(SynchronizationEventType::ERROR, $events[0]->getType());
        $this->assertSame(SynchronizationOperation::SET, $events[0]->getOperation());
        $this->assertSame('/records', $events[0]->getPath());
        $this->assertSame('denied', $events[0]->getMessage());
    }

    public function testNoHandlerDoesNotChangeResultsAndStateResetsOnNextRun()
    {
        $sync = new ConfigurationSynchronizer();
        $sync->config('/records', ['name' => 'one']);
        $router = new SynchronizingRouter();
        $router->failures['set'] = true;
        $this->assertFalse($sync->update($router));
        unset($router->failures['set']);
        $this->assertTrue($sync->update($router));
        $router->failures['set'] = true;
        $sync->continueOnError();
        $this->assertTrue($sync->update($router));
    }

    public function testHandlerCanBeReplacedAndDetached()
    {
        $first = [];
        $second = [];
        $sync = new ConfigurationSynchronizer();
        $sync->setEventHandler(function ($event) use (&$first) {
            $first[] = $event;
        });
        $sync->error('first');
        $sync->setEventHandler(function ($event) use (&$second) {
            $second[] = $event;
        });
        $sync->error('second');
        $sync->setEventHandler(null);
        $this->assertFalse($sync->error('discard'));
        $this->assertCount(1, $first);
        $this->assertCount(1, $second);
    }

    public function testHandlerExceptionStopsFurtherMutations()
    {
        $sync = new ConfigurationSynchronizer();
        $sync->config('/first', ['name' => 'one']);
        $sync->config('/second', ['name' => 'two']);
        $sync->setEventHandler(function ($event) {
            throw new \RuntimeException('logger unavailable');
        });
        $router = new SynchronizingRouter();
        try {
            $sync->update($router);
            $this->fail('Handler exceptions must propagate.');
        } catch (\RuntimeException $exception) {
            $this->assertSame('logger unavailable', $exception->getMessage());
            $this->assertSame([['set', '/first', ['name' => 'one']]], $router->mutatingRecords());
        }
    }

    public function testMoveCarriesTheDestinationId()
    {
        $events = [];
        $sync = new ConfigurationSynchronizer();
        $sync->setEventHandler(function ($event) use (&$events) {
            $events[] = $event;

            return false;
        });
        $sync->section('items', '/records', SectionType::ADD_SET_ORDER, 'name');
        $sync->config('items', ['name' => 'first']);
        $sync->config('items', ['name' => 'second']);
        $router = new SynchronizingRouter();
        $router->responses['/records'] = [
            ['.id' => '*2', 'name' => 'second'],
            ['.id' => '*1', 'name' => 'first']
        ];

        $this->assertTrue($sync->update($router));
        $this->assertCount(1, $events);
        $this->assertSame(SynchronizationEventType::MOVE, $events[0]->getType());
        $this->assertSame('*1', $events[0]->getId());
        $this->assertSame('*2', $events[0]->getBeforeId());
    }

    public function testAddEventCarriesAKnownNewId()
    {
        $events = [];
        $sync = new ConfigurationSynchronizer();
        $sync->setEventHandler(function ($event) use (&$events) {
            $events[] = $event;
        });
        $sync->section('items', '/records', SectionType::ADD_SET, 'name');
        $sync->config('items', ['name' => 'new']);
        $this->assertTrue($sync->update(new SynchronizingRouter()));
        $this->assertCount(1, $events);
        $this->assertSame(SynchronizationEventType::ADD, $events[0]->getType());
        $this->assertSame('*new1', $events[0]->getId());
    }

    public function testReadFailureEmitsTheSectionPath()
    {
        $events = [];
        $sync = new ConfigurationSynchronizer();
        $sync->setEventHandler(function ($event) use (&$events) {
            $events[] = $event;
        });
        $sync->section('items', '/records', SectionType::VALUE);
        $router = new SynchronizingRouter();
        $router->failures['getAll'] = true;

        $this->assertFalse($sync->update($router));
        $this->assertCount(1, $events);
        $this->assertSame(SynchronizationEventType::ERROR, $events[0]->getType());
        $this->assertSame('/records', $events[0]->getPath());
        $this->assertNull($events[0]->getOperation());
    }

    public function testInvalidHandlerIsRejected()
    {
        $sync = new ConfigurationSynchronizer();
        try {
            $sync->setEventHandler('missing_routeros_event_callback');
            $this->fail('Invalid handlers must be rejected.');
        } catch (\InvalidArgumentException $exception) {
            $this->assertTrue(true);
        }
    }
}
