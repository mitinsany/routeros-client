<?php

declare(strict_types=1);

namespace MitinSany\RouterOS\Tests;

use MitinSany\RouterOS\Api;
use MitinSany\RouterOS\Enum\LoginMode;
use MitinSany\RouterOS\Tests\Support\ScriptedTransport;
use MitinSany\RouterOS\Tests\Support\TestApi;
use PHPUnit\Framework\TestCase;

class ApiTest extends TestCase
{
    public function testConnectedStateCannotBeForgedFromOutside()
    {
        $api = new Api();
        $this->assertFalse($api->isConnected());
        $this->expectException(\Error::class);
        $api->connected = true;
    }

    public function testLoginModeIsNativeBackedEnum()
    {
        $this->assertTrue(enum_exists(LoginMode::class));
        $this->assertSame(
            ['auto', 'plain', 'legacy'],
            array_map(fn (LoginMode $mode) => $mode->value, LoginMode::cases())
        );
    }

    public function testConnectRejectsStringsAndOtherNonEnumInputsBeforeTransportUse()
    {
        foreach (['auto', 'plain', 'legacy', 'unknown', null, false, 42, [], new \stdClass()] as $invalid) {
            $transport = new ScriptedTransport([['!done']]);
            $api = new TestApi($transport);
            try {
                $result = $api->connect('router.example', 'admin', 'secret', $invalid);
                $this->fail('Only LoginMode enum cases may be passed to connect().');
            } catch (\TypeError $exception) {
                $this->assertSame([], $transport->sentences);
                $this->assertNull($transport->timeout);
            }
        }
    }

    public function testDefaultConnectUsesAutoModeAndSendsOneModernRequest()
    {
        $transport = new ScriptedTransport([['!done']]);
        $api = new TestApi($transport);

        $this->assertTrue($api->connect('router.example', 'admin', 'secret'));
        $this->assertTrue($api->isConnected());
        $this->assertSame(3, $transport->timeout);
        $this->assertSame(
            [['/login', '=name=admin', '=password=secret']],
            $transport->sentences
        );
    }

    public function testPlainLoginSendsOneRequestWithoutFallback()
    {
        $transport = new ScriptedTransport([['!done']]);
        $api = new TestApi($transport);

        $this->assertTrue($api->connect('router.example', 'admin', 'secret', LoginMode::PLAIN));
        $this->assertSame(
            [['/login', '=name=admin', '=password=secret']],
            $transport->sentences
        );
    }

    public function testPlainLoginRejectsLegacyChallengeWithoutFallback()
    {
        $transport = new ScriptedTransport([['!done', '=ret=0123456789abcdef0123456789abcdef']]);
        $api = new TestApi($transport);

        $this->assertFalse($api->connect('router.example', 'admin', 'secret', LoginMode::PLAIN));
        $this->assertCount(1, $transport->sentences);
    }

    public function testLegacyLoginSendsChallengeAndResponseRequests()
    {
        $challenge = '0123456789abcdef0123456789abcdef';
        $transport = new ScriptedTransport(
            [
                ['!done', '=ret=' . $challenge],
                ['!done']
            ]
        );
        $api = new TestApi($transport);

        $this->assertTrue($api->connect('router.example', 'admin', 'secret', LoginMode::LEGACY));
        $this->assertSame(
            [
                ['/login'],
                ['/login', '=name=admin', '=response=00ebbe7c3df6b3d902bfd1f355c6e63289']
            ],
            $transport->sentences
        );
    }

    public function testAutoLoginFallsBackToLegacyChallengeOnSameTransport()
    {
        $challenge = '0123456789abcdef0123456789abcdef';
        $transport = new ScriptedTransport(
            [
                ['!done', '=ret=' . $challenge],
                ['!done']
            ]
        );
        $api = new TestApi($transport);

        $this->assertTrue($api->connect('router.example', 'admin', 'secret'));
        $this->assertSame(
            [
                ['/login', '=name=admin', '=password=secret'],
                ['/login', '=name=admin', '=response=00ebbe7c3df6b3d902bfd1f355c6e63289']
            ],
            $transport->sentences
        );
    }

    public function testAutoLoginDoesNotFallbackAfterTrap()
    {
        $transport = new ScriptedTransport([['!trap', '=message=denied'], ['!done']]);
        $api = new TestApi($transport);

        $this->assertFalse($api->connect('router.example', 'admin', 'wrong'));
        $this->assertSame('denied', $api->getErrorString());
        $this->assertCount(1, $transport->sentences);
    }

