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

namespace Sulu\Bundle\AutomationBundle\Security;

use Sulu\Component\Security\Authorization\SecurityCondition;

/**
 * Names the security context of an entity type the bundle does not know itself, so that a secured task handler can be
 * checked for it. Without a provider an entity type is refused.
 */
interface TaskSecurityConditionProviderInterface
{
    public const TAG = 'sulu_automation.task_security_condition_provider';

    public function supports(string $entityClass): bool;

    public function createCondition(string $entityClass, string $entityId, string $locale): SecurityCondition;
}
