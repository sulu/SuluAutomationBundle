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
use Sulu\Bundle\AutomationBundle\Tests\Functional\Traits\CreatePageTrait;
use Sulu\Bundle\ContactBundle\Entity\Contact;
use Sulu\Bundle\SecurityBundle\Entity\Permission;
use Sulu\Bundle\SecurityBundle\Entity\Role;
use Sulu\Bundle\SecurityBundle\Entity\User;
use Sulu\Bundle\SecurityBundle\Entity\UserRole;
use Sulu\Bundle\TestBundle\Testing\SuluTestCase;
use Sulu\Content\Domain\Model\WorkflowTransitionRequest\WorkflowTransitionRequest;
use Sulu\Page\Infrastructure\Sulu\Admin\PageAdmin;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;

class PublishAtSchedulerTest extends SuluTestCase
{
    use CreatePageTrait;

    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = $this->createAuthenticatedClient();
        $this->purgeDatabase();
        SwitchableCheck::$refuses = false;
    }

    public function testApprovingARequestWithAPassedDatePublishesThePage(): void
    {
        [$pageId, $requestId] = $this->submitRequest('+1 hour');
        $this->letTheDatePass($requestId);

        $this->approve($requestId);

        $this->assertSame('published', $this->getWorkflowPlace($pageId));
    }

    public function testALastCheckPassingAfterAPassedDatePublishesThePage(): void
    {
        SwitchableCheck::$refuses = true;
        [$pageId, $requestId] = $this->submitRequest('+1 hour');
        $this->letTheDatePass($requestId);
        $this->approve($requestId);

        $this->retryCheck($requestId);

        $this->assertSame('published', $this->getWorkflowPlace($pageId));
    }

    public function testALastCheckPassingStoresTheTaskWithItsRequest(): void
    {
        SwitchableCheck::$refuses = true;
        [, $requestId] = $this->submitRequest('+1 week');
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
        $this->assertNotSame('review', $this->getWorkflowPlace($page['id']));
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

    /**
     * @return array{string, string} the page and its request, which waits for review
     */
    private function submitRequest(string $publishAt): array
    {
        $page = $this->createPage($this->client, ['title' => 'Seo Title'], 'request_for_review');
        $requestId = $page['activeWorkflowTransitionRequest']['id'] ?? '';

        $this->client->jsonRequest('POST', '/admin/api/workflow-transition-requests/' . $requestId . '.json?action=submit', [
            'publishAutomatically' => true,
            'publishAt' => (new \DateTimeImmutable($publishAt))->format('Y-m-d\TH:i:s'),
        ]);
        $this->assertHttpStatusCode(200, $this->client->getResponse());
        $this->assertSame('review', $this->getWorkflowPlace($page['id']));

        $this->createReviewer();

        return [$page['id'], $requestId];
    }

    private function approve(string $requestId): void
    {
        $this->postAsReviewer($requestId, 'action=approve');
    }

    private function retryCheck(string $requestId): void
    {
        SwitchableCheck::$refuses = false;
        $this->postAsReviewer($requestId, 'action=retry&validator=switchable');
    }

    private function postAsReviewer(string $requestId, string $query): void
    {
        $url = '/admin/api/workflow-transition-requests/' . $requestId . '.json?' . $query;
        $this->client->jsonRequest('POST', $url, [], ['PHP_AUTH_USER' => 'reviewer']);
        $this->assertHttpStatusCode(200, $this->client->getResponse());
    }

    private function getWorkflowPlace(string $pageId): string
    {
        $this->client->jsonRequest('GET', '/admin/api/pages/' . $pageId . '?locale=en&webspace=sulu_io');
        $this->assertHttpStatusCode(200, $this->client->getResponse());

        return \json_decode((string) $this->client->getResponse()->getContent(), true)['workflowPlace'];
    }

    /**
     * A second user with real permissions, because nobody approves their own request and the publish checks the roles.
     */
    private function createReviewer(): void
    {
        $role = new Role();
        $role->setName('Reviewer');
        $role->setSystem('Sulu');

        $permission = new Permission();
        $permission->setRole($role);
        $permission->setContext(PageAdmin::getPageSecurityContext('sulu_io'));
        $permission->setPermissions(255);

        $contact = new Contact();
        $contact->setFirstName('Second');
        $contact->setLastName('Reviewer');

        $user = new User();
        $user->setUsername('reviewer');
        $user->setPassword('test');
        $user->setSalt('');
        $user->setLocale('en');
        $user->setContact($contact);

        $userRole = new UserRole();
        $userRole->setRole($role);
        $userRole->setUser($user);
        $userRole->setLocale('["en"]');
        $user->addUserRole($userRole);

        foreach ([$role, $permission, $contact, $user, $userRole] as $entity) {
            self::getEntityManager()->persist($entity);
        }
        self::getEntityManager()->flush();
    }
}
