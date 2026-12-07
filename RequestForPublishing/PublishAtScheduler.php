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

use Doctrine\ORM\EntityManagerInterface;
use Sulu\Component\Security\Authentication\UserInterface as SuluUserInterface;
use Sulu\Content\Application\WorkflowTransitionRequest\Event\WorkflowTransitionRequestActionEvent;
use Sulu\Content\Domain\Exception\WorkflowTransitionRequestPreValidationFailedException;
use Sulu\Content\Domain\Model\WorkflowTransitionRequest\WorkflowTransitionRequest;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Component\Security\Core\User\UserInterface;
use Task\Handler\TaskHandlerFactoryInterface;

/**
 * Once a request is approved, schedules its publish for the logged-in user, or publishes at once when the date has
 * passed. A missing permission or a refusing pre-validator does not fail the approval.
 */
final class PublishAtScheduler
{
    public function __construct(
        private readonly PublishAtAction $action,
        private readonly TokenStorageInterface $tokenStorage,
        private readonly PublishAtTargets $targets,
        private readonly TaskHandlerFactoryInterface $handlerFactory,
        private readonly EntityManagerInterface $entityManager,
    ) {
    }

    public function __invoke(WorkflowTransitionRequestActionEvent $event): void
    {
        if (!\in_array($event->getAction(), [
            WorkflowTransitionRequestActionEvent::APPROVED,
            WorkflowTransitionRequestActionEvent::VALIDATED,
        ], true)) {
            return;
        }

        $user = $this->tokenStorage->getToken()?->getUser();
        if (!$user instanceof UserInterface) {
            return;
        }

        $request = $event->getWorkflowTransitionRequest();

        if ($this->action->isDue($request) && $user instanceof SuluUserInterface) {
            $this->publishNow($request, $user);

            return;
        }

        if (!$this->action->isAvailable($request)) {
            return;
        }

        try {
            $this->action->execute($request);
            // Nothing else flushes after the last check, the task would run without the request knowing it.
            $this->entityManager->flush();
        } catch (AccessDeniedException) {
            // @ignoreException the user may not publish, the footer action stays for someone who may
        }
    }

    private function publishNow(WorkflowTransitionRequest $request, SuluUserInterface $user): void
    {
        try {
            $this->handlerFactory
                ->create($this->targets->getHandlerClass($request->getResourceKey()))
                ->handle(['id' => $request->getResourceId(), 'locale' => $request->getLocale(), 'userId' => $user->getId()]);
        } catch (AccessDeniedException|WorkflowTransitionRequestPreValidationFailedException) {
            // @ignoreException a refusal, the approval stands and the plain publish stays
        }
    }
}
