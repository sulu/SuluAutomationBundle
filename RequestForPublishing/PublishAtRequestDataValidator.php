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
 * With the switch on, a missing date would schedule nothing and the requester would not learn it.
 * A date that has passed is allowed, the approval publishes at once then.
 */
final class PublishAtRequestDataValidator
{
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
    }
}
