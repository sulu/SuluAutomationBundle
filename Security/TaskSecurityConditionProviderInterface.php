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
 * Names the security condition a secured task handler is checked against for an entity class. When a task is scheduled
 * or run, a class no provider supports is refused.
 */
interface TaskSecurityConditionProviderInterface
{
    public const TAG = 'sulu_automation.task_security_condition_provider';

    public function supports(string $entityClass): bool;

    /**
     * @throws \InvalidArgumentException when the entity does not exist any more, so that the leftover task of a deleted
     *                                   entity can still be removed
     */
    public function createCondition(string $entityClass, string $entityId, string $locale): SecurityCondition;
}
