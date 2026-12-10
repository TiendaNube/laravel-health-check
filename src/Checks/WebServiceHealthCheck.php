<?php namespace NpmWeb\LaravelHealthCheck\Checks;

use GuzzleHttp\Client as HttpClient;
use GuzzleHttp\Psr7\Utils;
use Illuminate\Support\Facades\Log;
use Psr\Http\Message\ResponseInterface;

/**
 * Config per instance:
 *   'url'             (required) URL to GET
 *   'connect_timeout' seconds to connect, default 2
 *   'timeout'         seconds for the whole request including the body, default 5
 *   'max_bytes'       most response bytes read, default 1 MiB; a bigger body fails the check
 *   'allow_redirects' false (default) or a max number of redirects to follow
 *   'check'           callable(ResponseInterface): bool, default "status is 2xx"
 *
 * Needs guzzlehttp/guzzle ^7.
 */
class WebServiceHealthCheck extends AbstractHealthCheck {

    const DEFAULT_CONNECT_TIMEOUT = 2;
    const DEFAULT_TIMEOUT = 5;
    const DEFAULT_MAX_BYTES = 1048576;
    const CHUNK_BYTES = 8192;

    protected $httpClient;

    public function getType() {
        return 'webservice';
    }

    public function setHttpClient($client) {
        $this->httpClient = $client;
    }

    public function check() {
        try {
            $url = $this->config['url'];
            $connectTimeout = (float) ($this->config['connect_timeout'] ?? self::DEFAULT_CONNECT_TIMEOUT);
            $timeout = (float) ($this->config['timeout'] ?? self::DEFAULT_TIMEOUT);
            $maxBytes = (int) ($this->config['max_bytes'] ?? self::DEFAULT_MAX_BYTES);
            $redirects = $this->config['allow_redirects'] ?? false;

            $deadline = microtime(true) + $timeout;
            Log::debug(__METHOD__.':: checking web service '.$this->getName());

            $response = $this->client()->request('GET', $url, [
                'connect_timeout' => $connectTimeout,
                'timeout' => $timeout,
                'read_timeout' => $timeout,
                'allow_redirects' => $redirects ? ['max' => (int) $redirects, 'strict' => true, 'protocols' => ['http', 'https']] : false,
                'http_errors' => false,
                'stream' => true,
            ]);

            $body = $this->readBounded($response, $maxBytes, $deadline);
            if ($body === null) {
                return false;
            }
            $response = $response->withBody(Utils::streamFor($body));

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

    /**
     * Reads at most $maxBytes of the body before $deadline.
     *
     * @return string|null  null when the body is too big or too slow
     */
    protected function readBounded(ResponseInterface $response, $maxBytes, $deadline) {
        $stream = $response->getBody();
        $body = '';
        while (!$stream->eof()) {
            if (microtime(true) > $deadline) {
                $stream->close();
                Log::error('Web service check '.$this->getName().' exceeded its time budget');
                return null;
            }
            $body .= $stream->read(self::CHUNK_BYTES);
            if (strlen($body) > $maxBytes) {
                $stream->close();
                Log::error('Web service check '.$this->getName().' response exceeded '.$maxBytes.' bytes');
                return null;
            }
        }
        $stream->close();
        return $body;
    }

    protected function client() {
        if ($this->httpClient === null) {
            $this->httpClient = new HttpClient();
        }
        return $this->httpClient;
    }

}
