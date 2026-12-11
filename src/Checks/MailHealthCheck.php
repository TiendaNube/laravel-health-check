<?php namespace NpmWeb\LaravelHealthCheck\Checks;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;

/**
 * Sends a test email to the configured address.
 *
 * Config per instance:
 *   'email'    (required) sender and recipient
 *   'method'   'send' (default) or 'queue'
 *   'interval' seconds between two real sends, default 3600. Calls inside the
 *              interval reuse the last result and send nothing.
 *
 * The interval is kept in the default cache store, so every worker shares it.
 * When the cache cannot be used the check reports failure instead of sending.
 */
class MailHealthCheck extends AbstractHealthCheck {

    const ALLOWED_METHODS = ['send', 'queue'];
    const DEFAULT_INTERVAL = 3600;

    protected $emailAddr;
    protected $method;
    protected $interval;

    public function configure( $config = null ) {
        parent::configure($config);
        $this->emailAddr = $config['email'];
        $method = $config['method'] ?? 'send';
        if (!in_array($method, self::ALLOWED_METHODS, true)) {
            throw new InvalidArgumentException('Unsupported mail health check method');
        }
        $this->method = $method;
        $this->interval = max(1, (int) ($config['interval'] ?? self::DEFAULT_INTERVAL));
    }

    public function getType() {
        return 'mail';
    }

    public function check() {
        $gateKey = 'laravel-health-check:mail:'.$this->getName().':sent';
        $resultKey = 'laravel-health-check:mail:'.$this->getName().':result';

        try {
            // Cache::add is atomic: only one caller per interval gets to send.
            if (!Cache::add($gateKey, 1, $this->interval)) {
                // No stored result (send in flight, or storing it failed): not healthy.
                return (bool) Cache::get($resultKey, false);
            }
        } catch( \Throwable $e ) {
            Log::error('Mail health check '.$this->getName().' cannot enforce its send interval: '.get_class($e));
            return false;
        }

        $result = $this->send();
        try {
            Cache::put($resultKey, $result ? 1 : 0, $this->interval);
        } catch( \Throwable $e ) {
            Log::error('Mail health check '.$this->getName().' cannot store its result: '.get_class($e));
        }
        return $result;
    }

    protected function send() {
        try {
            $email = $this->emailAddr;
            $callback = function($message) use($email) {
                $message
                    ->from($email)
                    ->to($email)
                    ->subject('Health Check');
            };
            if ($this->method === 'queue') {
                Mail::queue(new HealthCheckMailable($email));
            } else {
                Mail::send('laravel-health-check::emails.test', array(), $callback);
            }
            return true;
        } catch( \Throwable $e ) {
            Log::error('Mail health check '.$this->getName().' failed to send: '.get_class($e));
            return false;
        }
    }

}
