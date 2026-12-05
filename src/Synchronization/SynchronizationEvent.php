<?php

declare(strict_types=1);

namespace MitinSany\RouterOS\Synchronization;

/**
 * Immutable synchronization metadata, without configuration attribute values.
 */
final class SynchronizationEvent
{
    private $type;
    private $path;
    private $id;
    private $beforeId;
    private $operation;
    private $message;

    /**
     * @param string $type SynchronizationEventType value.
     * @param string|null $path RouterOS section.
     * @param string|null $id RouterOS record identifier.
     * @param string|null $beforeId Destination identifier for a move.
     * @param string|null $operation SynchronizationOperation value on failure.
     * @param string|null $message Diagnostic text, not a formatted event.
     */
    public function __construct($type, $path = null, $id = null, $beforeId = null, $operation = null, $message = null)
    {
        $this->type = $type;
        $this->path = $path;
        $this->id = $id;
        $this->beforeId = $beforeId;
        $this->operation = $operation;
        $this->message = $message;
    }

    /** @return string SynchronizationEventType value. */
    public function getType(): string
    {
        return $this->type;
    }

    /** @return string|null */
    public function getPath()
    {
        return $this->path;
    }

    /** @return string|null */
    public function getId()
    {
        return $this->id;
    }

    /** @return string|null */
    public function getBeforeId()
    {
        return $this->beforeId;
    }

    /** @return string|null SynchronizationOperation value on failure. */
    public function getOperation()
    {
        return $this->operation;
    }

    /** @return string|null */
    public function getMessage()
    {
        return $this->message;
    }
}
