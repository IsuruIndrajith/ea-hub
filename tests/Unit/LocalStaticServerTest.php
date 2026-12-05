<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

class LocalStaticServerTest extends TestCase
{
    private string $root;

    private const ORIGIN = 'http://127.0.0.1:8000';

    protected function setUp(): void
    {
        require_once dirname(__DIR__, 2).'/scripts/local-static-server.php';
        $this->root = sys_get_temp_dir().'/hubstatic'.uniqid();
        mkdir($this->root.'/public/storage', 0777, true);
        file_put_contents($this->root.'/public/storage/a.png', 'PNGDATA');
        file_put_contents($this->root.'/public/evil.php', '<?php echo "executed";');
        file_put_contents($this->root.'/secret.txt', 'outside');
    }

    protected function tearDown(): void
    {
        foreach (['/public/storage/a.png', '/public/evil.php', '/secret.txt'] as $f) {
            @unlink($this->root.$f);
        }
        @rmdir($this->root.'/public/storage');
        @rmdir($this->root.'/public');
        @rmdir($this->root);
    }

    private function get(string $uri, string $method = 'GET'): array
    {
        return \localStaticResponse($uri, $method, $this->root.'/public', self::ORIGIN);
    }

    public function test_serves_existing_file_with_type_and_cors_header(): void
    {
        $r = $this->get('/storage/a.png?x=1');
        $this->assertSame(200, $r['status']);
        $this->assertSame('image/png', $r['headers']['Content-Type']);
        $this->assertSame(self::ORIGIN, $r['headers']['Access-Control-Allow-Origin']);
        $this->assertSame(realpath($this->root.'/public/storage/a.png'), $r['file']);
    }

    public function test_preflight_is_answered(): void
    {
        $r = $this->get('/storage/a.png', 'OPTIONS');
        $this->assertSame(204, $r['status']);
        $this->assertSame(self::ORIGIN, $r['headers']['Access-Control-Allow-Origin']);
    }

    public function test_path_traversal_is_blocked(): void
    {
        foreach (['/../secret.txt', '/storage/../../secret.txt', '/%2e%2e/secret.txt', '/storage/..%2f..%2fsecret.txt', '/..\secret.txt'] as $uri) {
            $this->assertSame(404, $this->get($uri)['status'], $uri);
            $this->assertNull($this->get($uri)['file'], $uri);
        }
    }

    public function test_php_files_are_never_served_or_executed(): void
    {
        $r = $this->get('/evil.php');
        $this->assertSame([404, null], [$r['status'], $r['file']]);
    }

    public function test_missing_files_and_directories_are_404(): void
    {
        $this->assertSame(404, $this->get('/nope.png')['status']);
        $this->assertSame(404, $this->get('/storage')['status']);
    }

    /** Real directory link (junction on Windows, symlink elsewhere); null when it cannot be created. */
    private function link(string $link, string $target): bool
    {
        if (PHP_OS_FAMILY === 'Windows') {
            exec('mklink /J '.escapeshellarg(str_replace('/', chr(92), $link)).' '.escapeshellarg(str_replace('/', chr(92), $target)).' 2>&1', $o, $code);

            return $code === 0 && is_dir($link);
        }

        return @symlink($target, $link);
    }

    private function unlink(string $link): void
    {
        PHP_OS_FAMILY === 'Windows' ? @rmdir($link) : @unlink($link);
    }

    public function test_storage_link_pointing_outside_public_is_served_under_storage_only(): void
    {
        $this->assertTrue(@mkdir($this->root.'/app'));
        file_put_contents($this->root.'/app/b.png', 'PNG');
        @unlink($this->root.'/public/storage/a.png');
        @rmdir($this->root.'/public/storage');
        if (! $this->link($this->root.'/public/storage', $this->root.'/app')) {
            @unlink($this->root.'/app/b.png');
            @rmdir($this->root.'/app');
            $this->markTestSkipped('cannot create a directory link');
        }
        // a second link, not named storage, pointing at the same folder, and one pointing at the secret
        $this->link($this->root.'/public/other', $this->root.'/app');

        try {
            $r = $this->get('/storage/b.png');
            $this->assertSame(200, $r['status']);
            $this->assertSame(self::ORIGIN, $r['headers']['Access-Control-Allow-Origin']);
            $this->assertSame('image/png', $r['headers']['Content-Type']);
            $this->assertSame(404, $this->get('/other/b.png')['status']);
        } finally {
            $this->unlink($this->root.'/public/other');
            $this->unlink($this->root.'/public/storage');
            @unlink($this->root.'/app/b.png');
            @rmdir($this->root.'/app');
            mkdir($this->root.'/public/storage');
            file_put_contents($this->root.'/public/storage/a.png', 'x');
        }
    }

    public function test_link_inside_public_pointing_elsewhere_is_404(): void
    {
        mkdir($this->root.'/outside');
        file_put_contents($this->root.'/outside/c.png', 'PNG');
        $made = $this->link($this->root.'/public/evil', $this->root.'/outside');
        try {
            if (! $made) {
                $this->markTestSkipped('cannot create a directory link');
            }
            $this->assertSame(404, $this->get('/evil/c.png')['status']);
        } finally {
            $this->unlink($this->root.'/public/evil');
            @unlink($this->root.'/outside/c.png');
            @rmdir($this->root.'/outside');
        }
    }

    public function test_dot_segments_are_404_even_with_an_allowed_extension(): void
    {
        file_put_contents($this->root.'/public/.x.json', '{}');
        mkdir($this->root.'/public/.hidden');
        file_put_contents($this->root.'/public/.hidden/a.png', 'x');
        try {
            $this->assertSame(404, $this->get('/.x.json')['status']);
            $this->assertSame(404, $this->get('/.hidden/a.png')['status']);
        } finally {
            @unlink($this->root.'/public/.x.json');
            @unlink($this->root.'/public/.hidden/a.png');
            @rmdir($this->root.'/public/.hidden');
        }
    }
}
