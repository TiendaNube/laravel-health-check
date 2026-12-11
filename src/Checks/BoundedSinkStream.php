<?php namespace NpmWeb\LaravelHealthCheck\Checks;

use GuzzleHttp\Psr7\StreamDecoratorTrait;
use GuzzleHttp\Psr7\Utils;
use Psr\Http\Message\StreamInterface;

/**
 * Response sink that accepts at most $maxBytes. Past that it writes nothing
 * and returns 0, which makes cURL abort the transfer with a write error.
 */
class BoundedSinkStream implements StreamInterface {

    use StreamDecoratorTrait;

    /** @var StreamInterface */
    private $stream;
    private $maxBytes;
    private $written = 0;
    private $exceeded = false;

    public function __construct($maxBytes) {
        $this->maxBytes = $maxBytes;
        $this->stream = Utils::streamFor(Utils::tryFopen('php://temp', 'w+'));
    }

    public function write($string): int {
        if ($this->exceeded || $this->written + strlen($string) > $this->maxBytes) {
            $this->exceeded = true;
            return 0;
        }
        $this->written += strlen($string);
        return $this->stream->write($string);
    }

    public function exceeded() {
        return $this->exceeded;
    }

}
