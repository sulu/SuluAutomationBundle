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
 * Adds "Save and publish at" and "Publish at" to the save dropdown. Both schedule the publish of the content, replacing
 * a planned one, the first saves the content before. They sit behind "Save and publish" and "Publish". A date that
 * is not in the future publishes at once. The core hides them while a request for publishing is open.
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
                $this->createEntry(
                    'sulu_automation.save_publish_at',
                    $handlerClass,
                    $entityInterface,
                    true,
                    '(!_permissions || _permissions.edit)',
                    ContentViewBuilderFactory::ENTRY_SAVE_PUBLISH,
                ),
                $this->createEntry(
                    'sulu_automation.publish_at',
                    $handlerClass,
                    $entityInterface,
                    false,
                    null,
                    ContentViewBuilderFactory::ENTRY_PUBLISH,
                ),
            ];
        }

        return [];
    }

    private function createEntry(
        string $label,
        string $handlerClass,
        string $entityInterface,
        bool $save,
        ?string $visibleCondition,
        string $after,
    ): SaveAndCreateToolbarAction {
        $entry = new SaveAndCreateToolbarAction(
            label: $label,
            title: 'sulu_automation.publish_at',
            formKey: 'sulu_automation_publish_at',
            resourceKey: 'tasks',
            idParameter: 'entityId',
            data: ['handlerClass' => $handlerClass, 'replacePlanned' => true],
            parameters: ['entityClass' => $entityInterface],
            visibleCondition: $visibleCondition,
            permission: PermissionTypes::LIVE,
            save: $save,
            publishDateField: 'schedule',
        );

        return $entry->withOptions([...$entry->getOptions(), 'after' => $after]);
    }
}
