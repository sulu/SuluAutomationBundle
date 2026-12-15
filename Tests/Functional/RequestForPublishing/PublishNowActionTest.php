<?php

/*
 * This file is part of Sulu.
 *
 * (c) Sulu GmbH
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace Sulu\Bundle\AutomationBundle\Tests\Functional\RequestForPublishing;

use Sulu\Bundle\AutomationBundle\Entity\Task;
use Sulu\Bundle\AutomationBundle\RequestForPublishing\PublishAtAction;
use Sulu\Bundle\AutomationBundle\Tests\Application\SwitchableCheck;
use Sulu\Bundle\AutomationBundle\Tests\Functional\Traits\ReviewRequestTrait;
use Sulu\Bundle\TestBundle\Testing\SuluTestCase;
use Sulu\Content\Domain\Model\WorkflowTransitionRequest\WorkflowTransitionRequest;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Task\TaskStatus;

/**
 * Runs with the token of a logged-in user, under which the workflow refuses a publish while the date takes it over.
 */
class PublishNowActionTest extends SuluTestCase
{
    use ReviewRequestTrait;

    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = $this->createAuthenticatedClient();
        $this->purgeDatabase();
        SwitchableCheck::$refuses = false;
    }

    public function testPublishingNowPublishesThePageAndAbortsItsTask(): void
    {
        [$pageId, $requestId] = $this->submitRequest($this->client, '+1 week');
        $this->postAsReviewer($this->client, $requestId, 'action=approve');
        $this->assertSame('review', $this->getWorkflowPlace($this->client, $pageId));

        $this->postAsReviewer($this->client, $requestId, 'action=publish_now');

        $this->assertSame('published', $this->getWorkflowPlace($this->client, $pageId));

        self::getEntityManager()->clear();
        $request = self::getEntityManager()->find(WorkflowTransitionRequest::class, $requestId);
        $task = self::getEntityManager()->getRepository(Task::class)->find($request?->getData()[PublishAtAction::TASK_ID_KEY] ?? '');
        $this->assertInstanceOf(Task::class, $task);
        $executions = $this->getContainer()->get('task.storage.task_execution')->findByTaskUuid((string) $task->getTask()?->getUuid());
        $this->assertSame(TaskStatus::ABORTED, $executions[0]->getStatus());
    }

    public function testPublishingNowIsRefusedBeforeTheApproval(): void
    {
        [$pageId, $requestId] = $this->submitRequest($this->client, '+1 week');

        $this->client->jsonRequest(
            'POST',
            '/admin/api/workflow-transition-requests/' . $requestId . '.json?action=publish_now',
            [],
            ['PHP_AUTH_USER' => 'reviewer'],
        );

        $this->assertGreaterThanOrEqual(400, $this->client->getResponse()->getStatusCode());
        $this->assertSame('review', $this->getWorkflowPlace($this->client, $pageId));
    }
}
