<?php namespace NpmWeb\LaravelHealthCheck\Tests;

use NpmWeb\LaravelHealthCheck\Checks\WebServiceHealthCheck;

/**
 * Runs the check against real sockets with the default cURL transport.
 */
class WebServiceHealthCheckCurlTest extends TestCase
{
    private static $server;
    private static $port;

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        $probe = stream_socket_server('tcp://127.0.0.1:0');
        self::$port = (int) substr(strrchr(stream_socket_get_name($probe, false), ':'), 1);
        fclose($probe);
        self::$server = proc_open(
            [PHP_BINARY, '-S', '127.0.0.1:'.self::$port, __DIR__.'/fixtures/server.php'],
            [['pipe', 'r'], ['file', '/dev/null', 'w'], ['file', '/dev/null', 'w']],
            $pipes
        );
        for ($i = 0; $i < 50 && !@fsockopen('127.0.0.1', self::$port); $i++) {
            usleep(100000);
        }
    }

    public static function tearDownAfterClass(): void
    {
        proc_terminate(self::$server);
        parent::tearDownAfterClass();
    }

    private function run_check(array $config)
    {
        $check = new WebServiceHealthCheck;
        $check->configure($config);
        $start = microtime(true);
        $result = $check->check();
        return [$result, microtime(true) - $start];
    }

    public function test_healthy_endpoint()
    {
        [$result] = $this->run_check(['url' => 'http://127.0.0.1:'.self::$port.'/ok']);
        $this->assertTrue($result);
    }

    public function test_oversized_body_aborts()
    {
        [$result] = $this->run_check(['url' => 'http://127.0.0.1:'.self::$port.'/big', 'max_bytes' => 4096]);
        $this->assertFalse($result);
    }

    public function test_silent_server_hits_total_timeout()
    {
        $silent = stream_socket_server('tcp://127.0.0.1:0');
        $addr = stream_socket_get_name($silent, false);
        [$result, $elapsed] = $this->run_check(['url' => 'http://'.$addr.'/', 'timeout' => 1]);
        fclose($silent);
        $this->assertFalse($result);
        $this->assertLessThan(2.0, $elapsed);
    }

    public function test_redirect_chain_respects_total_budget()
    {
        [$result, $elapsed] = $this->run_check([
            'url' => 'http://127.0.0.1:'.self::$port.'/slow-redirect',
            'timeout' => 1,
            'allow_redirects' => 5,
        ]);
        $this->assertFalse($result);
        $this->assertLessThan(1.6, $elapsed);
    }

    public function test_redirect_to_other_scheme_fails()
    {
        [$result] = $this->run_check(['url' => 'http://127.0.0.1:'.self::$port.'/to-ftp', 'allow_redirects' => 2]);
        $this->assertFalse($result);
    }
}
