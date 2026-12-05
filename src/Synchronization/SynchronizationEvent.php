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
    private $type;
    private $path;
    private $id;
    private $beforeId;
    private $operation;
    private $message;

    /**
     * @param SynchronizationEventType $type SynchronizationEventType value.
     * @param string|null $path RouterOS section.
     * @param string|null $id RouterOS record identifier.
     * @param string|null $beforeId Destination identifier for a move.
     * @param SynchronizationOperation|null $operation SynchronizationOperation value on failure.
     * @param string|null $message Diagnostic text, not a formatted event.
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

    /** @return SynchronizationEventType */
    public function getType(): SynchronizationEventType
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

    /** @return SynchronizationOperation|null */
    public function getOperation(): ?SynchronizationOperation
    {
        return $this->operation;
    }

    /** @return string|null */
    public function getMessage()
    {
        return $this->message;
    }
}
