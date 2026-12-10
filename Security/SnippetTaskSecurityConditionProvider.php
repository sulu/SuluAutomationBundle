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
use Sulu\Snippet\Domain\Model\SnippetInterface;
use Sulu\Snippet\Infrastructure\Sulu\Admin\SnippetAdmin;

class SnippetTaskSecurityConditionProvider implements TaskSecurityConditionProviderInterface
{
    public function supports(string $entityClass): bool
    {
        return SnippetInterface::class === $entityClass;
    }

    public function createCondition(string $entityClass, string $entityId, string $locale): SecurityCondition
    {
        return new SecurityCondition(SnippetAdmin::SECURITY_CONTEXT, $locale, null, null, Admin::SULU_ADMIN_SECURITY_SYSTEM);
    }
}
