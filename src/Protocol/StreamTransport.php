<?php

declare(strict_types=1);

namespace MitinSany\RouterOS\Protocol;

use InvalidArgumentException;

/**
 * Reads and writes RouterOS sentences through a PHP stream resource.
 */
class StreamTransport
{
    /**
     * @var resource|null Underlying stream, cleared on close().
     */
    private $stream;

    /**
     * Wraps an existing stream resource.
     *
     * @param resource $stream Connected PHP stream.
     * @throws \InvalidArgumentException The argument is not a stream resource.
     */
    public function __construct($stream)
    {
        if (!is_resource($stream)) {
            throw new InvalidArgumentException('RouterOS transport requires a stream resource.');
        }

        $this->stream = $stream;
    }

    /**
     * Writes all words followed by the empty sentence terminator.
     *
     * @param string[] $words Ordered binary words.
     * @return void
     * @throws \InvalidArgumentException A word or its length is invalid.
     * @throws \MitinSany\RouterOS\Protocol\TransportException The stream is closed or writing fails/times
     * out.
     */
    public function writeSentence(array $words)
    {
        foreach ($words as $word) {
            $this->writeAll(WordCodec::encodeWord($word));
        }

        $this->writeAll(WordCodec::encodeLength(0));
    }

    /**
     * Reads words until the empty sentence terminator.
     *
     * @return string[]
     * @throws \InvalidArgumentException A reserved length prefix is encountered.
     * @throws \UnexpectedValueException A word is incomplete.
     * @throws \MitinSany\RouterOS\Protocol\TransportException The stream is closed, ends or times out.
     */
    public function readSentence()
    {
        $words = [];

        while (true) {
            $word = $this->readWord();
            if ($word === '') {
                return $words;
            }

            $words[] = $word;
        }
    }

    /**
     * Sets the active stream timeout in seconds.
     *
     * @param int $seconds Non-negative timeout in seconds.
     * @return void
     * @throws \InvalidArgumentException Invalid seconds or stream_set_timeout() rejects the timeout.
     * @throws \MitinSany\RouterOS\Protocol\TransportException The stream is closed.
     */
    public function setTimeout($seconds)
    {
        $this->ensureOpen();

        if (!is_int($seconds) || $seconds < 0 || !stream_set_timeout($this->stream, $seconds)) {
            throw new InvalidArgumentException('RouterOS timeout must be a non-negative integer.');
        }
    }

    /**
     * Closes the stream if still open and clears the stored resource.
     *
     * @return void
     */
    public function close()
    {
        if (is_resource($this->stream)) {
            fclose($this->stream);
        }

        $this->stream = null;
    }

    /**
     * Decodes one word using the exact stream byte reader.
     *
     * @return string
     * @throws \InvalidArgumentException A reserved prefix is encountered.
     * @throws \UnexpectedValueException The word cannot be completed.
     * @throws \MitinSany\RouterOS\Protocol\TransportException A stream read fails.
     */
    private function readWord()
    {
        $transport = $this;

        return WordCodec::decodeWord(function ($length) use ($transport) {
            return $transport->readBytes($length);
        });
    }

    /**
     * Reads the exact requested byte count from an open stream.
     *
     * @param int $length Non-negative byte count.
     * @return string
     * @throws \MitinSany\RouterOS\Protocol\TransportException The stream is closed, ends or times out.
     */
    private function readBytes($length)
    {
        $this->ensureOpen();
        $value = '';

        while (strlen($value) < $length) {
            $chunk = @fread($this->stream, $length - strlen($value));
            if ($chunk === false || $chunk === '') {
                $metadata = stream_get_meta_data($this->stream);
                if (!empty($metadata['timed_out'])) {
                    throw new TransportException('RouterOS transport timed out.');
                }

                throw new TransportException('RouterOS transport reached end of stream.');
            }

            $value .= $chunk;
        }

        return $value;
    }

    /**
     * Writes every byte, accounting for partial stream writes.
     *
     * @param string $value Binary bytes to write.
     * @return void
     * @throws \MitinSany\RouterOS\Protocol\TransportException The stream is closed or writing fails/times
     * out.
     */
    private function writeAll($value)
    {
        $this->ensureOpen();
        $offset = 0;
        $length = strlen($value);

        while ($offset < $length) {
            $written = @fwrite($this->stream, substr($value, $offset));
            if ($written === false || $written === 0) {
                $metadata = stream_get_meta_data($this->stream);
                if (!empty($metadata['timed_out'])) {
                    throw new TransportException('RouterOS transport timed out.');
                }

                throw new TransportException('RouterOS transport could not write bytes.');
            }

            $offset += $written;
        }
    }

    /**
     * Rejects access after the underlying resource has been closed.
     *
     * @return void
     * @throws \MitinSany\RouterOS\Protocol\TransportException No open resource remains.
     */
    private function ensureOpen()
    {
        if (!is_resource($this->stream)) {
            throw new TransportException('RouterOS transport is closed.');
        }
    }
}
