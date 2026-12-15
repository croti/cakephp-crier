<?php
declare(strict_types=1);

namespace Crier\Test\TestCase\Routing;

use Cake\Http\ServerRequest;
use Cake\Routing\Router;
use Cake\TestSuite\TestCase;
use Crier\Routing\AppPath;

class AppPathTest extends TestCase
{
    /**
     * @return void
     */
    protected function setUp(): void
    {
        parent::setUp();
        Router::setRequest(new ServerRequest(['base' => '/sub', 'webroot' => '/sub/']));
    }

    /**
     * @return void
     */
    public function testStrip(): void
    {
        $this->assertSame('/files/a.png', AppPath::strip('/sub/files/a.png'));
        $this->assertSame('/files/a.png', AppPath::strip('/files/a.png'));
        $this->assertSame('/', AppPath::strip('/sub'));
        $this->assertSame('/subway', AppPath::strip('/subway'));
        foreach (['https://example.org/sub/a', '//cdn.example.org/sub/a', '#top', 'a.png', ''] as $other) {
            $this->assertSame($other, AppPath::strip($other));
        }
    }

    /**
     * @return void
     */
    public function testUrl(): void
    {
        $this->assertSame('/sub/files/a.png', AppPath::url('/files/a.png'));
        // Stored with the base: not added twice.
        $this->assertSame('/sub/files/a.png', AppPath::url('/sub/files/a.png'));
        $this->assertSame('http://localhost/sub/files/a.png', AppPath::url('/files/a.png', true));
        $this->assertSame('https://example.org/a', AppPath::url('https://example.org/a'));
    }

    /**
     * @return void
     */
    public function testSrcset(): void
    {
        $this->assertSame('/a-480.png 480w, /a.png 960w', AppPath::stripSrcset('/sub/a-480.png 480w, /sub/a.png 960w'));
        $this->assertSame('/sub/a-480.png 480w, /sub/a.png 960w', AppPath::srcset('/a-480.png 480w,/a.png 960w'));
        $this->assertSame('', AppPath::srcset(''));
    }
}
