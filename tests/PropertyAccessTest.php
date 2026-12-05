<?php

declare(strict_types=1);

namespace MitinSany\RouterOS\Tests;

use MitinSany\RouterOS\Api;
use MitinSany\RouterOS\ConfigurationSynchronizer;
use MitinSany\RouterOS\Enum\SectionType;
use MitinSany\RouterOS\Tests\Support\ScriptedTransport;
use MitinSany\RouterOS\Tests\Support\TestApi;
use MitinSany\RouterOS\Tests\Support\TestRouterOS;
use MitinSany\RouterOS\Tests\Support\EventRecorder;
use PHPUnit\Framework\TestCase;

class PropertyAccessTest extends TestCase
{
    public function testProductionObjectsHaveNoPublicProperties()
    {
        $classes = [
            'MitinSany\\RouterOS\\Api',
            'MitinSany\\RouterOS\\RouterOS',
            'MitinSany\\RouterOS\\ConfigurationSynchronizer'
        ];
        foreach ($classes as $class) {
            $reflection = new \ReflectionClass($class);
            $this->assertSame([], $reflection->getProperties(\ReflectionProperty::IS_PUBLIC));
        }
    }

    public function testClientSettingsUseAccessors()
    {
        $api = new Api();
        $this->assertFalse($api->isDebug());
        $this->assertSame(8728, $api->getPort());
        $this->assertSame(3, $api->getTimeout());
        $this->assertSame(5, $api->getAttempts());
        $this->assertSame(3, $api->getDelay());
        $api->setDebug(true);
        $api->setPort(8729);
        $api->setAttempts(2);
        $api->setDelay(0);
        $this->assertTrue($api->setTimeout(7));
        $this->assertTrue($api->isDebug());
        $this->assertSame(8729, $api->getPort());
        $this->assertSame(7, $api->getTimeout());
        $this->assertSame(2, $api->getAttempts());
        $this->assertSame(0, $api->getDelay());
        $this->assertNull($api->getErrorNo());
        $this->assertNull($api->getErrorString());
        $this->assertFalse(method_exists($api, 'setConnected'));
        $this->assertFalse(method_exists($api, 'getSocket'));
    }

    public function testTimeoutAccessorUpdatesTheActiveTransport()
    {
        $transport = new ScriptedTransport([['!done']]);
        $api = new TestApi($transport);
        $api->setTimeout(7);
        $this->assertTrue($api->connect('unused', 'user', 'password'));
        $this->assertSame(7, $transport->timeout);
        $this->assertTrue($api->setTimeout(9));
        $this->assertSame(9, $transport->timeout);
        $this->assertSame(9, $api->getTimeout());
    }

    public function testInvalidTimeoutDoesNotChangeConfiguration()
    {
        $api = new Api();
        try {
            $api->setTimeout(-1);
            $this->fail('Invalid timeout must be rejected.');
        } catch (\InvalidArgumentException $exception) {
            $this->assertSame(3, $api->getTimeout());
        }
    }

    public function testRouterSettingsUseAccessors()
    {
        $router = new TestRouterOS(new ScriptedTransport([]));
        $this->assertFalse($router->isReadOnly());
        $this->assertNull($router->getHostname());
        $router->setHostname('edge');
        $router->setReadOnly(true);
        $this->assertSame('edge', $router->getHostname());
        $this->assertTrue($router->isReadOnly());
        $this->assertFalse($router->remove('/queue/simple', '*1'));
    }

    public function testSynchronizerVariablesAndOutputsUseAccessors()
    {
        $sync = new ConfigurationSynchronizer();
        $recorder = new EventRecorder($sync);
        $sync->setVariable('router', 'edge');
        $this->assertTrue($sync->hasVariable('router'));
        $this->assertSame('edge', $sync->getVariable('router'));
        $vars = $sync->getVariables();
        $vars['router'] = 'changed';
        $this->assertSame('edge', $sync->getVariable('router'));
        $this->assertSame('edge', $sync->variable('router'));
        $sync->unsetVariable('router');
        $this->assertFalse($sync->hasVariable('router'));
        $this->assertNull($sync->getVariable('router'));
        $sync->setVariable('empty', null);
        $this->assertFalse($sync->hasVariable('empty'));
        $this->assertFalse($sync->isShowIgnored());
        $sync->setShowIgnored(true);
        $sync->setCurrentContext('test');
        $this->assertTrue($sync->isShowIgnored());
        $this->assertSame('test', $sync->getCurrentContext());
        $sync->error('failure');
        $logs = $recorder->getLogs();
        $logs[] = 'forged';
        $this->assertSame(['failure'], $recorder->getLogs());
        $this->assertSame(['failure'], $recorder->getErrors());
    }

    public function testSynchronizationReadsDiagnosticsFromTheRealClient()
    {
        $transport = new ScriptedTransport([
            ['!re', '=name=old'],
            ['!done'],
            ['!trap', '=message=operation denied'],
            ['!done']
        ]);
        $router = new TestRouterOS($transport);
        $sync = new ConfigurationSynchronizer();
        $recorder = new EventRecorder($sync);
        $sync->section('identity', '/system/identity', SectionType::VALUE);
        $sync->config('identity', ['name' => 'new']);

        $this->assertFalse($sync->update($router));
        $this->assertSame(['set failed /system/identity: operation denied'], $recorder->getErrors());
    }

    public function testMagicVariableWritesAreRejected()
    {
        $sync = new ConfigurationSynchronizer();
        $recorder = new EventRecorder($sync);
        try {
            $sync->router = 'edge';
            $this->fail('Use setVariable() instead.');
        } catch (\LogicException $exception) {
            $this->assertFalse($sync->hasVariable('router'));
        }
    }
}
