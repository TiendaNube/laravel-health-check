<?php namespace NpmWeb\LaravelHealthCheck\Checks;

use Illuminate\Mail\Mailable;

/**
 * Test message used by MailHealthCheck in 'queue' mode.
 */
class HealthCheckMailable extends Mailable {

    protected $address;

    public function __construct($address) {
        $this->address = $address;
    }

    public function build() {
        return $this->from($this->address)
            ->to($this->address)
            ->subject('Health Check')
            ->view('laravel-health-check::emails.test');
    }

}
