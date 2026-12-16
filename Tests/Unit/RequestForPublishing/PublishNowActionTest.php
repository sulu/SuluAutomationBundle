<?php

/*
 * This file is part of Sulu.
 *
 * (c) Sulu GmbH
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace Sulu\Bundle\AutomationBundle\Tests\Unit\RequestForPublishing;

use PHPUnit\Framework\TestCase;
use Prophecy\Argument;
use Prophecy\PhpUnit\ProphecyTrait;
use Sulu\Bundle\AutomationBundle\RequestForPublishing\PublishAtPublisher;
use Sulu\Bundle\AutomationBundle\RequestForPublishing\PublishAtTargets;
use Sulu\Bundle\AutomationBundle\RequestForPublishing\PublishNowAction;
use Sulu\Bundle\AutomationBundle\TaskHandler\PagePublishTaskHandler;
use Sulu\Component\Security\Authentication\UserInterface;
use Sulu\Component\Security\Authorization\PermissionTypes;
use Sulu\Content\Application\RequestWorkflow\WorkflowTransitionRequestStatusResolverInterface;
use Sulu\Content\Domain\Model\WorkflowTransitionRequest\WorkflowTransitionRequest;
use Sulu\Content\Domain\Value\WorkflowTransitionRequest\WorkflowTransitionRequestPlaceEnum;
use Sulu\Content\Domain\Value\WorkflowTransitionRequest\WorkflowTransitionRequestStatusEnum;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Task\Handler\TaskHandlerFactoryInterface;
use Task\Handler\TaskHandlerInterface;

class PublishNowActionTest extends TestCase
{
    use ProphecyTrait;

    private const NOW = '2026-11-18T10:00:00+00:00';

    public function testKeyLabelAndPermission(): void
    {
        $action = $this->createAction();

        $this->assertSame('publish_now', PublishNowAction::getKey());
        $this->assertSame('sulu_automation.publish_now', $action->getLabel());
        $this->assertSame(PermissionTypes::EDIT, $action->getPermission());
        $this->assertFalse($action->replacesPublish($this->createRequest()));
        $this->assertNull($action->getStatusMessage($this->createRequest()));
    }

    public function testIsAvailableForAnApprovedRequestWithAFutureDate(): void
    {
        $this->assertTrue($this->createAction()->isAvailable($this->createRequest()));
    }

    public function testIsNotAvailableBeforeTheRequestIsApproved(): void
    {
        $action = $this->createAction(WorkflowTransitionRequestStatusEnum::PENDING);

        $this->assertFalse($action->isAvailable($this->createRequest()));
    }

    public function testIsNotAvailableWithoutAFutureDate(): void
    {
        $action = $this->createAction();

        $this->assertFalse($action->isAvailable($this->createRequest(data: [])));
        $this->assertFalse($action->isAvailable($this->createRequest(data: ['publishAutomatically' => false, 'publishAt' => '2026-12-01T10:00:00+00:00'])));
        $this->assertFalse($action->isAvailable($this->createRequest(data: ['publishAutomatically' => true, 'publishAt' => '2026-11-01T10:00:00+00:00'])));
    }

    public function testIsNotAvailableForContentWithoutAPublishTask(): void
    {
        $this->assertFalse($this->createAction()->isAvailable($this->createRequest(resourceKey: 'products')));
    }

    public function testExecuteSwitchesTheDateOffAndPublishesAsTheUser(): void
    {
        $request = $this->createRequest();
        $dataWhilePublishing = null;
        $handler = $this->prophesize(TaskHandlerInterface::class);
        $handler->handle(['id' => 'page-uuid', 'locale' => 'en', 'userId' => 42])
            ->shouldBeCalledOnce()
            ->will(function() use ($request, &$dataWhilePublishing): void {
                $dataWhilePublishing = $request->getData();
            });

        $this->createAction(handler: $handler->reveal())->execute($request);

        // the workflow refuses the publish of a user while the toggle is on
        $this->assertSame(
            ['publishAutomatically' => false, 'publishAt' => '2026-12-01T10:00:00+00:00', 'publishAtTaskId' => 'task-1'],
            $dataWhilePublishing,
        );
    }

    public function testExecuteRestoresTheDataWhenThePublishIsRefused(): void
    {
        $request = $this->createRequest();
        $handler = $this->prophesize(TaskHandlerInterface::class);
        $handler->handle(Argument::any())->willThrow(new AccessDeniedException());

        try {
            $this->createAction(handler: $handler->reveal())->execute($request);
            $this->fail('The refused publish must be rethrown.');
        } catch (AccessDeniedException) {
        }

        $this->assertSame(
            ['publishAutomatically' => true, 'publishAt' => '2026-12-01T10:00:00+00:00', 'publishAtTaskId' => 'task-1'],
            $request->getData(),
        );
    }

    public function testExecuteRefusesWithoutALoggedInUser(): void
    {
        $handler = $this->prophesize(TaskHandlerInterface::class);
        $handler->handle(Argument::any())->shouldNotBeCalled();

        $this->expectException(AccessDeniedException::class);

        $this->createAction(handler: $handler->reveal(), userId: null)->execute($this->createRequest());
    }

    /**
     * @param array<string, mixed>|null $data
     */
    private function createRequest(string $resourceKey = 'pages', ?array $data = null): WorkflowTransitionRequest
    {
        $request = new WorkflowTransitionRequest($resourceKey, 'page-uuid', 'en', 'review', WorkflowTransitionRequestPlaceEnum::OPEN);
        $request->setData($data ?? [
            'publishAutomatically' => true,
            'publishAt' => '2026-12-01T10:00:00+00:00',
            'publishAtTaskId' => 'task-1',
        ]);

        return $request;
    }

    private function createAction(
        WorkflowTransitionRequestStatusEnum $status = WorkflowTransitionRequestStatusEnum::APPROVED,
        ?TaskHandlerInterface $handler = null,
        ?int $userId = 42,
    ): PublishNowAction {
        $statusResolver = $this->prophesize(WorkflowTransitionRequestStatusResolverInterface::class);
        $statusResolver->resolve(Argument::type(WorkflowTransitionRequest::class))->willReturn($status);

        $token = $this->prophesize(TokenInterface::class);
        if (null !== $userId) {
            $user = $this->prophesize(UserInterface::class);
            $user->getId()->willReturn($userId);
            $token->getUser()->willReturn($user->reveal());
        } else {
            $token->getUser()->willReturn(null);
        }
        $tokenStorage = $this->prophesize(TokenStorageInterface::class);
        $tokenStorage->getToken()->willReturn($token->reveal());

        $handlerFactory = $this->prophesize(TaskHandlerFactoryInterface::class);
        if (null !== $handler) {
            $handlerFactory->create(PagePublishTaskHandler::class)->willReturn($handler);
        }

        return new PublishNowAction(
            new PublishAtTargets(),
            $statusResolver->reveal(),
            $tokenStorage->reveal(),
            new PublishAtPublisher(new PublishAtTargets(), $handlerFactory->reveal()),
            new \DateTimeImmutable(self::NOW),
        );
    }
}
