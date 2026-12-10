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

namespace Sulu\Bundle\AutomationBundle\Tests\Unit\Security;

use PHPUnit\Framework\TestCase;
use Sulu\Article\Domain\Model\ArticleInterface;
use Sulu\Article\Infrastructure\Sulu\Admin\ArticleAdmin;
use Sulu\Bundle\AdminBundle\Admin\Admin;
use Sulu\Bundle\AutomationBundle\Security\ArticleTaskSecurityConditionProvider;
use Sulu\Snippet\Domain\Model\SnippetInterface;

class ArticleTaskSecurityConditionProviderTest extends TestCase
{
    public function testSupportsOnlyArticles(): void
    {
        $provider = new ArticleTaskSecurityConditionProvider();

        $this->assertTrue($provider->supports(ArticleInterface::class));
        $this->assertFalse($provider->supports(SnippetInterface::class));
    }

    public function testCreateConditionUsesGlobalContext(): void
    {
        $condition = (new ArticleTaskSecurityConditionProvider())->createCondition(ArticleInterface::class, 'article-uuid', 'en');

        $this->assertSame(ArticleAdmin::SECURITY_CONTEXT, $condition->getSecurityContext());
        $this->assertSame('en', $condition->getLocale());
        $this->assertNull($condition->getObjectType());
        $this->assertNull($condition->getObjectId());
        $this->assertSame(Admin::SULU_ADMIN_SECURITY_SYSTEM, $condition->getSystem());
    }
}
