<?php

declare(strict_types=1);

namespace MitinSany\RouterOS;

use Exception;
use MitinSany\RouterOS\Protocol\SentenceWords;
use MitinSany\RouterOS\Enum\LoginMode;
use MitinSany\RouterOS\Protocol\StreamTransport;
use MitinSany\RouterOS\Protocol\WordCodec;

/**
 * Synchronous RouterOS API client using the native word protocol.
 */
class Api
{
    /**
     * @var bool Diagnostic-output setting.
     */
    private $debug = false;
    /**
     * @var int|null Last socket connection error number.
     */
    private $errorNo;
    /**
     * @var string|null Last connection or command diagnostic.
     */
    private $errorString;
    /**
     * @var mixed Stored legacy setting; no retries are implemented.
     */
    private $attempts = 5;
    /**
     * @var bool Local authentication flag, not a liveness probe.
     */
    private bool $connected = false;
    /**
     * @var mixed Stored legacy setting; no connection delay is applied.
     */
    private $delay = 3;
    /**
     * @var mixed Socket port for future connections.
     */
    private $port = 8728;
    /**
     * @var int Transport timeout in seconds.
     */
    private $timeout = 3;

    /**
     * @var object|false|null Sentence transport, failed-factory sentinel, or no connection.
     */
    protected $transport;

    /**
     * Reports whether diagnostic output is enabled.
     *
     * @return bool
     */
    public function isDebug(): bool
    {
        return $this->debug;
    }

    /**
     * Enables or disables diagnostic output.
     *
     * @param mixed $enabled Boolean-cast setting.
     * @return void
     */
    public function setDebug($enabled): void
    {
        $this->debug = (bool) $enabled;
    }

    /**
     * Returns the last socket connection error number.
     *
     * @return int|null
     */
    public function getErrorNo(): ?int
    {
        return $this->errorNo;
    }

    /**
     * Returns the most recent connection or command diagnostic.
     *
     * @return string|null
     */
    public function getErrorString(): ?string
    {
        return $this->errorString;
    }

    /**
     * Returns the stored legacy attempts setting.
     *
     * This setting currently does not cause connection retries.
     *
     * @return mixed
     */
    public function getAttempts()
    {
        return $this->attempts;
    }

    /**
     * Stores the legacy attempts setting without enabling retries.
     *
     * @param mixed $attempts Stored value; not used by connect().
     * @return void
     */
    public function setAttempts($attempts): void
    {
        $this->attempts = $attempts;
    }

    /**
     * Returns the stored legacy delay setting.
     *
     * This setting currently does not delay or retry connections.
     *
     * @return mixed
     */
    public function getDelay()
    {
        return $this->delay;
    }

    /**
     * Stores the legacy delay setting without changing connection timing.
     *
     * @param mixed $delay Stored value; not used by connect().
     * @return void
     */
    public function setDelay($delay): void
    {
        $this->delay = $delay;
    }

    /**
     * Returns the port used by future socket connections.
     *
     * @return mixed
     */
    public function getPort()
    {
        return $this->port;
    }

    /**
     * Sets the port used by future socket connections.
     *
     * @param mixed $port Socket port; no validation is performed here.
     * @return void
     */
    public function setPort($port): void
    {
        $this->port = $port;
    }

    /**
     * Returns the configured transport timeout in seconds.
     *
     * @return int
     */
    public function getTimeout(): int
    {
        return $this->timeout;
    }

    /**
     * Configures future connections and updates an active transport timeout.
     *
     * @param int $timeout Non-negative timeout in seconds.
     * @return bool
     * @throws \InvalidArgumentException Invalid seconds or a rejected stream timeout.
     * @throws \MitinSany\RouterOS\Protocol\TransportException An active stream is closed.
     */
    public function setTimeout($timeout = 5): bool
    {
        if (!is_int($timeout) || $timeout < 0) {
            throw new \InvalidArgumentException('RouterOS timeout must be a non-negative integer.');
        }
        if (is_object($this->transport)) {
            $this->transport->setTimeout($timeout);
        }
        $this->timeout = $timeout;

        return true;
    }

    /**
     * Records a diagnostic from a command helper.
     *
     * @param string|null $message Diagnostic text.
     * @return void
     */
    protected function setErrorString($message): void
    {
        $this->errorString = $message;
    }

