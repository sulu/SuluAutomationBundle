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

use Sulu\Page\Domain\Model\Page;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;

trait CreatePageTrait
{
    /**
     * Creates a page below a new homepage through the admin API.
     *
     * @param array<string, string> $seo
     *
     * @return array{id: string, activeWorkflowTransitionRequest: array{id: string}|null}
     */
    private function createPage(KernelBrowser $client, array $seo = [], string $action = 'draft'): array
    {
        $homepage = new Page();
        $homepage->setLft(0);
        $homepage->setRgt(1);
        $homepage->setDepth(0);
        $homepage->setWebspaceKey('sulu_io');
        self::getEntityManager()->persist($homepage);
        self::getEntityManager()->flush();

        $client->jsonRequest(
            'POST',
            '/admin/api/pages?locale=en&webspace=sulu_io&parentId=' . $homepage->getId() . '&action=' . $action,
            ['template' => 'default', 'title' => 'Page', 'url' => '/page', 'seo' => $seo],
        );
        $this->assertHttpStatusCode(201, $client->getResponse());

        return \json_decode((string) $client->getResponse()->getContent(), true);
    }
}
