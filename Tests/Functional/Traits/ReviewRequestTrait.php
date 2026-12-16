<?php

/*
 * This file is part of Sulu.
 *
 * (c) Sulu GmbH
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace Sulu\Bundle\AutomationBundle\Tests\Functional\Traits;

use Sulu\Bundle\ContactBundle\Entity\Contact;
use Sulu\Bundle\SecurityBundle\Entity\Permission;
use Sulu\Bundle\SecurityBundle\Entity\Role;
use Sulu\Bundle\SecurityBundle\Entity\User;
use Sulu\Bundle\SecurityBundle\Entity\UserRole;
use Sulu\Page\Infrastructure\Sulu\Admin\PageAdmin;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;

/**
 * Submits a request with a publish date for a page and lets a second user review it, through the admin API.
 */
trait ReviewRequestTrait
{
    use CreatePageTrait;

    /**
     * @return array{string, string} the page and its request, which waits for review
     */
    private function submitRequest(KernelBrowser $client, string $publishAt): array
    {
        $page = $this->createPage($client, ['title' => 'Seo Title'], 'request_for_review');
        $requestId = $page['activeWorkflowTransitionRequest']['id'] ?? '';

        $client->jsonRequest('POST', '/admin/api/workflow-transition-requests/' . $requestId . '.json?action=submit', [
            'publishAutomatically' => true,
            'publishAt' => (new \DateTimeImmutable($publishAt))->format('Y-m-d\TH:i:s'),
        ]);
        $this->assertHttpStatusCode(200, $client->getResponse());
        $this->assertSame('review', $this->getWorkflowPlace($client, $page['id']));

        $this->createReviewer();

        return [$page['id'], $requestId];
    }

    private function postAsReviewer(KernelBrowser $client, string $requestId, string $query): void
    {
        $url = '/admin/api/workflow-transition-requests/' . $requestId . '.json?' . $query;
        $client->jsonRequest('POST', $url, [], ['PHP_AUTH_USER' => 'reviewer']);
        $this->assertHttpStatusCode(200, $client->getResponse());
    }

    private function getWorkflowPlace(KernelBrowser $client, string $pageId): string
    {
        $client->jsonRequest('GET', '/admin/api/pages/' . $pageId . '?locale=en&webspace=sulu_io');
        $this->assertHttpStatusCode(200, $client->getResponse());

        return \json_decode((string) $client->getResponse()->getContent(), true)['workflowPlace'];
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
