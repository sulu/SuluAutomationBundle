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

use Sulu\Content\Domain\Model\WorkflowTransitionRequest\WorkflowTransitionRequest;
use Sulu\Content\Domain\Value\WorkflowTransitionRequest\WorkflowTransitionRequestStatusEnum;

/**
 * Schedules the publish of a request that is not approved yet. The core hides its own bypass once the request names a
 * future date, so this is the bypass for that case.
 *
 * @internal
 *
 * @final
 */
class PublishAtBypassAction extends PublishAtAction
{
    public const BYPASS_KEY = 'bypass_publish_at';

    public static function getKey(): string
    {
        return self::BYPASS_KEY;
    }

    public function getLabel(): string
    {
        return 'sulu_automation.bypass_schedule_publishing_action';
    }

    public function getStatusMessage(WorkflowTransitionRequest $request): ?array
    {
        $publishAt = $this->getPublishAt($request);
        if (null === $publishAt || !$this->targets->supports($request->getResourceKey())) {
            return null;
        }

        if (WorkflowTransitionRequestStatusEnum::APPROVED === $this->statusResolver->resolve($request)) {
            return null;
        }

        return $this->getScheduledMessage($request, $publishAt);
    }

    public function isAvailable(WorkflowTransitionRequest $request): bool
    {
        if (!$this->targets->supports($request->getResourceKey())) {
            return false;
        }

        if (WorkflowTransitionRequestStatusEnum::APPROVED === $this->statusResolver->resolve($request)) {
            return false;
        }

        $publishAt = $this->getPublishAt($request);
        if (null === $publishAt || $publishAt <= ($this->now ?? new \DateTimeImmutable())) {
            return false;
        }

        return !$this->hasPendingTask($request);
    }
}
