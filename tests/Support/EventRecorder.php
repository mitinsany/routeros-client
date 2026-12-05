<?php

declare(strict_types=1);

namespace MitinSany\RouterOS\Tests\Support;

use MitinSany\RouterOS\ConfigurationSynchronizer;
use MitinSany\RouterOS\Enum\SynchronizationEventType;
use MitinSany\RouterOS\Synchronization\SynchronizationEvent;

/**
 * Caller-owned collector and legacy text formatter for regression assertions.
 */
class EventRecorder
{
    private $events = [];

    public function __construct(ConfigurationSynchronizer $sync)
    {
        $sync->setEventHandler($this);
    }

    public function __invoke(SynchronizationEvent $event)
    {
        $this->events[] = $event;
    }

    public function clear()
    {
        $this->events = [];
    }

    public function getLogs()
    {
        $logs = [];
        foreach ($this->events as $event) {
            $logs[] = $this->format($event);
        }

        return $logs;
    }

    public function getErrors()
    {
        $errors = [];
        foreach ($this->events as $event) {
            if ($event->getType() === SynchronizationEventType::ERROR) {
                $errors[] = $this->format($event);
            }
        }

        return $errors;
    }

    private function format(SynchronizationEvent $event)
    {
        if ($event->getType() === SynchronizationEventType::ERROR) {
            if ($event->getOperation() === null) {
                return $event->getMessage() . ($event->getPath() === null ? '' : ' ' . $event->getPath());
            }
            $message = $this->value($event->getOperation()) . ' failed ' . $event->getPath();
            $message .= $event->getId() === null ? '' : ' ' . $event->getId();

            return $message . ($event->getMessage() === null ? '' : ': ' . $event->getMessage());
        }

        $message = $this->value($event->getType()) . ' ' . $event->getPath();
        if ($event->getId() !== null) {
            $message .= ' ' . $event->getId();
        }
        if ($event->getBeforeId() !== null) {
            $message .= ' ' . $event->getBeforeId();
        }

        return $message;
    }

    private function value($value)
    {
        return is_object($value) ? $value->value : $value;
    }
}
