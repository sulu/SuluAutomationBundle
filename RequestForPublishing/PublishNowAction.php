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
use Sulu\Component\Security\Authorization\PermissionTypes;
use Sulu\Content\Application\RequestWorkflow\WorkflowTransitionRequestStatusResolverInterface;
use Sulu\Content\Application\WorkflowTransitionRequest\Action\WorkflowTransitionRequestActionInterface;
use Sulu\Content\Domain\Model\WorkflowTransitionRequest\WorkflowTransitionRequest;
use Sulu\Content\Domain\Value\WorkflowTransitionRequest\WorkflowTransitionRequestStatusEnum;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;

/**
 * Publishes an approved request at once instead of at the date it names. {@see PublishAtAction} takes the plain
 * publish over while that date lies ahead, so this is the way to publish earlier. {@see PublishAtTaskCanceller} aborts
 * the scheduled task when the publish settles the request.
 *
 * @internal
 *
 * @final
 */
class PublishNowAction implements WorkflowTransitionRequestActionInterface
{
    public const KEY = 'publish_now';

    public function __construct(
        private readonly PublishAtTargets $targets,
        private readonly WorkflowTransitionRequestStatusResolverInterface $statusResolver,
        private readonly TokenStorageInterface $tokenStorage,
        private readonly PublishAtPublisher $publisher,
        private readonly ?\DateTimeImmutable $now = null,
    ) {
    }

    public static function getKey(): string
    {
        return self::KEY;
    }

    public function getLabel(): string
    {
        return 'sulu_automation.publish_now';
    }

    public function getLabelParameters(WorkflowTransitionRequest $request): array
    {
        return [];
    }

    /**
     * The approval lets `edit` publish this request, and the publish checks the user's rights again.
     */
    public function getPermission(): string
    {
        return PermissionTypes::EDIT;
    }

    public function replacesPublish(WorkflowTransitionRequest $request): bool
    {
        return false;
    }

    public function getStatusMessage(WorkflowTransitionRequest $request): ?array
    {
        return null;
    }

    public function isAvailable(WorkflowTransitionRequest $request): bool
    {
        if (!$this->targets->supports($request->getResourceKey())) {
            return false;
        }

        if (WorkflowTransitionRequestStatusEnum::APPROVED !== $this->statusResolver->resolve($request)) {
            return false;
        }

        $publishAt = PublishAtAction::readPublishAt($request->getData());

        return null !== $publishAt && $publishAt > ($this->now ?? new \DateTimeImmutable());
    }

    public function execute(WorkflowTransitionRequest $request): void
    {
        $user = $this->tokenStorage->getToken()?->getUser();
        if (!$user instanceof UserInterface) {
            throw new AccessDeniedException('Publishing now needs a logged-in user.');
        }

        // The date takes the publish over while the toggle is on. The task id stays, so the canceller finds the task.
        $data = $request->getData();
        $request->setData([...$data, PublishAtAction::TOGGLE_KEY => false]);

        try {
            $this->publisher->publish($request, $user);
        } catch (\Throwable $exception) {
            $request->setData($data);

            throw $exception;
        }
    }
}
