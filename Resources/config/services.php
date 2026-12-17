<?php

/*
 * This file is part of Sulu.
 *
 * (c) Sulu GmbH
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace Symfony\Component\DependencyInjection\Loader\Configurator;

use Sulu\Bundle\AutomationBundle\Admin\AutomationAdmin;
use Sulu\Bundle\AutomationBundle\Admin\PublishAtSaveToolbarActionProvider;
use Sulu\Bundle\AutomationBundle\Admin\View\AutomationViewBuilderFactory;
use Sulu\Bundle\AutomationBundle\Admin\View\AutomationViewBuilderFactoryInterface;
use Sulu\Bundle\AutomationBundle\Controller\TaskController;
use Sulu\Bundle\AutomationBundle\Events\Events;
use Sulu\Bundle\AutomationBundle\EventSubscriber\PHPTaskEventSubscriber;
use Sulu\Bundle\AutomationBundle\EventSubscriber\TaskPermissionSubscriber;
use Sulu\Bundle\AutomationBundle\Metadata\FormMetadataLoader;
use Sulu\Bundle\AutomationBundle\RequestForPublishing\PublishAtAction;
use Sulu\Bundle\AutomationBundle\RequestForPublishing\PublishAtBypassAction;
use Sulu\Bundle\AutomationBundle\RequestForPublishing\PublishAtPreValidationChecker;
use Sulu\Bundle\AutomationBundle\RequestForPublishing\PublishAtPublisher;
use Sulu\Bundle\AutomationBundle\RequestForPublishing\PublishAtRequestDataValidator;
use Sulu\Bundle\AutomationBundle\RequestForPublishing\PublishAtResourceResolver;
use Sulu\Bundle\AutomationBundle\RequestForPublishing\PublishAtScheduler;
use Sulu\Bundle\AutomationBundle\RequestForPublishing\PublishAtTargets;
use Sulu\Bundle\AutomationBundle\RequestForPublishing\PublishAtTaskCanceller;
use Sulu\Bundle\AutomationBundle\RequestForPublishing\PublishNowAction;
use Sulu\Bundle\AutomationBundle\Security\TaskPermissionChecker;
use Sulu\Bundle\AutomationBundle\Security\TaskSecurityConditionProviderInterface;
use Sulu\Bundle\AutomationBundle\Serializer\TaskSerializerSubscriber;
use Sulu\Bundle\AutomationBundle\TaskHandler\ArticlePublishTaskHandler;
use Sulu\Bundle\AutomationBundle\TaskHandler\ArticleUnpublishTaskHandler;
use Sulu\Bundle\AutomationBundle\TaskHandler\PagePublishTaskHandler;
use Sulu\Bundle\AutomationBundle\TaskHandler\PageUnpublishTaskHandler;
use Sulu\Bundle\AutomationBundle\TaskHandler\PublishTaskUserGuard;
use Sulu\Bundle\AutomationBundle\TaskHandler\SnippetPublishTaskHandler;
use Sulu\Bundle\AutomationBundle\TaskHandler\SnippetUnpublishTaskHandler;
use Sulu\Bundle\AutomationBundle\Tasks\Manager\TaskManager;
use Sulu\Bundle\AutomationBundle\Tasks\Scheduler\TaskScheduler;
use Sulu\Content\Application\WorkflowTransitionRequest\Event\WorkflowTransitionRequestActionEvent;
use Sulu\Content\Application\WorkflowTransitionRequest\Event\WorkflowTransitionRequestCancelledEvent;
use Sulu\Content\Application\WorkflowTransitionRequest\Event\WorkflowTransitionRequestSettledEvent;
use Sulu\Content\Application\WorkflowTransitionRequest\Event\WorkflowTransitionRequestSubmittingEvent;

return static function(ContainerConfigurator $container) {
    $services = $container->services();
    $parameters = $container->parameters();

    $parameters->set('sulu_automation.events.create', Events::TASK_CREATE_EVENT);
    $parameters->set('sulu_automation.events.update', Events::TASK_UPDATE_EVENT);
    $parameters->set('sulu_automation.events.remove', Events::TASK_REMOVE_EVENT);

    $services->set('sulu_automation.task_controller', TaskController::class)
        ->public()
        ->args([
            service('fos_rest.view_handler.default'),
            service('security.token_storage'),
            service('sulu_core.doctrine_list_builder_factory'),
            service('task.handler.factory'),
            service('task.repository.task'),
            service('task.repository.task_execution'),
            service('sulu_core.doctrine_rest_helper'),
            service('sulu_automation.tasks.manager'),
            service('doctrine.orm.entity_manager'),
            service('sulu_core.list_builder.field_descriptor_factory'),
            service('sulu.repository.task'),
            service('translator'),
            service('sulu_automation.task_permission_checker'),
            service('sulu_automation.request_for_publishing.publish_at_pre_validation_checker'),
        ])
        ->tag('sulu.context', ['context' => 'admin']);

    $services->set('sulu_automation.task_permission_checker', TaskPermissionChecker::class)
        ->args([
            service('sulu_security.security_checker')->nullOnInvalid(),
            service('sulu_security.access_control_manager'),
            service('sulu_security.user_repository'),
            service('sulu_page.page_repository'),
            service('task.handler.factory'),
            tagged_iterator(TaskSecurityConditionProviderInterface::TAG),
        ]);

    $services->set('sulu_automation.task_permission_subscriber', TaskPermissionSubscriber::class)
        ->args([
            service('sulu.repository.task'),
            service('sulu_automation.task_permission_checker'),
        ])
        ->tag('kernel.event_subscriber');

    $services->set('sulu_automation.metadata.form_metadata_loader', FormMetadataLoader::class)
        ->args([
            service('translator'),
            service('task.handler.factory'),
            service('sulu_automation.task_permission_checker'),
        ])
        ->tag('sulu_admin.form_metadata_loader');

    $services->set('sulu_automation.automation_view_builder_factory', AutomationViewBuilderFactory::class)
        ->args([
            service('sulu_admin.view_builder_factory'),
        ]);

    $services->alias(AutomationViewBuilderFactoryInterface::class, 'sulu_automation.automation_view_builder_factory');

    $services->set('sulu_automation.admin', AutomationAdmin::class)
        ->args([
            service('sulu_automation.automation_view_builder_factory'),
            service('sulu_security.security_checker'),
            service('sulu_admin.metadata_group_provider'),
            service('task.handler.factory'),
            service('sulu_core.webspace.webspace_manager'),
        ])
        ->tag('sulu.admin')
        ->tag('sulu.context', ['context' => 'admin']);

    $services->set('sulu_automation.publish_at_save_toolbar_action_provider', PublishAtSaveToolbarActionProvider::class)
        ->args([service('sulu_security.security_checker')])
        ->tag('sulu_content.save_toolbar_action_provider')
        ->tag('sulu.context', ['context' => 'admin']);

    $services->set('sulu_automation.tasks.manager', TaskManager::class)
        ->public()
        ->args([
            service('sulu.repository.task'),
            service('sulu_automation.tasks.scheduler'),
            service('event_dispatcher'),
        ]);

    $services->set('sulu_automation.tasks.scheduler', TaskScheduler::class)
        ->args([
            service('task.storage.task'),
            service('task.storage.task_execution'),
            service('task.handler.factory'),
            service('task.scheduler'),
            service('security.token_storage'),
        ]);

    $services->set('sulu_automation.serializer.task', TaskSerializerSubscriber::class)
        ->args([
            service('task.handler.factory'),
            service('task.repository.task_execution'),
        ])
        ->tag('sulu.context', ['context' => 'admin'])
        ->tag('jms_serializer.event_subscriber');

    $services->set('sulu_automation.task.event_subscriber', PHPTaskEventSubscriber::class)
        ->args([
            service('request_stack'),
            service('sulu.repository.task'),
        ])
        ->tag('kernel.event_subscriber');

    $services->set('sulu_automation.publish_task_user_guard', PublishTaskUserGuard::class)
        ->args([
            service('sulu_content.workflow_transition_admin_authorizer')->nullOnInvalid(),
            service('sulu_security.user_repository'),
        ]);

    $services->set('sulu_automation.page_publish_handler', PagePublishTaskHandler::class)
        ->args([
            service('sulu_message_bus'),
            service('sulu_automation.publish_task_user_guard'),
        ])
        ->tag('task.handler');

    $services->set('sulu_automation.page_unpublish_handler', PageUnpublishTaskHandler::class)
        ->args([
            service('sulu_message_bus'),
        ])
        ->tag('task.handler');

    $services->set('sulu_automation.article_publish_handler', ArticlePublishTaskHandler::class)
        ->args([
            service('sulu_message_bus'),
            service('sulu_automation.publish_task_user_guard'),
        ])
        ->tag('task.handler');

    $services->set('sulu_automation.article_unpublish_handler', ArticleUnpublishTaskHandler::class)
        ->args([
            service('sulu_message_bus'),
        ])
        ->tag('task.handler');

    $services->set('sulu_automation.snippet_publish_handler', SnippetPublishTaskHandler::class)
        ->args([
            service('sulu_message_bus'),
            service('sulu_automation.publish_task_user_guard'),
        ])
        ->tag('task.handler');

    $services->set('sulu_automation.snippet_unpublish_handler', SnippetUnpublishTaskHandler::class)
        ->args([
            service('sulu_message_bus'),
        ])
        ->tag('task.handler');

    // The bundle does not autoconfigure, so the action and the listeners carry their tags themselves.
    $services->set('sulu_automation.request_for_publishing.targets', PublishAtTargets::class);

    $services->set('sulu_automation.request_for_publishing.publish_at_action', PublishAtAction::class)
        ->args([
            service('sulu_automation.request_for_publishing.targets'),
            service('sulu_automation.tasks.manager'),
            service('sulu.repository.task'),
            service('sulu_automation.task_permission_checker'),
            service('sulu_content.workflow_transition_request_status_resolver'),
            service('request_stack'),
            service('sulu_activity.domain_event_collector'),
            service('sulu_automation.request_for_publishing.resource_resolver'),
        ])
        ->tag('sulu_content.workflow_transition_request_action')
        ->tag('sulu.context', ['context' => 'admin']);

    $services->set('sulu_automation.request_for_publishing.publish_at_bypass_action', PublishAtBypassAction::class)
        ->args([
            service('sulu_automation.request_for_publishing.targets'),
            service('sulu_automation.tasks.manager'),
            service('sulu.repository.task'),
            service('sulu_automation.task_permission_checker'),
            service('sulu_content.workflow_transition_request_status_resolver'),
            service('request_stack'),
            service('sulu_activity.domain_event_collector'),
            service('sulu_automation.request_for_publishing.resource_resolver'),
        ])
        ->tag('sulu_content.workflow_transition_request_action')
        ->tag('sulu.context', ['context' => 'admin']);

    $services->set('sulu_automation.request_for_publishing.publish_now_action', PublishNowAction::class)
        ->args([
            service('sulu_automation.request_for_publishing.targets'),
            service('sulu_content.workflow_transition_request_status_resolver'),
            service('security.token_storage'),
            service('sulu_automation.request_for_publishing.publisher'),
        ])
        ->tag('sulu_content.workflow_transition_request_action')
        ->tag('sulu.context', ['context' => 'admin']);

    $services->set('sulu_automation.request_for_publishing.publisher', PublishAtPublisher::class)
        ->args([
            service('sulu_automation.request_for_publishing.targets'),
            service('task.handler.factory'),
        ]);

    $services->set('sulu_automation.request_for_publishing.resource_resolver', PublishAtResourceResolver::class)
        ->args([
            service('sulu_page.page_repository')->nullOnInvalid(),
            service('sulu_article.article_repository')->nullOnInvalid(),
            service('sulu_snippet.snippet_repository')->nullOnInvalid(),
        ]);

    $services->set('sulu_automation.request_for_publishing.publish_at_pre_validation_checker', PublishAtPreValidationChecker::class)
        ->args([
            service('sulu_automation.request_for_publishing.targets'),
            service('sulu_automation.request_for_publishing.resource_resolver'),
            service('sulu_content.content_metadata_inspector'),
            service('sulu_content.pre_validation_checker'),
        ]);

    $services->set('sulu_automation.request_for_publishing.request_data_validator', PublishAtRequestDataValidator::class)
        ->tag('kernel.event_listener', ['event' => WorkflowTransitionRequestSubmittingEvent::class])
        ->tag('sulu.context', ['context' => 'admin']);

    $services->set('sulu_automation.request_for_publishing.publish_at_scheduler', PublishAtScheduler::class)
        ->args([
            service('sulu_automation.request_for_publishing.publish_at_action'),
            service('security.token_storage'),
            service('sulu_automation.request_for_publishing.publisher'),
            service('doctrine.orm.entity_manager'),
        ])
        ->tag('kernel.event_listener', ['event' => WorkflowTransitionRequestActionEvent::class])
        ->tag('sulu.context', ['context' => 'admin']);

    $services->set('sulu_automation.request_for_publishing.publish_at_task_canceller', PublishAtTaskCanceller::class)
        ->args([
            service('sulu_automation.request_for_publishing.targets'),
            service('sulu.repository.task'),
            service('task.storage.task_execution'),
            service('sulu_content.workflow_transition_request_status_resolver'),
        ])
        ->tag('kernel.event_listener', ['event' => WorkflowTransitionRequestActionEvent::class])
        ->tag('kernel.event_listener', ['event' => WorkflowTransitionRequestCancelledEvent::class])
        ->tag('kernel.event_listener', ['event' => WorkflowTransitionRequestSettledEvent::class])
        ->tag('sulu.context', ['context' => 'admin']);
};
