<?php

/*
 * This file is part of Sulu.
 *
 * (c) Sulu GmbH
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace Sulu\Bundle\AutomationBundle\RequestForPublishing;

use Sulu\Content\Application\WorkflowTransitionRequest\Event\WorkflowTransitionRequestSubmittingEvent;
use Sulu\Content\Domain\Exception\InvalidWorkflowTransitionRequestDataException;

/**
 * With the switch on, a missing or past date would schedule nothing and the requester would not learn it.
 * The approval is different: a date that has passed by then publishes at once.
 *
 * @internal
 */
final class PublishAtRequestDataValidator
{
    public function __construct(private readonly ?\DateTimeImmutable $now = null)
    {
    }

    public function __invoke(WorkflowTransitionRequestSubmittingEvent $event): void
    {
        $data = $event->getData();
        if (true !== ($data[PublishAtAction::TOGGLE_KEY] ?? null)) {
            return;
        }

        $publishAt = PublishAtAction::readPublishAt($data);
        if (null === $publishAt) {
            throw new InvalidWorkflowTransitionRequestDataException([['key' => 'sulu_automation.publish_at_required', 'parameters' => []]]);
        }

        if ($publishAt <= ($this->now ?? new \DateTimeImmutable())) {
            throw new InvalidWorkflowTransitionRequestDataException([['key' => 'sulu_automation.publish_at_in_past', 'parameters' => []]]);
        }
    }
}
