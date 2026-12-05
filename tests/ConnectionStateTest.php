<?php

declare(strict_types=1);

namespace MitinSany\RouterOS\Tests;

use MitinSany\RouterOS\Api;
use PHPUnit\Framework\TestCase;

class ConnectionStateTest extends TestCase
{
    public function testConnectionStateIsPrivateAndInitiallyDisconnected()
    {
        $property = new \ReflectionProperty('MitinSany\\RouterOS\\Api', 'connected');
        $this->assertTrue($property->isPrivate());
        $this->assertFalse((new Api())->isConnected());
    }

    public function testOutsideWriteFailsOnTheMinimumRuntime()
    {
        $code = 'require getenv("ROUTEROS_TEST_VENDOR") . "/autoload.php";'
            . '$api = new \\MitinSany\\RouterOS\\Api(); $api->connected = true;';
        $output = [];
        $status = 0;
        exec(escapeshellarg(PHP_BINARY) . ' -r ' . escapeshellarg($code) . ' 2>&1', $output, $status);

        $this->assertNotSame(0, $status);
        $this->assertNotSame(false, strpos(implode("\n", $output), 'Cannot access private property'));
    }
}