    public function testAutoLoginDoesNotFallbackAfterFatalReply()
    {
        $transport = new ScriptedTransport([['!fatal', '=message=closed']]);
        $api = new TestApi($transport);

        $this->assertFalse($api->connect('router.example', 'admin', 'secret'));
        $this->assertSame('closed', $api->getErrorString());
        $this->assertCount(1, $transport->sentences);
        $this->assertTrue($transport->closed);
        $this->assertFalse($api->isConnected());
    }

    public function testCommandPreservesFatalErrorWithoutWaitingForDone()
    {
        $api = new TestApi(new ScriptedTransport([['!fatal', '=message=session terminated']]));

        $this->assertFalse($api->command('/interface/print'));
        $this->assertSame('session terminated', $api->getErrorString());
    }

    public function testRawReadReturnsFatalSentenceWithoutReadingAnotherReply()
    {
        $api = new TestApi(new ScriptedTransport([['!fatal', '=message=session terminated']]));

        $this->assertSame([['!fatal', '=message=session terminated']], $api->read(false));
    }

    public function testAutoLoginDoesNotFallbackAfterTransportFailure()
    {
        $transport = new ScriptedTransport([]);
        $api = new TestApi($transport);

        $this->assertFalse($api->connect('router.example', 'admin', 'secret'));
        $this->assertSame('No scripted RouterOS response remains.', $api->getErrorString());
        $this->assertCount(1, $transport->sentences);
    }

    public function testAutoLoginRejectsEmptyAndInvalidLegacyChallenges()
    {
        foreach (['', 'not-a-hex-challenge'] as $challenge) {
            $transport = new ScriptedTransport([['!done', '=ret=' . $challenge]]);
            $api = new TestApi($transport);

            $this->assertFalse($api->connect('router.example', 'admin', 'secret'));
            $this->assertNotEmpty($api->getErrorString());
            $this->assertCount(1, $transport->sentences);
        }
    }

    public function testLegacyLoginRejectsModernDoneWithoutChallenge()
    {
        $transport = new ScriptedTransport([['!done']]);
        $api = new TestApi($transport);

        $this->assertFalse($api->connect('router.example', 'admin', 'secret', LoginMode::LEGACY));
        $this->assertNotEmpty($api->getErrorString());
        $this->assertSame([['/login']], $transport->sentences);
    }

    public function testConnectReturnsFalseForTrap()
    {
        $transport = new ScriptedTransport([['!trap', '=message=denied'], ['!done']]);
        $api = new TestApi($transport);

        $this->assertFalse($api->connect('router.example', 'admin', 'wrong'));
        $this->assertFalse($api->isConnected());
        $this->assertSame('denied', $api->getErrorString());
    }

    public function testCommandWritesAttributesAndParsesRecords()
    {
        $transport = new ScriptedTransport(
            [
                ['!re', '=name=ether1', '=comment=a=b'],
                ['!done']
            ]
        );
        $api = new TestApi($transport);

        $this->assertSame(
            [['name' => 'ether1', 'comment' => 'a=b']],
            $api->command('/interface/print', ['detail' => 'yes'])
        );
        $this->assertSame(
            [['/interface/print', '=detail=yes']],
            $transport->sentences
        );
    }

    public function testCommandReturnsFalseAfterTrap()
    {
        $transport = new ScriptedTransport([['!trap', '=message=not allowed'], ['!done']]);
        $api = new TestApi($transport);

        $this->assertFalse($api->command('/system/reboot'));
        $this->assertSame('not allowed', $api->getErrorString());
    }

    public function testCommandDrainsDoneAfterTrapBeforeNextRequest()
    {
        $transport = new ScriptedTransport(
            [
                ['!trap', '=message=not allowed'],
                ['!done'],
                ['!re', '=name=ether1'],
                ['!done']
            ]
        );
        $api = new TestApi($transport);

        $this->assertFalse($api->command('/system/reboot'));
        $this->assertSame(
            [['name' => 'ether1']],
            $api->command('/interface/print')
        );
    }

    public function testDisconnectClosesTransport()
    {
        $transport = new ScriptedTransport([['!done']]);
        $api = new TestApi($transport);
        $this->assertTrue($api->connect('router.example', 'admin', 'secret'));

        $api->disconnect();

        $this->assertFalse($api->isConnected());
        $this->assertTrue($transport->closed);
    }
}
