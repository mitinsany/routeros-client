<?php

declare(strict_types=1);

namespace MitinSany\RouterOS;

use Exception;
use MitinSany\RouterOS\Protocol\SentenceWords;

/**
 * RouterOS command helpers built on the synchronous API client.
 */
class RouterOS extends Api
{
    /**
     * @var mixed Stored caller metadata; not a connection endpoint.
     */
    private $hostname;
    /**
     * @var bool Guard for mutating helper methods only.
     */
    private $readOnly = false;

    /**
     * @var callable[] Tagged asynchronous reply consumers.
     */
    private $callbacks = [];
    /**
     * @var int Next callback-tag sequence number.
     */
    private $tagIndex = 1;

    /**
     * Returns the stored hostname metadata.
     *
     * This metadata is not used to select a connection endpoint.
     *
     * @return mixed
     */
    public function getHostname()
    {
        return $this->hostname;
    }

    /**
     * Stores hostname metadata without changing the connection endpoint.
     *
     * @param mixed $hostname Caller metadata.
     * @return void
     */
    public function setHostname($hostname): void
    {
        $this->hostname = $hostname;
    }

    /**
     * Reports whether mutating helper methods are disabled.
     *
     * This flag does not restrict inherited command() or write().
     *
     * @return bool
     */
    public function isReadOnly(): bool
    {
        return $this->readOnly;
    }

    /**
     * Enables or disables the mutation guard on command helpers.
     *
     * @param mixed $enabled Boolean-cast setting.
     * @return void
     */
    public function setReadOnly($enabled): void
    {
        $this->readOnly = (bool) $enabled;
    }

    /**
     * Prints records with optional properties, query words and callback dispatch.
     *
     * Synchronous failures return false; callback mode returns a tag.
     * Query-word ordering is preserved, and attributes are encoded separately.
     *
     * @param string $cmd RouterOS section path.
     * @param string[]|string|false $proplist Requested properties, or false for no restriction.
     * @param array $args Ordinary print attributes; queries belong in queryWords.
     * @param bool $assoc Index synchronous records by .id when present.
     * @param callable|false $callback Tagged callback, or false for a synchronous request.
     * @param string[] $queryWords Ordered, ready-to-send RouterOS query words.
     * @return array[]|false|string
     * @throws \Throwable An asynchronous write fails before returning its tag.
     */
    public function getAll($cmd, $proplist = false, $args = [], $assoc = false, $callback = false, $queryWords = [])
    {
        $attributes = [];
        if ($proplist !== false) {
            $attributes['.proplist'] = is_array($proplist) ? implode(',', $proplist) : $proplist;
        }

        foreach ($args as $key => $value) {
            $attributes[$key] = $value;
        }

        $result = $this->request($this->commandPath($cmd, 'print'), $attributes, $callback, $queryWords);
        if ($callback !== false || $result === false || !$assoc) {
            return $result;
        }

        $records = [];
        foreach ($result as $record) {
            if (isset($record['.id'])) {
                $records[$record['.id']] = $record;
            } else {
                $records[] = $record;
            }
        }

        return $records;
    }

    /**
     * Updates records using the section set command.
     *
     * Returns false for a guarded mutation or synchronous failure.
     *
     * @param string $cmd RouterOS section path.
     * @param array $args Attributes, including .id when targeting a record.
     * @param callable|false $callback Optional tagged callback.
     * @return bool|string
     * @throws \Throwable An asynchronous write fails before returning its tag.
     */
    public function set($cmd, $args = [], $callback = false)
    {
        return $this->mutate($this->commandPath($cmd, 'set'), $args, $callback);
    }

    /**
     * Requests a device reboot unless the helper mutation guard is enabled.
     *
     * @return bool
     */
    public function reboot()
    {
        return $this->mutate('/system/reboot');
    }

    /**
     * Requests RouterOS tool/fetch for a URL.
     *
     * Returns false for a guarded mutation or synchronous failure.
     *
     * @param string $url Fetch URL.
     * @param callable|false $callback Optional tagged callback.
     * @return bool|string
     * @throws \Throwable An asynchronous write fails before returning its tag.
     */
    public function fetchUrl($url, $callback = false)
    {
        return $this->mutate('/tool/fetch', ['url' => $url], $callback);
    }

