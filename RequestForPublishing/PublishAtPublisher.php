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

use Sulu\Component\Security\Authentication\UserInterface;
use Sulu\Content\Domain\Model\WorkflowTransitionRequest\WorkflowTransitionRequest;
use Task\Handler\TaskHandlerFactoryInterface;

/**
 * Publishes the content of a request at once, through the task handler of its resource, so the same checks run as for
 * a scheduled publish of the user.
 *
 * @internal
 */
final class PublishAtPublisher
{
    public function __construct(
        private readonly PublishAtTargets $targets,
        private readonly TaskHandlerFactoryInterface $handlerFactory,
    ) {
    }

    public function publish(WorkflowTransitionRequest $request, UserInterface $user): void
    {
        $this->handlerFactory
            ->create($this->targets->getHandlerClass($request->getResourceKey()))
            ->handle(['id' => $request->getResourceId(), 'locale' => $request->getLocale(), 'userId' => $user->getId()]);
    }
}
