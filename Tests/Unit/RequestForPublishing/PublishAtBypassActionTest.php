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
use Sulu\Bundle\ActivityBundle\Application\Collector\DomainEventCollectorInterface;
use Sulu\Bundle\AutomationBundle\RequestForPublishing\PublishAtBypassAction;
use Sulu\Bundle\AutomationBundle\RequestForPublishing\PublishAtResourceResolver;
use Sulu\Bundle\AutomationBundle\RequestForPublishing\PublishAtTargets;
use Sulu\Bundle\AutomationBundle\Security\TaskPermissionChecker;
use Sulu\Bundle\AutomationBundle\Tasks\Manager\TaskManagerInterface;
use Sulu\Bundle\AutomationBundle\Tasks\Model\TaskInterface;
use Sulu\Bundle\AutomationBundle\Tasks\Model\TaskRepositoryInterface;
use Sulu\Component\Security\Authorization\PermissionTypes;
use Sulu\Content\Application\RequestWorkflow\WorkflowTransitionRequestStatusResolverInterface;
use Sulu\Content\Domain\Model\WorkflowTransitionRequest\WorkflowTransitionRequest;
use Sulu\Content\Domain\Value\WorkflowTransitionRequest\WorkflowTransitionRequestPlaceEnum;
use Sulu\Content\Domain\Value\WorkflowTransitionRequest\WorkflowTransitionRequestStatusEnum;
use Symfony\Component\HttpFoundation\RequestStack;

class PublishAtBypassActionTest extends TestCase
{
    use ProphecyTrait;

    private const NOW = '2026-11-18T10:00:00+00:00';

    public function testKeyLabelAndPermission(): void
    {
        $action = $this->createAction();

        $this->assertSame('bypass_publish_at', PublishAtBypassAction::getKey());
        $this->assertSame('sulu_automation.bypass_schedule_publishing_action', $action->getLabel());
        $this->assertSame(PermissionTypes::LIVE, $action->getPermission());
    }

    public function testIsAvailableForARequestInReviewWithAFutureDate(): void
    {
        $this->assertTrue($this->createAction()->isAvailable($this->createRequest()));
    }

    public function testIsNotAvailableOnceTheRequestIsApproved(): void
    {
        $action = $this->createAction(WorkflowTransitionRequestStatusEnum::APPROVED);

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

    public function testIsNotAvailableWhenItsPublishIsAlreadyScheduled(): void
    {
        $action = $this->createAction(pendingTaskIds: ['task-1']);

        $this->assertFalse($action->isAvailable($this->createRequest(taskId: 'task-1')));
    }

    public function testStatusMessageTellsThatThePublishIsScheduled(): void
    {
        $action = $this->createAction(pendingTaskIds: ['task-1']);

        $this->assertSame(
            ['message' => 'sulu_automation.publish_scheduled', 'parameters' => ['date' => '01.12.2026 10:00']],
            $action->getStatusMessage($this->createRequest(taskId: 'task-1')),
        );
    }

    public function testStatusMessageStaysSilentWithoutAScheduledTask(): void
    {
        $this->assertNull($this->createAction()->getStatusMessage($this->createRequest()));
    }

    public function testStatusMessageIsLeftToThePublishActionOnceApproved(): void
    {
        $action = $this->createAction(WorkflowTransitionRequestStatusEnum::APPROVED, ['task-1']);

        $this->assertNull($action->getStatusMessage($this->createRequest(taskId: 'task-1')));
    }

    public function testExecuteSchedulesThePublishOfARequestInReview(): void
    {
        $taskManager = $this->prophesize(TaskManagerInterface::class);
        $task = $this->prophesize(TaskInterface::class);
        $task->getId()->willReturn('task-1');
        $taskManager->create(Argument::any())->shouldBeCalled()->willReturn($task->reveal());

        $request = $this->createRequest();
        $this->createAction(taskManager: $taskManager)->execute($request);

        $this->assertSame('task-1', $request->getData()['publishAtTaskId']);
    }

    private function createRequest(string $resourceKey = 'pages', ?array $data = null, ?string $taskId = null): WorkflowTransitionRequest
    {
        $request = new WorkflowTransitionRequest($resourceKey, 'page-uuid', 'en', 'review', WorkflowTransitionRequestPlaceEnum::OPEN);
        $data ??= ['publishAutomatically' => true, 'publishAt' => '2026-12-01T10:00:00+00:00'];
        if (null !== $taskId) {
            $data['publishAtTaskId'] = $taskId;
        }
        $request->setData($data);

        return $request;
    }

    /**
     * @param list<string> $pendingTaskIds
     */
    private function createAction(
        WorkflowTransitionRequestStatusEnum $status = WorkflowTransitionRequestStatusEnum::PENDING,
        array $pendingTaskIds = [],
        $taskManager = null,
    ): PublishAtBypassAction {
        $statusResolver = $this->prophesize(WorkflowTransitionRequestStatusResolverInterface::class);
        $statusResolver->resolve(Argument::type(WorkflowTransitionRequest::class))->willReturn($status);

        $taskRepository = $this->prophesize(TaskRepositoryInterface::class);
        $taskRepository->findPendingTasks(Argument::cetera())->willReturn(\array_map(
            function(string $id): TaskInterface {
                $task = $this->prophesize(TaskInterface::class);
                $task->getId()->willReturn($id);

                return $task->reveal();
            },
            $pendingTaskIds,
        ));

        $taskManager ??= $this->prophesize(TaskManagerInterface::class);
        $resourceResolver = $this->prophesize(PublishAtResourceResolver::class);
        $resourceResolver->resolve('pages', 'page-uuid', 'en')->willReturn([
            'title' => 'Page title',
            'webspaceKey' => 'example',
            'securityContext' => 'sulu.webspaces.example',
        ]);

        return new PublishAtBypassAction(
            new PublishAtTargets(),
            $taskManager->reveal(),
            $taskRepository->reveal(),
            $this->prophesize(TaskPermissionChecker::class)->reveal(),
            $statusResolver->reveal(),
            new RequestStack(),
            $this->prophesize(DomainEventCollectorInterface::class)->reveal(),
            $resourceResolver->reveal(),
            new \DateTimeImmutable(self::NOW),
        );
    }
}
