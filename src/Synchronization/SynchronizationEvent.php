<?php

declare(strict_types=1);

namespace MitinSany\RouterOS\Synchronization;

/**
 * Immutable synchronization metadata, without configuration attribute values.
 */
final class SynchronizationEvent
{
    /**
     * @var string SynchronizationEventType value.
     */
    private $type;
    /**
     * @var string|null RouterOS section path.
     */
    private $path;
    /**
     * @var string|null Record identifier.
     */
    private $id;
    /**
     * @var string|null Move destination identifier.
     */
    private $beforeId;
    /**
     * @var string|null Failed SynchronizationOperation value.
     */
    private $operation;
    /**
     * @var string|null Unformatted diagnostic text.
     */
    private $message;

    /**
     * Stores immutable event metadata without configuration attributes.
     *
     * @param string $type SynchronizationEventType constant.
     * @param string|null $path RouterOS section path.
     * @param string|null $id Record identifier.
     * @param string|null $beforeId Destination identifier for a move.
     * @param string|null $operation Failed SynchronizationOperation value.
     * @param string|null $message Unformatted diagnostic text.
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

    /**
     * Returns the event kind.
     *
     * @return string
     */
    public function getType(): string
    {
        return $this->type;
    }

    /**
     * Returns the section path, or null for a general validation error.
     *
     * @return string|null
     */
    public function getPath()
    {
        return $this->path;
    }

    /**
     * Returns the record identifier when available.
     *
     * @return string|null
     */
    public function getId()
    {
        return $this->id;
    }

    /**
     * Returns the destination identifier for a successful move.
     *
     * @return string|null
     */
    public function getBeforeId()
    {
        return $this->beforeId;
    }

    /**
     * Returns the failed mutation kind, or null for other events.
     *
     * @return string|null
     */
    public function getOperation()
    {
        return $this->operation;
    }

    /**
     * Returns diagnostic text, or null when the event has no message.
     *
     * @return string|null
     */
    public function getMessage()
    {
        return $this->message;
    }
}
