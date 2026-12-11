<?php namespace NpmWeb\LaravelHealthCheck\Tests;

use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use NpmWeb\LaravelHealthCheck\Checks\WebServiceHealthCheck;

class WebServiceHealthCheckTest extends TestCase
{
    private $history = [];

    private function check(array $config, array $responses)
    {
        $this->history = [];
        $stack = HandlerStack::create(new MockHandler($responses));
        $stack->push(Middleware::history($this->history));
        $check = new WebServiceHealthCheck;
        $check->configure($config + ['url' => 'https://api.example.com/status']);
        $check->setHttpClient(new Client(['handler' => $stack]));
        return $check->check();
    }

    public function test_sends_bounded_options()
    {
        $this->assertTrue($this->check([], [new Response(200, [], 'ok')]));
        $options = $this->history[0]['options'];
        $this->assertSame(2.0, $options['connect_timeout']);
        $this->assertGreaterThan(4.9, $options['timeout']);
        $this->assertLessThanOrEqual(5.0, $options['timeout']);
        $this->assertFalse($options['allow_redirects']);
    }

    public function test_non_2xx_fails_by_default()
    {
        $this->assertFalse($this->check([], [new Response(503, [], 'down')]));
    }

    public function test_redirect_is_not_followed_by_default()
    {
        $this->assertFalse($this->check([], [new Response(302, ['Location' => '/elsewhere'])]));
        $this->assertCount(1, $this->history);
    }

    public function test_redirects_share_one_time_budget()
    {
        $this->assertTrue($this->check(['allow_redirects' => 2], [
            new Response(302, ['Location' => '/a']),
            new Response(302, ['Location' => 'https://api.example.com/b']),
            new Response(200, [], 'ok'),
        ]));
        $this->assertCount(3, $this->history);
        $this->assertSame('/b', $this->history[2]['request']->getUri()->getPath());
        $timeouts = array_map(function ($h) { return $h['options']['timeout']; }, $this->history);
        $this->assertGreaterThanOrEqual($timeouts[1], $timeouts[0]);
        $this->assertGreaterThanOrEqual($timeouts[2], $timeouts[1]);
    }

    public function test_too_many_redirects_fail()
    {
        $this->assertFalse($this->check(['allow_redirects' => 1], [
            new Response(302, ['Location' => '/a']),
            new Response(302, ['Location' => '/b']),
        ]));
    }

    public function test_oversized_body_fails()
    {
        $this->assertFalse($this->check(['max_bytes' => 10], [new Response(200, [], str_repeat('a', 100))]));
    }

    public function test_callback_gets_body_and_errors_are_contained()
    {
        $this->assertTrue($this->check(['check' => function ($r) {
            return (string) $r->getBody() === 'ok';
        }], [new Response(200, [], 'ok')]));

        $this->assertFalse($this->check(['check' => function ($r) {
            throw new \Error('boom');
        }], [new Response(200, [], 'ok')]));
    }

    public function test_transport_error_fails()
    {
        $this->assertFalse($this->check([], [new \GuzzleHttp\Exception\ConnectException('timeout', new \GuzzleHttp\Psr7\Request('GET', 'https://api.example.com'))]));
    }
}
