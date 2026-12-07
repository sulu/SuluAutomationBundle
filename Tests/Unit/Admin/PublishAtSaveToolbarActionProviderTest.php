<?php

/*
 * This file is part of Sulu.
 *
 * (c) Sulu GmbH
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace Sulu\Bundle\AutomationBundle\Tests\Unit\Admin;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Prophecy\PhpUnit\ProphecyTrait;
use Sulu\Article\Domain\Model\Article;
use Sulu\Article\Domain\Model\ArticleInterface;
use Sulu\Bundle\AdminBundle\Admin\View\SaveAndCreateToolbarAction;
use Sulu\Bundle\AutomationBundle\Admin\AutomationAdmin;
use Sulu\Bundle\AutomationBundle\Admin\PublishAtSaveToolbarActionProvider;
use Sulu\Bundle\AutomationBundle\TaskHandler\ArticlePublishTaskHandler;
use Sulu\Bundle\AutomationBundle\TaskHandler\PagePublishTaskHandler;
use Sulu\Bundle\AutomationBundle\TaskHandler\SnippetPublishTaskHandler;
use Sulu\Component\Security\Authorization\SecurityCheckerInterface;
use Sulu\Page\Domain\Model\Page;
use Sulu\Page\Domain\Model\PageInterface;
use Sulu\Snippet\Domain\Model\SnippetInterface;

class PublishAtSaveToolbarActionProviderTest extends TestCase
{
    use ProphecyTrait;

    private function createProvider(bool $mayAdd = true): PublishAtSaveToolbarActionProvider
    {
        $securityChecker = $this->prophesize(SecurityCheckerInterface::class);
        $securityChecker->hasPermission(AutomationAdmin::SECURITY_CONTEXT, 'add')->willReturn($mayAdd);

        return new PublishAtSaveToolbarActionProvider($securityChecker->reveal());
    }

    /**
     * @param class-string $contentRichEntityClass
     */
    #[DataProvider('provideContent')]
    public function testOffersTheEntryForContentWithAPublishTask(string $contentRichEntityClass, string $entityInterface, string $handlerClass): void
    {
        $toolbarActions = $this->createProvider()->getToolbarActions($contentRichEntityClass);

        $this->assertCount(2, $toolbarActions);

        [$saveAndPublishAt, $publishAt] = $toolbarActions;
        $this->assertInstanceOf(SaveAndCreateToolbarAction::class, $saveAndPublishAt);
        $this->assertInstanceOf(SaveAndCreateToolbarAction::class, $publishAt);

        $this->assertSame('sulu_automation.save_publish_at', $saveAndPublishAt->getOptions()['label']);
        $this->assertSame('sulu_automation.publish_at', $publishAt->getOptions()['label']);

        foreach ([$saveAndPublishAt, $publishAt] as $toolbarAction) {
            $options = $toolbarAction->getOptions();
            $this->assertSame('sulu_admin.save_and_create', $toolbarAction->getType());
            $this->assertSame('sulu_automation.publish_at', $options['title']);
            $this->assertSame('tasks', $options['resourceKey']);
            $this->assertSame(['entityClass' => $entityInterface], $options['parameters']);
            $this->assertSame('entityId', $options['idParameter']);
            $this->assertSame($handlerClass, $options['data']['handlerClass']);
            $this->assertSame('live', $options['permission']);
            $this->assertSame('sulu_automation_publish_at', $options['formKey']);
            $this->assertTrue($options['data']['replacePlanned']);
            $this->assertSame('schedule', $options['publishDateField']);
        }

        $this->assertSame('(!_permissions || _permissions.edit)', $saveAndPublishAt->getOptions()['visible_condition']);
        $this->assertArrayNotHasKey('save', $saveAndPublishAt->getOptions());
        $this->assertSame('save_publish', $saveAndPublishAt->getOptions()['after']);

        $this->assertArrayNotHasKey('visible_condition', $publishAt->getOptions(), 'Publishing needs no right to edit.');
        $this->assertFalse($publishAt->getOptions()['save']);
        $this->assertSame('publish', $publishAt->getOptions()['after']);
    }

    /**
     * @return iterable<string, array{class-string, class-string, class-string}>
     */
    public static function provideContent(): iterable
    {
        yield 'page' => [Page::class, PageInterface::class, PagePublishTaskHandler::class];
        yield 'article' => [Article::class, ArticleInterface::class, ArticlePublishTaskHandler::class];
        yield 'snippet' => [SnippetInterface::class, SnippetInterface::class, SnippetPublishTaskHandler::class];
    }

    public function testOffersNothingForOtherContent(): void
    {
        $this->assertSame([], $this->createProvider()->getToolbarActions(\stdClass::class));
    }

    public function testOffersNothingWithoutThePermissionToAddTasks(): void
    {
        $this->assertSame([], $this->createProvider(false)->getToolbarActions(Page::class));
    }
}
