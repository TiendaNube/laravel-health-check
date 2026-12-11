<?php namespace NpmWeb\LaravelHealthCheck\Tests;

use Illuminate\Support\Facades\Mail;
use NpmWeb\LaravelHealthCheck\Checks\HealthCheckMailable;
use NpmWeb\LaravelHealthCheck\Checks\MailHealthCheck;

class MailHealthCheckTest extends TestCase
{
    private function makeCheck(array $config)
    {
        $check = new MailHealthCheck;
        $check->configure($config + ['email' => 'healthcheck@example.com']);
        $check->setInstanceName('default');
        return $check;
    }

    public function test_send_mode_sends_once_per_interval()
    {
        Mail::shouldReceive('send')->once()->with('laravel-health-check::emails.test', [], \Mockery::type('Closure'));
        $check = $this->makeCheck(['method' => 'send', 'interval' => 600]);
        for ($i = 0; $i < 25; $i++) {
            $this->assertTrue($check->check());
        }
    }

    public function test_queue_mode_queues_once_per_interval()
    {
        Mail::fake();
        $check = $this->makeCheck(['method' => 'queue', 'interval' => 600]);
        for ($i = 0; $i < 25; $i++) {
            $this->assertTrue($check->check());
        }
        Mail::assertQueued(HealthCheckMailable::class, 1);
    }

    public function test_unknown_method_is_rejected()
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->makeCheck(['method' => 'raw']);
    }

    public function test_failed_send_is_reported_and_reused_within_interval()
    {
        Mail::shouldReceive('send')->once()->andThrow(new \RuntimeException('smtp down'));
        $check = $this->makeCheck(['method' => 'send', 'interval' => 600]);
        $this->assertFalse($check->check());
        $this->assertFalse($check->check());
    }

    public function test_missing_stored_result_is_not_healthy()
    {
        Mail::shouldReceive('send')->never();
        \Illuminate\Support\Facades\Cache::add('laravel-health-check:mail:mail:sent', 1, 600);
        $this->assertFalse($this->makeCheck(['method' => 'send', 'interval' => 600])->check());
    }
}
