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
use Sulu\Page\Domain\Exception\PageNotFoundException;
use Sulu\Page\Domain\Model\Page;
use Sulu\Page\Domain\Model\PageInterface;
use Sulu\Page\Domain\Repository\PageRepositoryInterface;

/**
 * A page is secured by the context of its webspace and by its own access control.
 *
 * @internal
 */
class PageTaskSecurityConditionProvider implements TaskSecurityConditionProviderInterface
{
    public function __construct(private PageRepositoryInterface $pageRepository)
    {
    }

    public function supports(string $entityClass): bool
    {
        return PageInterface::class === $entityClass;
    }

    public function createCondition(string $entityClass, string $entityId, string $locale): SecurityCondition
    {
        try {
            $securityContext = $this->pageRepository->getOneBy(['uuid' => $entityId])->getSecurityContext();
        } catch (PageNotFoundException $exception) {
            throw new \InvalidArgumentException(\sprintf('The page "%s" does not exist.', $entityId), 0, $exception);
        }

        return new SecurityCondition(
            $securityContext,
            $locale,
            Page::class,
            $entityId,
            Admin::SULU_ADMIN_SECURITY_SYSTEM,
        );
    }
}
