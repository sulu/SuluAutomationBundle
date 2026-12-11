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

use Sulu\Bundle\AdminBundle\Admin\Admin;
use Sulu\Component\Security\Authorization\SecurityCondition;

/**
 * An entity type that is secured by one security context for all its objects, like snippets and articles.
 *
 * @internal
 */
class GlobalContextTaskSecurityConditionProvider implements TaskSecurityConditionProviderInterface
{
    public function __construct(
        private readonly string $entityInterface,
        private readonly string $securityContext,
    ) {
    }

    public function supports(string $entityClass): bool
    {
        return $this->entityInterface === $entityClass;
    }

    public function createCondition(string $entityClass, string $entityId, string $locale): SecurityCondition
    {
        return new SecurityCondition($this->securityContext, $locale, null, null, Admin::SULU_ADMIN_SECURITY_SYSTEM);
    }
}
