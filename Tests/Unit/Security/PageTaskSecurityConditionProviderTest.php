<?php

declare(strict_types=1);

/*
 * This file is part of Sulu.
 *
 * (c) Sulu GmbH
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace Sulu\Bundle\AutomationBundle\Tests\Unit\Security;

use PHPUnit\Framework\TestCase;
use Prophecy\PhpUnit\ProphecyTrait;
use Sulu\Bundle\AdminBundle\Admin\Admin;
use Sulu\Bundle\AutomationBundle\Security\PageTaskSecurityConditionProvider;
use Sulu\Page\Domain\Exception\PageNotFoundException;
use Sulu\Page\Domain\Model\Page;
use Sulu\Page\Domain\Model\PageInterface;
use Sulu\Page\Domain\Repository\PageRepositoryInterface;
use Sulu\Snippet\Domain\Model\SnippetInterface;

class PageTaskSecurityConditionProviderTest extends TestCase
{
    use ProphecyTrait;

    public function testSupportsOnlyPages(): void
    {
        $provider = new PageTaskSecurityConditionProvider($this->prophesize(PageRepositoryInterface::class)->reveal());

        $this->assertTrue($provider->supports(PageInterface::class));
        $this->assertFalse($provider->supports(SnippetInterface::class));
    }

    public function testCreateConditionUsesWebspaceContextAndObjectOfPage(): void
    {
        $page = $this->prophesize(PageInterface::class);
        $page->getSecurityContext()->willReturn('sulu.webspaces.example');
        $pageRepository = $this->prophesize(PageRepositoryInterface::class);
        $pageRepository->getOneBy(['uuid' => 'page-uuid'])->willReturn($page->reveal());

        $condition = (new PageTaskSecurityConditionProvider($pageRepository->reveal()))
            ->createCondition(PageInterface::class, 'page-uuid', 'de');

        $this->assertSame('sulu.webspaces.example', $condition->getSecurityContext());
        $this->assertSame('de', $condition->getLocale());
        $this->assertSame(Page::class, $condition->getObjectType());
        $this->assertSame('page-uuid', $condition->getObjectId());
        $this->assertSame(Admin::SULU_ADMIN_SECURITY_SYSTEM, $condition->getSystem());
    }

    public function testCreateConditionOfMissingPageThrowsInvalidArgument(): void
    {
        $pageRepository = $this->prophesize(PageRepositoryInterface::class);
        $pageRepository->getOneBy(['uuid' => 'missing'])->willThrow(new PageNotFoundException(['uuid' => 'missing']));

        $this->expectException(\InvalidArgumentException::class);

        (new PageTaskSecurityConditionProvider($pageRepository->reveal()))
            ->createCondition(PageInterface::class, 'missing', 'de');
    }
}
