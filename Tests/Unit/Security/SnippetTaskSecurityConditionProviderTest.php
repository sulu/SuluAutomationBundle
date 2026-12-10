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
use Sulu\Bundle\AdminBundle\Admin\Admin;
use Sulu\Bundle\AutomationBundle\Security\SnippetTaskSecurityConditionProvider;
use Sulu\Snippet\Domain\Model\SnippetInterface;
use Sulu\Snippet\Infrastructure\Sulu\Admin\SnippetAdmin;

class SnippetTaskSecurityConditionProviderTest extends TestCase
{
    public function testSupportsOnlySnippets(): void
    {
        $provider = new SnippetTaskSecurityConditionProvider();

        $this->assertTrue($provider->supports(SnippetInterface::class));
        $this->assertFalse($provider->supports(ArticleInterface::class));
    }

    public function testCreateConditionUsesGlobalContext(): void
    {
        $condition = (new SnippetTaskSecurityConditionProvider())->createCondition(SnippetInterface::class, 'snippet-uuid', 'en');

        $this->assertSame(SnippetAdmin::SECURITY_CONTEXT, $condition->getSecurityContext());
        $this->assertSame('en', $condition->getLocale());
        $this->assertNull($condition->getObjectType());
        $this->assertNull($condition->getObjectId());
        $this->assertSame(Admin::SULU_ADMIN_SECURITY_SYSTEM, $condition->getSystem());
    }
}
