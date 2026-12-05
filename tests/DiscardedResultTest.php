<?php

declare(strict_types=1);

namespace MitinSany\RouterOS\Tests;

use MitinSany\RouterOS\Tests\Support\ScriptedTransport;
use MitinSany\RouterOS\Tests\Support\TestApi;
use PHPUnit\Framework\TestCase;

class DiscardedResultTest extends TestCase
{
    public function testIgnoringLoginAndCommandResultsProducesWarnings()
    {
        $api = new TestApi(new ScriptedTransport([['!done'], ['!done']]));
        $warnings = [];
        set_error_handler(static function ($severity, $message) use (&$warnings) {
            $warnings[] = [$severity, $message];

            return true;
        });
        try {
            $api->connect('router.example', 'admin', 'secret');
            $api->command('/interface/print');
        } finally {
            restore_error_handler();
        }

        $this->assertCount(2, $warnings);
        $this->assertSame(E_USER_WARNING, $warnings[0][0]);
        $this->assertSame(E_USER_WARNING, $warnings[1][0]);
        $this->assertStringContainsString('connect', $warnings[0][1]);
        $this->assertStringContainsString('command', $warnings[1][1]);
    }

    public function testIntentionalVoidCastDoesNotProduceWarnings()
    {
        $api = new TestApi(new ScriptedTransport([['!done']]));
        $warnings = [];
        set_error_handler(static function ($severity, $message) use (&$warnings) {
            $warnings[] = [$severity, $message];

            return true;
        });
        try {
            (void) $api->command('/interface/print');
        } finally {
            restore_error_handler();
        }

        $this->assertSame([], $warnings);
    }
}
