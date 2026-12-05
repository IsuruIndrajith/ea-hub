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
}
