<?php

namespace App\Support;

use GuzzleHttp\Psr7\StreamDecoratorTrait;
use GuzzleHttp\Psr7\Utils;
use Psr\Http\Message\StreamInterface;
use RuntimeException;

/** Corpo di una risposta che non supera mai una dimensione, contata dopo la decompressione. */
class FlussoLimitato implements StreamInterface
{
    use StreamDecoratorTrait;

    public bool $pieno = false;

    private StreamInterface $stream;

    private int $scritti = 0;

    public function __construct(private int $massimo)
    {
        $this->stream = Utils::streamFor(Utils::tryFopen('php://temp', 'w+'));
    }

    public function write($string): int
    {
        $this->scritti += strlen($string);
        if ($this->scritti > $this->massimo) {
            $this->pieno = true;
            throw new RuntimeException('troppo grande');
        }

        return $this->stream->write($string);
    }
}
