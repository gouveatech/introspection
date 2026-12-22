<?php

declare(strict_types=1);

namespace GouveaTech\Introspection\Collector\Events;

use GouveaTech\Events\ListenerRegistry;
use GouveaTech\Introspection\Collector\CollectionContext;
use GouveaTech\Introspection\Collector\CollectorInterface;
use GouveaTech\Introspection\Support\ClassNames;

/**
 * Event listeners from ListenerRegistry::describe() (gouveatech/events), which carries metadata only: event type,
 * priority, kind (callable or service) and target. No listener is resolved or called.
 */
final class EventListenerCollector implements CollectorInterface
{
    public function __construct(private readonly ListenerRegistry $registry, private readonly string $id = 'events')
    {
    }

    public function id(): string
    {
        return $this->id;
    }

    public function category(): string
    {
        return 'events';
    }

    public function collect(CollectionContext $context): mixed
    {
        $byEvent = [];
        foreach ($this->registry->describe() as $info) {
            $byEvent[$info->eventType][] = [
                'registration' => $info->registrationId,
                'priority' => $info->priority,
                'kind' => $info->kind,
                'target' => ClassNames::display($info->target),
            ];
        }
        ksort($byEvent, SORT_STRING);
        $events = [];
        foreach ($byEvent as $event => $listeners) {
            $events[] = ['id' => (string) $event, 'listeners' => $listeners];
        }

        return ['frozen' => $this->registry->isFrozen(), 'events' => $events];
    }
}
