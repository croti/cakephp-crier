<?php
declare(strict_types=1);

namespace Crier\Test\TestCase\Comment;

use Cake\TestSuite\TestCase;
use Crier\Comment\SpamGuard;

class SpamGuardTest extends TestCase
{
    /**
     * @return void
     */
    public function testPerson(): void
    {
        $data = [SpamGuard::TOKEN => SpamGuard::token(1000), SpamGuard::HONEYPOT => ''];

        $this->assertTrue(SpamGuard::isHuman($data, 3, 1010));
        $this->assertTrue(SpamGuard::isHuman([SpamGuard::TOKEN => SpamGuard::token(1000)], 3, 1003), 'without the empty field');
    }

    /**
     * @return void
     */
    public function testBots(): void
    {
        $token = SpamGuard::token(1000);

        $this->assertFalse(SpamGuard::isHuman([SpamGuard::TOKEN => $token, SpamGuard::HONEYPOT => 'https://spam.example'], 3, 1010), 'honeypot');
        $this->assertFalse(SpamGuard::isHuman([SpamGuard::TOKEN => $token], 3, 1001), 'too fast');
        $this->assertFalse(SpamGuard::isHuman([SpamGuard::TOKEN => $token], 3, 1000 + SpamGuard::MAX_AGE + 1), 'too old');
        $this->assertFalse(SpamGuard::isHuman([], 3, 1010), 'no time stamp');
        $this->assertFalse(SpamGuard::isHuman([SpamGuard::TOKEN => '900.' . substr($token, 5)], 3, 1010), 'changed time');
        $this->assertFalse(SpamGuard::isHuman([SpamGuard::TOKEN => ['x']], 3, 1010), 'not a string');
    }

    /**
     * @return void
     */
    public function testIpHash(): void
    {
        $hash = SpamGuard::ipHash('192.0.2.1');

        $this->assertMatchesRegularExpression('/^[0-9a-f]{64}$/', $hash);
        $this->assertSame($hash, SpamGuard::ipHash('192.0.2.1'));
        $this->assertNotSame($hash, SpamGuard::ipHash('192.0.2.2'));
        $this->assertStringNotContainsString('192', $hash);
    }
}
