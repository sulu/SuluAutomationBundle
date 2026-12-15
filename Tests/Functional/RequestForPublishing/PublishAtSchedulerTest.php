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

class PublishAtSchedulerTest extends SuluTestCase
{
    use ReviewRequestTrait;

    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = $this->createAuthenticatedClient();
        $this->purgeDatabase();
        SwitchableCheck::$refuses = false;
    }

    public function testApprovingARequestWithAPassedDatePublishesThePage(): void
    {
        [$pageId, $requestId] = $this->submitRequest($this->client, '+1 hour');
        $this->letTheDatePass($requestId);

        $this->approve($requestId);

        $this->assertSame('published', $this->getWorkflowPlace($this->client, $pageId));
    }

    public function testALastCheckPassingAfterAPassedDatePublishesThePage(): void
    {
        SwitchableCheck::$refuses = true;
        [$pageId, $requestId] = $this->submitRequest($this->client, '+1 hour');
        $this->letTheDatePass($requestId);
        $this->approve($requestId);

        $this->retryCheck($requestId);

        $this->assertSame('published', $this->getWorkflowPlace($this->client, $pageId));
    }

    public function testALastCheckPassingStoresTheTaskWithItsRequest(): void
    {
        SwitchableCheck::$refuses = true;
        [, $requestId] = $this->submitRequest($this->client, '+1 week');
        $this->approve($requestId);

        $this->retryCheck($requestId);

        self::getEntityManager()->clear();
        $tasks = self::getEntityManager()->getRepository(Task::class)->findAll();
        $this->assertCount(1, $tasks);
        $request = self::getEntityManager()->find(WorkflowTransitionRequest::class, $requestId);
        $this->assertSame($tasks[0]->getId(), $request?->getData()[PublishAtAction::TASK_ID_KEY] ?? null);
    }

    public function testASubmitWithAPassedDateIsRefused(): void
    {
        $page = $this->createPage($this->client, ['title' => 'Seo Title'], 'request_for_review');
        $requestId = $page['activeWorkflowTransitionRequest']['id'] ?? '';

        $this->client->jsonRequest('POST', '/admin/api/workflow-transition-requests/' . $requestId . '.json?action=submit', [
            'publishAutomatically' => true,
            'publishAt' => (new \DateTimeImmutable('-1 hour'))->format('Y-m-d\TH:i:s'),
        ]);

        $this->assertHttpStatusCode(400, $this->client->getResponse());
        $this->assertNotSame('review', $this->getWorkflowPlace($this->client, $page['id']));
    }

    /**
     * The date was in the future when the request was submitted, and the approval came later.
     */
    private function letTheDatePass(string $requestId): void
    {
        $request = self::getEntityManager()->find(WorkflowTransitionRequest::class, $requestId);
        $this->assertNotNull($request);
        $request->setData([...$request->getData(), 'publishAt' => (new \DateTimeImmutable('-1 hour'))->format('Y-m-d\TH:i:s')]);
        self::getEntityManager()->flush();
    }

    private function approve(string $requestId): void
    {
        $this->postAsReviewer($this->client, $requestId, 'action=approve');
    }

    private function retryCheck(string $requestId): void
    {
        SwitchableCheck::$refuses = false;
        $this->postAsReviewer($this->client, $requestId, 'action=retry&validator=switchable');
    }
}
