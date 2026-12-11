# Automating other entity types

The bundle ships task handlers for pages, snippets and articles. A secured handler is checked against the security
context of its entity type. For any other type the check refuses the task, until a provider names the context.

Implement `TaskSecurityConditionProviderInterface`. Implementations are tagged automatically. Without autoconfiguration,
tag the service with `sulu_automation.task_security_condition_provider`.

```php
use Sulu\Bundle\AutomationBundle\Security\TaskSecurityConditionProviderInterface;
use Sulu\Component\Security\Authorization\SecurityCondition;

final class ProductTaskSecurityConditionProvider implements TaskSecurityConditionProviderInterface
{
    public function supports(string $entityClass): bool
    {
        return ProductInterface::class === $entityClass;
    }

    public function createCondition(string $entityClass, string $entityId, string $locale): SecurityCondition
    {
        return new SecurityCondition(ProductAdmin::SECURITY_CONTEXT, $locale, null, null, Admin::SULU_ADMIN_SECURITY_SYSTEM);
    }
}
```

`createCondition()` throws an `\InvalidArgumentException` when the entity does not exist any more. A leftover task of a
deleted entity can then still be removed.

The handler itself implements `SecuredAutomationTaskHandlerInterface` and is tagged `task.handler`. The condition is
used when a task is scheduled, deleted and run.