    /**
     * Opens a socket and authenticates using the selected RouterOS login mode.
     *
     * Returns false for login or caught transport failures and records a diagnostic.
     * A successful result records local authentication, not ongoing socket liveness.
     * Ignoring the result emits an E_USER_WARNING through #[NoDiscard].
     *
     * @param string $ip Hostname, address or supported stream transport address.
     * @param string $login RouterOS username.
     * @param string $password RouterOS password.
     * @param \MitinSany\RouterOS\Enum\LoginMode $loginMode Native login mode; strings are rejected.
     * @return bool
     * @throws \TypeError The login mode is not a LoginMode case.
     */
    #[\NoDiscard]
    public function connect($ip, $login, $password, LoginMode $loginMode = LoginMode::AUTO): bool
    {
        $this->connected = false;
        $this->errorNo = null;
        $this->errorString = null;

        try {
            $this->transport = $this->createTransport($ip);
            if ($this->transport === false) {
                return false;
            }

            $this->transport->setTimeout($this->timeout);
            if ($this->authenticate($login, $password, $loginMode)) {
                $this->connected = true;

                return true;
            }
        } catch (Exception $exception) {
            $this->errorString = $exception->getMessage();
        }

        $this->disconnect();

        return false;
    }

    /**
     * Reports local authentication state without probing remote socket liveness.
     *
     * @return bool
     */
    public function isConnected(): bool
    {
        return $this->connected;
    }

    /**
     * Writes a diagnostic line only when debugging is enabled.
     *
     * @param string $text Diagnostic line.
     * @return void
     */
    public function debug($text)
    {
        if ($this->debug) {
            echo $text . PHP_EOL;
        }
    }

    /**
     * Writes one complete RouterOS sentence, including its terminator.
     *
     * A boolean second argument does not suppress the sentence terminator.
     *
     * @param string|string[] $command Command word or complete ordered word list.
     * @param bool|string[] $param2 Additional words, or a retained compatibility flag.
     * @return void
     * @throws \Throwable No transport has been established.
     * @throws \InvalidArgumentException A word or length cannot be encoded.
     * @throws \MitinSany\RouterOS\Protocol\TransportException Writing to the stream fails.
     */
    public function write($command, $param2 = true)
    {
        if (is_array($command)) {
            $words = $command;
        } elseif (is_array($param2)) {
            $words = array_merge([$command], $param2);
        } else {
            $words = [$command];
        }

        $this->getTransport()->writeSentence($words);
    }

    /**
     * Encodes an unsigned RouterOS word-length prefix.
     *
     * @param int $length Length from zero through 0xffffffff within the platform integer range.
     * @return string
     * @throws \InvalidArgumentException Length is not a supported non-negative integer.
     */
    public function encodeLength($length)
    {
        return WordCodec::encodeLength($length);
    }

    /**
     * Reads complete sentences through !done or terminal !fatal.
     *
     * A trap is drained through !done. Parsed protocol errors return false;
     * raw mode returns the error sentences without parsing them.
     *
     * @param bool $parse Return parsed records when true, otherwise raw sentences.
     * @return array[]|false
     * @throws \Throwable No transport has been established.
     * @throws \InvalidArgumentException A reserved or invalid length prefix is encountered.
     * @throws \UnexpectedValueException A word is incomplete.
     * @throws \MitinSany\RouterOS\Protocol\TransportException Reading the stream fails or times out.
     */
    public function read($parse = true)
    {
        $responses = [];

        while (true) {
            $sentence = $this->getTransport()->readSentence();
            $responses[] = $sentence;

            if ($this->sentenceHasType($sentence, '!done') || $this->sentenceHasType($sentence, '!fatal')) {
                break;
            }
        }

        if (!$parse) {
            return $responses;
        }

        return $this->parseResponse($responses);
    }

    /**
     * Extracts !re records and records the first trap or fatal diagnostic.
     *
     * Completion attributes from !done are not included in the returned records.
     *
     * @param array $response Raw sentences, or the words of one sentence.
     * @return array[]|false
     */
    public function parseResponse($response)
    {
        if (empty($response)) {
            return [];
        }

        if (isset($response[0]) && is_string($response[0])) {
            $response = [$response];
        }

        $records = [];
        foreach ($response as $sentence) {
            if ($this->sentenceHasType($sentence, '!re')) {
                $records[] = SentenceWords::attributes($sentence);
                continue;
            }

            if ($this->sentenceHasType($sentence, '!trap') || $this->sentenceHasType($sentence, '!fatal')) {
                $this->setErrorFromResponse([$sentence]);

                return false;
            }

            if ($this->sentenceHasType($sentence, '!done')) {
                break;
            }
        }

        return $records;
    }