    /**
     * Cancels tagged requests through the RouterOS cancel command.
     *
     * Returns false for a guarded mutation or synchronous failure.
     *
     * @param string|false $tag Tag to cancel, or false to omit the attribute.
     * @param callable|false $callback Optional tagged callback.
     * @return bool|string
     * @throws \Throwable An asynchronous write fails before returning its tag.
     */
    public function cancel($tag = false, $callback = false)
    {
        $attributes = $tag === false ? [] : ['tag' => $tag];

        return $this->mutate('/cancel', $attributes, $callback);
    }

    /**
     * Moves a record before the destination identifier.
     *
     * Returns false for a guarded mutation or synchronous failure.
     *
     * @param string $cmd RouterOS section path.
     * @param string $id Record identifier.
     * @param string $before Destination record identifier.
     * @param callable|false $callback Optional tagged callback.
     * @return bool|string
     * @throws \Throwable An asynchronous write fails before returning its tag.
     */
    public function move($cmd, $id, $before, $callback = false)
    {
        return $this->mutate(
            $this->commandPath($cmd, 'move'),
            ['.id' => $id, 'destination' => $before],
            $callback
        );
    }

    /**
     * Adds a record and reports success or a callback tag.
     *
     * The synchronous result is boolean; it does not return the !done ret identifier.
     * Returns false for a guarded mutation or synchronous failure.
     *
     * @param string $cmd RouterOS section path.
     * @param array $args New record attributes.
     * @param callable|false $callback Optional tagged callback.
     * @return bool|string
     * @throws \Throwable An asynchronous write fails before returning its tag.
     */
    public function add($cmd, $args = [], $callback = false)
    {
        return $this->mutate($this->commandPath($cmd, 'add'), $args, $callback);
    }

    /**
     * Removes the record identified by .id.
     *
     * Returns false for a guarded mutation or synchronous failure.
     *
     * @param string $cmd RouterOS section path.
     * @param string $id Record identifier.
     * @param callable|false $callback Optional tagged callback.
     * @return bool|string
     * @throws \Throwable An asynchronous write fails before returning its tag.
     */
    public function remove($cmd, $id, $callback = false)
    {
        return $this->mutate($this->commandPath($cmd, 'remove'), ['.id' => $id], $callback);
    }

    /**
     * Unsets a named attribute on a record.
     *
     * Returns false for a guarded mutation or synchronous failure.
     *
     * @param string $cmd RouterOS section path.
     * @param string $id Record identifier.
     * @param string $value Attribute name to unset.
     * @param callable|false $callback Optional tagged callback.
     * @return bool|string
     * @throws \Throwable An asynchronous write fails before returning its tag.
     */
    public function unsetValue($cmd, $id, $value, $callback = false)
    {
        return $this->mutate(
            $this->commandPath($cmd, 'unset'),
            ['.id' => $id, 'value' => $value],
            $callback
        );
    }

    /**
     * Runs a wireless scan on an interface.
     *
     * Returns false for a guarded mutation or synchronous failure.
     *
     * @param string $id Interface identifier.
     * @param string $duration RouterOS duration.
     * @param callable|false $callback Optional tagged callback.
     * @return bool|string
     * @throws \Throwable An asynchronous write fails before returning its tag.
     */
    public function scan($id, $duration = '00:10:00', $callback = false)
    {
        return $this->mutate(
            '/interface/wireless/scan',
            ['interface' => $id, 'duration' => $duration],
            $callback
        );
    }

    /**
     * Runs the wireless frequency monitor.
     *
     * Returns false for a guarded mutation or synchronous failure.
     *
     * @param string $id Interface identifier.
     * @param string $duration RouterOS duration.
     * @param callable|false $callback Optional tagged callback.
     * @return bool|string
     * @throws \Throwable An asynchronous write fails before returning its tag.
     */
    public function frequencyMonitor($id, $duration = '00:02:00', $callback = false)
    {
        return $this->mutate(
            '/interface/wireless/frequency-monitor',
            ['interface' => $id, 'duration' => $duration],
            $callback
        );
    }

