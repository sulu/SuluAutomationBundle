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

use Sulu\Bundle\AutomationBundle\Tests\Functional\Traits\CreatePageTrait;
use Sulu\Bundle\ContactBundle\Entity\Contact;
use Sulu\Bundle\SecurityBundle\Entity\Permission;
use Sulu\Bundle\SecurityBundle\Entity\Role;
use Sulu\Bundle\SecurityBundle\Entity\User;
use Sulu\Bundle\SecurityBundle\Entity\UserRole;
use Sulu\Bundle\TestBundle\Testing\SuluTestCase;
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
    }

    public function testApprovingARequestWithAPassedDatePublishesThePage(): void
    {
        $page = $this->createPage($this->client, ['title' => 'Seo Title'], 'request_for_review');
        $requestUrl = '/admin/api/workflow-transition-requests/' . ($page['activeWorkflowTransitionRequest']['id'] ?? '') . '.json';

        $this->client->jsonRequest('POST', $requestUrl . '?action=submit', [
            'publishAutomatically' => true,
            'publishAt' => (new \DateTimeImmutable('-1 hour'))->format('Y-m-d\TH:i:s'),
        ]);
        $this->assertHttpStatusCode(200, $this->client->getResponse());
        $this->assertSame('review', $this->getWorkflowPlace($page['id']));

        $this->createReviewer();
        $this->client->jsonRequest('POST', $requestUrl . '?action=approve', [], ['PHP_AUTH_USER' => 'reviewer']);
        $this->assertHttpStatusCode(200, $this->client->getResponse());

        $this->assertSame('published', $this->getWorkflowPlace($page['id']));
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
