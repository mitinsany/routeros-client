<?php

declare(strict_types=1);

namespace MitinSany\RouterOS\Tests;

use MitinSany\RouterOS\ConfigurationSynchronizer;
use MitinSany\RouterOS\Enum\SectionType;
use MitinSany\RouterOS\Tests\Support\RecordingRouter;
use PHPUnit\Framework\TestCase;

class ConfigurationSynchronizerTest extends TestCase
{
    public function testNamedAttributesCanBePassedToVariadicHelpers()
    {
        $sync = new ConfigurationSynchronizer();
        $sync->configureWithArguments('/queue/simple', name: 'client', comment: 'sync');
        $router = new RecordingRouter();

        $this->assertTrue($sync->update($router));
        $this->assertSame(
            [['/queue/simple', ['name' => 'client', 'comment' => 'sync']]],
            $router->sets
        );
    }

    public function testArgumentHelpersPreserveOrderAndPassIgnoreRules()
    {
        $sync = new ConfigurationSynchronizer();
        $sync->passWithArguments('/queue/simple', 'comment=sync');
        $sync->ignoreWithArguments('/queue/simple', 'name=ignored');
        $sync->configureWithArguments('/queue/simple', 'name=last', 'comment=sync');
        $sync->configureReversedWithArguments('/queue/simple', 'name=first', 'comment=sync');
        $sync->configureWithArguments('/queue/simple', 'name=ignored', 'comment=sync');
        $sync->configureWithArguments('/queue/simple', 'name=manual', 'comment=manual');
        $router = new RecordingRouter();

        $this->assertTrue($sync->update($router));
        $this->assertSame(
            [
                ['/queue/simple', ['name' => 'first', 'comment' => 'sync']],
                ['/queue/simple', ['name' => 'last', 'comment' => 'sync']]
            ],
            $router->sets
        );
    }

    public function testVariablesAreAvailableThroughAccessorsAndReplacement()
    {
        $synchronizer = new ConfigurationSynchronizer();
        $synchronizer->setVariable('router', 'edge');

        $this->assertSame('edge', $synchronizer->variable('router'));
        $this->assertSame('queue-edge', $synchronizer->replace('queue-{{router}}'));
        $this->assertTrue($synchronizer->hasVariable('router'));
    }

    public function testUpdateAppliesConfigurationAfterVariableReplacement()
    {
        $synchronizer = new ConfigurationSynchronizer();
        $synchronizer->define('router', 'edge');
        $synchronizer->config('/queue/simple', ['name' => '{{router}}', 'comment' => 'managed']);
        $router = new RecordingRouter();

        $this->assertTrue($synchronizer->update($router));
        $this->assertSame(
            [['/queue/simple', ['name' => 'edge', 'comment' => 'managed']]],
            $router->sets
        );
    }

    public function testIgnoreSkipsMatchingConfiguration()
    {
        $synchronizer = new ConfigurationSynchronizer();
        $synchronizer->config('/queue/simple', ['name' => 'skip']);
        $synchronizer->ignore('/queue/simple', ['name' => 'skip']);
        $router = new RecordingRouter();

        $this->assertTrue($synchronizer->update($router));
        $this->assertSame([], $router->sets);
    }

    public function testPassRulesExcludeConfigurationThatDoesNotMatch()
    {
        $synchronizer = new ConfigurationSynchronizer();
        $synchronizer->config('/queue/simple', ['name' => 'edge', 'comment' => 'manual']);
        $synchronizer->pass('/queue/simple', ['comment' => 'managed']);
        $router = new RecordingRouter();

        $this->assertTrue($synchronizer->update($router));
        $this->assertSame([], $router->sets);
    }

    public function testParseFileLoadsIndependentConfigurationGrammar()
    {
        $synchronizer = new ConfigurationSynchronizer();
        $router = new RecordingRouter();

        $this->assertTrue($synchronizer->parseFile(__DIR__ . '/fixtures/synchronizer.conf'));
        $this->assertTrue($synchronizer->update($router));
        $this->assertSame(
            [['/queue/simple', ['name' => 'edge', 'comment' => 'managed']]],
            $router->sets
        );
    }

    public function testUpdateSectionOnlyAppliesRegisteredSectionPath()
    {
        $synchronizer = new ConfigurationSynchronizer();
        $synchronizer->section('queues', '/queue/simple', SectionType::SET, 'name');
        $synchronizer->config('/queue/simple', ['name' => 'edge']);
        $synchronizer->config('/ip/address', ['address' => '192.0.2.1/24']);
        $router = new RecordingRouter();
        $router->responses['/queue/simple'] = [
            ['.id' => '*1', 'name' => 'edge', 'comment' => 'old']
        ];

        $this->assertTrue($synchronizer->updateSection($router, 'queues'));
        $this->assertSame([], $router->sets);
    }
}