    /**
     * Registers a tagged listen request with a required callback.
     *
     * @param string $cmd RouterOS section path.
     * @param array|false $args Listen attributes, or false for none.
     * @param callable|null $callback Receives (RouterOS, bool, array|null) replies.
     * @return string|false
     * @throws \Throwable An asynchronous write fails before returning its tag.
     */
    public function listen($cmd, $args = false, $callback = null)
    {
        if (!is_callable($callback)) {
            return false;
        }

        return $this->request($this->commandPath($cmd, 'listen'), $args === false ? [] : $args, $callback);
    }

    /**
     * Starts a RouterOS bandwidth test.
     *
     * Returns false for a guarded mutation or synchronous failure.
     *
     * @param string $address Destination address.
     * @param string $speed Requested local and remote transmission speed.
     * @param string $protocol RouterOS bandwidth-test protocol.
     * @param callable|false $callback Optional tagged callback.
     * @return bool|string
     * @throws \Throwable An asynchronous write fails before returning its tag.
     */
    public function bandwidthTest($address, $speed = '1M', $protocol = 'tcp', $callback = false)
    {
        return $this->mutate(
            '/tool/bandwidth-test',
            ['address' => $address, 'speed' => $speed, 'protocol' => $protocol],
            $callback
        );
    }

    /**
     * Dispatches buffered tagged replies through the registered callbacks.
     *
     * Reads through !done or !fatal before dispatching; this is not per-sentence
     * streaming. Read failures return false and record a client diagnostic.
     *
     * @param bool $continue Caller-controlled flag, passed by reference.
     * @return bool
     * @throws \Throwable A callback exception propagates to the caller.
     */
    public function dispatch(&$continue)
    {
        try {
            $responses = $this->read(false);
        } catch (Exception $exception) {
            $this->setErrorString($exception->getMessage());

            return false;
        }

        foreach ($responses as $sentence) {
            $tag = SentenceWords::tag($sentence);
            if ($tag === false || !isset($this->callbacks[$tag])) {
                continue;
            }

            $callback = $this->callbacks[$tag];
            if (SentenceWords::type($sentence) === '!trap') {
                call_user_func($callback, $this, false, SentenceWords::attributes($sentence, true));
                unset($this->callbacks[$tag]);
            } elseif (SentenceWords::type($sentence) === '!re') {
                call_user_func($callback, $this, true, SentenceWords::attributes($sentence, true));
            } elseif (SentenceWords::type($sentence) === '!done') {
                call_user_func($callback, $this, true, null);
                unset($this->callbacks[$tag]);
            }

            if ($continue === false) {
                return false;
            }
        }

        return true;
    }

    /**
     * Applies the helper mutation guard and converts synchronous results to bool.
     *
     * @param string $path Complete command path.
     * @param array $attributes Command attributes.
     * @param callable|false $callback Optional tagged callback.
     * @return bool|string
     * @throws \Throwable An asynchronous write fails.
     */
    private function mutate($path, array $attributes = [], $callback = false)
    {
        if ($this->readOnly) {
            return false;
        }

        $result = $this->request($path, $attributes, $callback);
        if ($callback !== false) {
            return $result;
        }

        return $result !== false;
    }

    /**
     * Sends a command synchronously or registers its tagged callback.
     *
     * Synchronous exceptions are caught and recorded; asynchronous writes can throw.
     *
     * @param string $path Complete command path.
     * @param array $attributes Command attributes.
     * @param callable|false $callback Callback or synchronous mode.
     * @param string[] $queryWords Ordered, ready-to-send query words.
     * @return array[]|false|string
     * @throws \Throwable An asynchronous write fails.
     */
    private function request($path, array $attributes, $callback, array $queryWords = [])
    {
        $words = SentenceWords::command($path, $attributes, $queryWords);

        if ($callback !== false) {
            $tag = 'callback-' . $this->tagIndex;
            $this->tagIndex++;
            $words[] = '=.tag=' . $tag;
            $this->callbacks[$tag] = $callback;
            $this->write($words);

            return $tag;
        }

        try {
            $this->write($words);

            return $this->read(true);
        } catch (Exception $exception) {
            $this->setErrorString($exception->getMessage());

            return false;
        }
    }

    /**
     * Joins a section path and command action with one separator.
     *
     * @param string $cmd RouterOS section path.
     * @param string $action Action suffix.
     * @return string
     */
    private function commandPath($cmd, $action)
    {
        return rtrim($cmd, '/') . '/' . $action;
    }
}