    /**
     * Closes and clears the current transport and authentication flag.
     *
     * @return void
     */
    public function disconnect()
    {
        if ($this->transport !== null) {
            $this->transport->close();
        }

        $this->transport = null;
        $this->connected = false;
    }

    /**
     * Delegates to parseResponse() without template-specific transformation.
     *
     * @param array $response Raw sentences or one sentence.
     * @return array[]|false
     */
    public function parseResponseForSmarty($response)
    {
        return $this->parseResponse($response);
    }

    /**
     * Returns the input array unchanged; no keys are renamed.
     *
     * @param array $array Input passed by reference for the retained public signature.
     * @return array
     */
    public function changeArrayKeyName(&$array)
    {
        return $array;
    }

    /**
     * Sends attributes and returns parsed records or false on a caught failure.
     *
     * Protocol failures and caught exceptions set errorString; they are not rethrown.
     * Ignoring the result emits an E_USER_WARNING through #[NoDiscard].
     *
     * @param string $com Complete RouterOS command path.
     * @param array $arr Attribute names and values.
     * @return array[]|false
     */
    #[\NoDiscard]
    public function command($com, $arr = [])
    {
        $words = SentenceWords::command($com, $arr);

        try {
            $this->write($words);

            return $this->read(true);
        } catch (Exception $exception) {
            $this->errorString = $exception->getMessage();

            return false;
        }
    }

    /**
     * Opens the configured socket and creates its sentence transport.
     *
     * @param string $ip Hostname or stream transport address.
     * @return \MitinSany\RouterOS\Protocol\StreamTransport|false
     * @throws \InvalidArgumentException The created stream cannot be wrapped.
     */
    protected function createTransport($ip)
    {
        $socket = @fsockopen($ip, $this->port, $this->errorNo, $this->errorString, $this->timeout);
        if ($socket === false) {
            return false;
        }

        return new StreamTransport($socket);
    }

    /**
     * Selects the requested RouterOS authentication exchange.
     *
     * @param string $login RouterOS username.
     * @param string $password RouterOS password.
     * @param \MitinSany\RouterOS\Enum\LoginMode $loginMode Native login mode.
     * @return bool
     * @throws \Throwable Login transport or word processing fails.
     */
    private function authenticate($login, $password, LoginMode $loginMode): bool
    {
        return match ($loginMode) {
            LoginMode::PLAIN => $this->authenticatePlain($login, $password),
            LoginMode::LEGACY => $this->authenticateLegacy($login, $password),
            LoginMode::AUTO => $this->authenticateAuto($login, $password),
        };
    }

    /**
     * Performs one name/password login without legacy fallback.
     *
     * @param string $login RouterOS username.
     * @param string $password RouterOS password.
     * @return bool
     * @throws \Throwable Login transport or word processing fails.
     */
    private function authenticatePlain($login, $password)
    {
        $response = $this->sendLogin(['=name=' . $login, '=password=' . $password]);
        if (!$this->isSuccessfulLoginResponse($response)) {
            return false;
        }
        if ($this->loginChallenge($response) !== null) {
            $this->errorString = 'RouterOS requires legacy login.';

            return false;
        }

        return true;
    }

    /**
     * Obtains and answers a legacy MD5 login challenge.
     *
     * @param string $login RouterOS username.
     * @param string $password RouterOS password.
     * @return bool
     * @throws \Throwable Login transport or word processing fails.
     */
    private function authenticateLegacy($login, $password)
    {
        $response = $this->sendLogin([]);
        if (!$this->isSuccessfulLoginResponse($response)) {
            return false;
        }

        $challenge = $this->loginChallenge($response);
        if (!$this->isValidLegacyChallenge($challenge)) {
            $this->errorString = 'RouterOS did not provide a valid legacy login challenge.';

            return false;
        }

        return $this->sendLegacyResponse($login, $password, $challenge);
    }

