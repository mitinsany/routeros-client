<?php

declare(strict_types=1);

namespace MitinSany\RouterOS\Synchronization;

use MitinSany\RouterOS\Enum\SynchronizationEventType;
use MitinSany\RouterOS\Enum\SynchronizationOperation;

/**
 * Immutable synchronization metadata, without configuration attribute values.
 */
final class SynchronizationEvent
{
    /**
     * @var \MitinSany\RouterOS\Enum\SynchronizationEventType Event kind.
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
     * @var \MitinSany\RouterOS\Enum\SynchronizationOperation|null Failed mutation kind.
     */
    private $operation;
    /**
     * @var string|null Unformatted diagnostic text.
     */
    private $message;

    /**
     * Stores immutable event metadata without configuration attributes.
     *
     * @param \MitinSany\RouterOS\Enum\SynchronizationEventType $type Event kind.
     * @param string|null $path RouterOS section path.
     * @param string|null $id Record identifier.
     * @param string|null $beforeId Destination identifier for a move.
     * @param \MitinSany\RouterOS\Enum\SynchronizationOperation|null $operation Failed mutation kind.
     * @param string|null $message Unformatted diagnostic text.
     * @throws \TypeError Event or operation is not the required enum type.
     */
    public function __construct(
        SynchronizationEventType $type,
        $path = null,
        $id = null,
        $beforeId = null,
        ?SynchronizationOperation $operation = null,
        $message = null
    ) {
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
     * @return \MitinSany\RouterOS\Enum\SynchronizationEventType
     */
    public function getType(): SynchronizationEventType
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
     * @return \MitinSany\RouterOS\Enum\SynchronizationOperation|null
     */
    public function getOperation(): ?SynchronizationOperation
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
