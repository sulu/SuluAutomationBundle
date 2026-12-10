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

use Sulu\Article\Domain\Model\ArticleInterface;
use Sulu\Article\Infrastructure\Sulu\Admin\ArticleAdmin;
use Sulu\Bundle\AdminBundle\Admin\Admin;
use Sulu\Component\Security\Authorization\SecurityCondition;

class ArticleTaskSecurityConditionProvider implements TaskSecurityConditionProviderInterface
{
    public function supports(string $entityClass): bool
    {
        return ArticleInterface::class === $entityClass;
    }

    public function createCondition(string $entityClass, string $entityId, string $locale): SecurityCondition
    {
        return new SecurityCondition(ArticleAdmin::SECURITY_CONTEXT, $locale, null, null, Admin::SULU_ADMIN_SECURITY_SYSTEM);
    }
}
