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
 * The way to publish at a date while the request is not approved yet. A request with a future date replaces the plain
 * publish, so without this action nobody with the live permission could bypass the review. The task settles the
 * request as bypassed when it publishes.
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
        return 'sulu_automation.bypass_publish_on';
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
