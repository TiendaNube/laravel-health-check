<?php namespace NpmWeb\LaravelHealthCheck\Checks;

use GuzzleHttp\Client as HttpClient;
use GuzzleHttp\Handler\CurlHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\Uri;
use GuzzleHttp\Psr7\UriResolver;
use Illuminate\Support\Facades\Log;

/**
 * Config per instance:
 *   'url'             (required) URL to GET
 *   'connect_timeout' seconds to connect, default 2
 *   'timeout'         seconds for the whole check, redirects and body included, default 5
 *   'max_bytes'       most response bytes accepted, default 1 MiB; a bigger body fails the check
 *   'allow_redirects' false (default) or a max number of http(s) redirects to follow
 *   'check'           callable(ResponseInterface): bool, default "status is 2xx"
 *
 * Needs guzzlehttp/guzzle ^7.2 and ext-curl. The cURL handler is used on
 * purpose: it enforces both the connect and the total timeout and lets the
 * size-limited sink abort the transfer.
 */
class WebServiceHealthCheck extends AbstractHealthCheck {

    const DEFAULT_CONNECT_TIMEOUT = 2;
    const DEFAULT_TIMEOUT = 5;
    const DEFAULT_MAX_BYTES = 1048576;
    const REDIRECT_STATUSES = [301, 302, 303, 307, 308];

    protected $httpClient;

    public function getType() {
        return 'webservice';
    }

    public function setHttpClient($client) {
        $this->httpClient = $client;
    }

    /**
     * Longest time check() can take, in seconds.
     */
    public function maxDuration() {
        return (float) ($this->config['timeout'] ?? self::DEFAULT_TIMEOUT);
    }

    public function check() {
        try {
            $url = new Uri($this->config['url']);
            $connectTimeout = (float) ($this->config['connect_timeout'] ?? self::DEFAULT_CONNECT_TIMEOUT);
            $maxBytes = (int) ($this->config['max_bytes'] ?? self::DEFAULT_MAX_BYTES);
            $maxRedirects = max(0, (int) ($this->config['allow_redirects'] ?? 0));
            $deadline = microtime(true) + $this->maxDuration();

            Log::debug(__METHOD__.':: checking web service '.$this->getName());

            for ($hop = 0; ; $hop++) {
                $remaining = $deadline - microtime(true);
                if ($remaining <= 0) {
                    Log::error('Web service check '.$this->getName().' exceeded its time budget');
                    return false;
                }

                $sink = new BoundedSinkStream($maxBytes);
                try {
                    $response = $this->client()->request('GET', $url, [
                        'connect_timeout' => min($connectTimeout, $remaining),
                        'timeout' => $remaining,
                        'allow_redirects' => false,
                        'http_errors' => false,
                        'sink' => $sink,
                    ]);
                } catch (\Throwable $e) {
                    if ($sink->exceeded()) {
                        Log::error('Web service check '.$this->getName().' response exceeded '.$maxBytes.' bytes');
                        return false;
                    }
                    throw $e;
                }
                if ($sink->exceeded()) {
                    Log::error('Web service check '.$this->getName().' response exceeded '.$maxBytes.' bytes');
                    return false;
                }
                if (microtime(true) > $deadline) {
                    Log::error('Web service check '.$this->getName().' exceeded its time budget');
                    return false;
                }

                $location = $response->getHeaderLine('Location');
                if (!in_array($response->getStatusCode(), self::REDIRECT_STATUSES, true) || $location === '') {
                    break;
                }
                if ($hop >= $maxRedirects) {
                    // Redirects not allowed (or too many): judge the redirect response itself.
                    break;
                }
                $url = UriResolver::resolve($url, new Uri($location));
                if (!in_array(strtolower($url->getScheme()), ['http', 'https'], true)) {
                    Log::error('Web service check '.$this->getName().' was redirected to an unsupported scheme');
                    return false;
                }
            }

            $sink->rewind();
            $response = $response->withBody($sink);

            if (array_key_exists('check', $this->config) && is_callable($this->config['check'])) {
                return (bool) call_user_func($this->config['check'], $response);
            }
            $status = $response->getStatusCode();
            return $status >= 200 && $status < 300;
        } catch( \Throwable $e ) {
            Log::error('Exception doing web service check '.$this->getName().': '.get_class($e).': '.$e->getMessage());
            return false;
        }
    }

    protected function client() {
        if ($this->httpClient === null) {
            if (!function_exists('curl_init')) {
                throw new \RuntimeException('The webservice health check needs ext-curl');
            }
            $this->httpClient = new HttpClient(['handler' => HandlerStack::create(new CurlHandler())]);
        }
        return $this->httpClient;
    }

}
