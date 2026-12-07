<?php

/*
 * This file is part of Sulu.
 *
 * (c) Sulu GmbH
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace Sulu\Bundle\AutomationBundle\Admin;

use Sulu\Article\Domain\Model\ArticleInterface;
use Sulu\Bundle\AdminBundle\Admin\View\SaveAndCreateToolbarAction;
use Sulu\Bundle\AutomationBundle\TaskHandler\ArticlePublishTaskHandler;
use Sulu\Bundle\AutomationBundle\TaskHandler\PagePublishTaskHandler;
use Sulu\Bundle\AutomationBundle\TaskHandler\SnippetPublishTaskHandler;
use Sulu\Component\Security\Authorization\PermissionTypes;
use Sulu\Component\Security\Authorization\SecurityCheckerInterface;
use Sulu\Content\Infrastructure\Sulu\Admin\ContentViewBuilderFactory;
use Sulu\Content\Infrastructure\Sulu\Admin\SaveToolbarActionProviderInterface;
use Sulu\Page\Domain\Model\PageInterface;
use Sulu\Snippet\Domain\Model\SnippetInterface;

/**
 * Adds "Save and publish at" and "Publish at" to the save dropdown. The core hides them while a request for publishing
 * is open.
 */
final class PublishAtSaveToolbarActionProvider implements SaveToolbarActionProviderInterface
{
    private const HANDLERS = [
        PageInterface::class => PagePublishTaskHandler::class,
        ArticleInterface::class => ArticlePublishTaskHandler::class,
        SnippetInterface::class => SnippetPublishTaskHandler::class,
    ];

    public function __construct(private readonly SecurityCheckerInterface $securityChecker)
    {
    }

    public function getToolbarActions(string $contentRichEntityClass): array
    {
        if (!$this->securityChecker->hasPermission(AutomationAdmin::SECURITY_CONTEXT, PermissionTypes::ADD)) {
            return [];
        }

        foreach (self::HANDLERS as $entityInterface => $handlerClass) {
            if (!\is_a($contentRichEntityClass, $entityInterface, true)) {
                continue;
            }

            return [
                $this->createEntry('sulu_automation.save_publish_at', $handlerClass, $entityInterface, save: true),
                $this->createEntry('sulu_automation.publish_at', $handlerClass, $entityInterface, save: false),
            ];
        }

        return [];
    }

    private function createEntry(
        string $label,
        string $handlerClass,
        string $entityInterface,
        bool $save,
    ): SaveAndCreateToolbarAction {
        return new SaveAndCreateToolbarAction(
            label: $label,
            title: 'sulu_automation.publish_at',
            formKey: 'sulu_automation_publish_at',
            resourceKey: 'tasks',
            idParameter: 'entityId',
            data: ['handlerClass' => $handlerClass, 'replacePlanned' => true],
            parameters: ['entityClass' => $entityInterface],
            visibleCondition: $save ? '(!_permissions || _permissions.edit)' : null,
            permission: PermissionTypes::LIVE,
            after: $save ? ContentViewBuilderFactory::ENTRY_SAVE_PUBLISH : ContentViewBuilderFactory::ENTRY_PUBLISH,
            save: $save,
            publishDateField: 'schedule',
        );
    }
}