    /**
     * Attempts modern login and answers a valid legacy challenge on the same socket.
     *
     * @param string $login RouterOS username.
     * @param string $password RouterOS password.
     * @return bool
     * @throws \Throwable Login transport or word processing fails.
     */
    private function authenticateAuto($login, $password)
    {
        $response = $this->sendLogin(['=name=' . $login, '=password=' . $password]);
        if (!$this->isSuccessfulLoginResponse($response)) {
            return false;
        }

        $challenge = $this->loginChallenge($response);
        if ($challenge === null) {
            return true;
        }
        if (!$this->isValidLegacyChallenge($challenge)) {
            $this->errorString = 'RouterOS returned an invalid legacy login challenge.';

            return false;
        }

        return $this->sendLegacyResponse($login, $password, $challenge);
    }

    /**
     * Sends the digest for an already validated legacy challenge.
     *
     * @param string $login RouterOS username.
     * @param string $password RouterOS password.
     * @param string $challenge Validated 32-character hexadecimal challenge.
     * @return bool
     * @throws \Throwable Login transport or word processing fails.
     */
    private function sendLegacyResponse($login, $password, $challenge)
    {
        $response = '00' . md5(chr(0) . $password . pack('H*', $challenge));

        return $this->isSuccessfulLoginResponse($this->sendLogin([
            '=name=' . $login,
            '=response=' . $response
        ]));
    }

    /**
     * Writes a login sentence and reads its unparsed response.
     *
     * @param string[] $words Login attribute words without the command word.
     * @return array[]
     * @throws \Throwable Login transport or word processing fails.
     */
    private function sendLogin(array $words)
    {
        array_unshift($words, '/login');
        $this->write($words);

        return $this->read(false);
    }

    /**
     * Checks completion and records login traps or malformed-response errors.
     *
     * @param mixed $response Raw login response to validate.
     * @return bool
     */
    private function isSuccessfulLoginResponse($response)
    {
        if (!is_array($response)) {
            $this->errorString = 'RouterOS login did not return a valid response.';

            return false;
        }
        if ($this->hasResponseType($response, '!trap') || $this->hasResponseType($response, '!fatal')) {
            $this->setErrorFromResponse($response);

            return false;
        }
        if ($this->hasResponseType($response, '!done')) {
            return true;
        }

        $this->errorString = 'RouterOS login did not complete.';

        return false;
    }

    /**
     * Extracts ret from a completed login response, if present.
     *
     * @param array[] $response Raw login sentences.
     * @return string|null
     */
    private function loginChallenge(array $response): ?string
    {
        foreach ($response as $sentence) {
            if (!$this->sentenceHasType($sentence, '!done')) {
                continue;
            }
            $attributes = SentenceWords::attributes($sentence);
            if (array_key_exists('ret', $attributes)) {
                return $attributes['ret'];
            }
        }

        return null;
    }

    /**
     * Checks the exact hexadecimal shape of a legacy login challenge.
     *
     * @param mixed $challenge Candidate challenge.
     * @return bool
     */
    private function isValidLegacyChallenge($challenge)
    {
        return is_string($challenge) && preg_match('/^[a-f0-9]{32}$/iD', $challenge) === 1;
    }

    /**
     * Returns the stored transport or rejects an absent connection.
     *
     * A failed factory can leave the false sentinel; this method only rejects null.
     *
     * @return object|false
     * @throws \Throwable The transport is null.
     */
    private function getTransport()
    {
        if ($this->transport === null) {
            throw new Exception('RouterOS transport is not connected.');
        }

        return $this->transport;
    }

    /**
     * Checks whether any response sentence starts with the requested type.
     *
     * @param array[] $responses Raw response sentences.
     * @param string $type RouterOS response word, including the exclamation mark.
     * @return bool
     */
    private function hasResponseType(array $responses, $type)
    {
        foreach ($responses as $sentence) {
            if ($this->sentenceHasType($sentence, $type)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Checks the leading RouterOS response word.
     *
     * @param string[] $sentence Raw sentence words.
     * @param string $type Expected response word.
     * @return bool
     */
    private function sentenceHasType(array $sentence, $type)
    {
        return SentenceWords::type($sentence) === $type;
    }

    /**
     * Copies the first trap or fatal message into the client diagnostic.
     *
     * @param array[] $responses Raw response sentences.
     * @return void
     */
    private function setErrorFromResponse(array $responses)
    {
        foreach ($responses as $sentence) {
            if (!$this->sentenceHasType($sentence, '!trap') && !$this->sentenceHasType($sentence, '!fatal')) {
                continue;
            }

            $attributes = SentenceWords::attributes($sentence);
            $this->errorString = isset($attributes['message']) ? $attributes['message'] : 'RouterOS request failed.';

            return;
        }
    }
}
