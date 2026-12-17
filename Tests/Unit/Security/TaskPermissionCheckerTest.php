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

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Prophecy\Argument;
use Prophecy\PhpUnit\ProphecyTrait;
use Prophecy\Prophecy\ObjectProphecy;
use Sulu\Article\Domain\Model\ArticleInterface;
use Sulu\Article\Infrastructure\Sulu\Admin\ArticleAdmin;
use Sulu\Bundle\AutomationBundle\Exception\TaskPermissionDeniedException;
use Sulu\Bundle\AutomationBundle\Security\TaskPermissionChecker;
use Sulu\Bundle\AutomationBundle\Security\TaskSecurityConditionProviderInterface;
use Sulu\Bundle\AutomationBundle\TaskHandler\ArticlePublishTaskHandler;
use Sulu\Bundle\AutomationBundle\TaskHandler\PagePublishTaskHandler;
use Sulu\Bundle\AutomationBundle\TaskHandler\SnippetPublishTaskHandler;
use Sulu\Bundle\AutomationBundle\Tests\Handler\FirstHandler;
use Sulu\Bundle\AutomationBundle\Tests\Handler\RemoveHandler;
use Sulu\Bundle\SecurityBundle\Entity\User;
use Sulu\Component\Security\Authentication\UserRepositoryInterface;
use Sulu\Component\Security\Authorization\AccessControl\AccessControlManagerInterface;
use Sulu\Component\Security\Authorization\PermissionTypes;
use Sulu\Component\Security\Authorization\SecurityCheckerInterface;
use Sulu\Component\Security\Authorization\SecurityCondition;
use Sulu\Page\Domain\Exception\PageNotFoundException;
use Sulu\Page\Domain\Model\Page;
use Sulu\Page\Domain\Model\PageInterface;
use Sulu\Page\Domain\Repository\PageRepositoryInterface;
use Sulu\Snippet\Domain\Model\SnippetInterface;
use Sulu\Snippet\Infrastructure\Sulu\Admin\SnippetAdmin;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Task\Handler\TaskHandlerFactoryInterface;
use Task\Handler\TaskHandlerNotExistsException;

class TaskPermissionCheckerTest extends TestCase
{
    use ProphecyTrait;

    /** @var ObjectProphecy<SecurityCheckerInterface> */
    private ObjectProphecy $securityChecker;

    /** @var ObjectProphecy<AccessControlManagerInterface> */
    private ObjectProphecy $accessControlManager;

    /** @var ObjectProphecy<UserRepositoryInterface> */
    private ObjectProphecy $userRepository;

    /** @var ObjectProphecy<PageRepositoryInterface> */
    private ObjectProphecy $pageRepository;

    /** @var ObjectProphecy<TaskHandlerFactoryInterface> */
    private ObjectProphecy $taskHandlerFactory;

    private TaskPermissionChecker $checker;

    protected function setUp(): void
    {
        $this->securityChecker = $this->prophesize(SecurityCheckerInterface::class);
        $this->accessControlManager = $this->prophesize(AccessControlManagerInterface::class);
        $this->userRepository = $this->prophesize(UserRepositoryInterface::class);
        $this->pageRepository = $this->prophesize(PageRepositoryInterface::class);
        $this->taskHandlerFactory = $this->prophesize(TaskHandlerFactoryInterface::class);
        $this->taskHandlerFactory->create('publish')->willReturn(
            new PagePublishTaskHandler($this->prophesize(MessageBusInterface::class)->reveal())
        );
        $this->taskHandlerFactory->create('snippet')->willReturn(
            new SnippetPublishTaskHandler($this->prophesize(MessageBusInterface::class)->reveal())
        );
        $this->taskHandlerFactory->create('article')->willReturn(
            new ArticlePublishTaskHandler($this->prophesize(MessageBusInterface::class)->reveal())
        );
        $this->taskHandlerFactory->create('remove')->willReturn(new RemoveHandler());
        $this->taskHandlerFactory->create('plain')->willReturn(new FirstHandler());

        $this->checker = new TaskPermissionChecker(
            $this->securityChecker->reveal(),
            $this->accessControlManager->reveal(),
            $this->userRepository->reveal(),
            $this->pageRepository->reveal(),
            $this->taskHandlerFactory->reveal(),
        );
    }

    public function testCheckCurrentUserOfPageUsesWebspaceContextOfPage(): void
    {
        $page = $this->prophesize(PageInterface::class);
        $page->getSecurityContext()->willReturn('sulu.webspaces.example');
        $this->pageRepository->getOneBy(['uuid' => 'page-uuid'])->willReturn($page->reveal());

        $this->securityChecker->checkPermission(
            Argument::that(static fn (SecurityCondition $condition): bool => 'sulu.webspaces.example' === $condition->getSecurityContext()
                && 'de' === $condition->getLocale()
                && Page::class === $condition->getObjectType()
                && 'page-uuid' === $condition->getObjectId()),
            PermissionTypes::LIVE,
        )->shouldBeCalled();

        $this->checker->checkCurrentUser('publish', PageInterface::class, 'page-uuid', 'de');
    }

    public function testCheckCurrentUserOfSnippet(): void
    {
        $this->securityChecker->checkPermission(
            Argument::that(static fn (SecurityCondition $condition): bool => SnippetAdmin::SECURITY_CONTEXT === $condition->getSecurityContext()),
            PermissionTypes::LIVE,
        )->shouldBeCalled();

        $this->checker->checkCurrentUser('snippet', SnippetInterface::class, 'snippet-uuid', 'en');
    }

    public function testSecuredHandlerIsRefusedForEntityWithoutKnownContext(): void
    {
        $this->securityChecker->checkPermission(Argument::cetera())->shouldNotBeCalled();
        $this->userRepository->findUserById(5)->willReturn(new User());

        $this->assertFalse($this->checker->isCurrentUserAllowed(new RemoveHandler(), \stdClass::class, '1', 'en'));

        try {
            $this->checker->checkCurrentUser('remove', \stdClass::class, '1', 'en');
            $this->fail('Expected an exception');
        } catch (AccessDeniedException) {
            $this->addToAssertionCount(1);
        }

        $this->expectException(TaskPermissionDeniedException::class);

        $this->checker->checkUser(5, 'remove', \stdClass::class, '1', 'en');
    }

    public function testHandlerOfAnotherEntityIsRefused(): void
    {
        $this->securityChecker->checkPermission(Argument::cetera())->shouldNotBeCalled();
        $this->pageRepository->getOneBy(Argument::cetera())->shouldNotBeCalled();
        $this->userRepository->findUserById(5)->willReturn(new User());

        $publish = new PagePublishTaskHandler($this->prophesize(MessageBusInterface::class)->reveal());
        $this->assertFalse($this->checker->isCurrentUserAllowed($publish, SnippetInterface::class, 'snippet-uuid', 'en'));

        try {
            $this->checker->checkCurrentUser('publish', SnippetInterface::class, 'snippet-uuid', 'en');
            $this->fail('Expected an exception');
        } catch (AccessDeniedException) {
            $this->addToAssertionCount(1);
        }

        $this->expectException(TaskPermissionDeniedException::class);

        $this->checker->checkUser(5, 'publish', 'Spoofed\\Class', 'page-uuid', 'en');
    }

    public function testUnsecuredHandlerIgnoresDisabledUser(): void
    {
        $user = new User();
        $user->setEnabled(false);
        $this->userRepository->findUserById(5)->willReturn($user);

        $this->checker->checkUser(5, 'plain', 'Entity', '1', 'en');

        $this->addToAssertionCount(1);
    }

    public function testRemovalUsesPermissionOfHandler(): void
    {
        $this->securityChecker->checkPermission(Argument::type(SecurityCondition::class), PermissionTypes::DELETE)
            ->willThrow(new AccessDeniedException());

        $this->expectException(AccessDeniedException::class);

        $this->checker->checkCurrentUserForRemoval('remove', SnippetInterface::class, 'snippet-uuid', 'en');
    }

    public function testRemovalOfTaskOfDeletedPageIsNotChecked(): void
    {
        $this->pageRepository->getOneBy(['uuid' => 'gone'])->willThrow(new PageNotFoundException(['uuid' => 'gone']));
        $this->securityChecker->checkPermission(Argument::cetera())->shouldNotBeCalled();

        $this->checker->checkCurrentUserForRemoval('publish', PageInterface::class, 'gone', 'en');

        $this->addToAssertionCount(1);
    }

    #[DataProvider('provideBuiltInEntities')]
    public function testProviderCannotReplaceTheCheckOfPagesSnippetsAndArticles(string $handlerName, string $entityClass): void
    {
        $provider = new class implements TaskSecurityConditionProviderInterface {
            public int $supportsCalls = 0;

            public function supports(string $entityClass): bool
            {
                ++$this->supportsCalls;

                return true;
            }

            public function createCondition(string $entityClass, string $entityId, string $locale): SecurityCondition
            {
                return new SecurityCondition('sulu.custom', $locale);
            }
        };
        $checker = new TaskPermissionChecker(
            $this->securityChecker->reveal(),
            $this->accessControlManager->reveal(),
            $this->userRepository->reveal(),
            $this->pageRepository->reveal(),
            $this->taskHandlerFactory->reveal(),
            [$provider],
        );
        $page = $this->prophesize(PageInterface::class);
        $page->getSecurityContext()->willReturn('sulu.webspaces.example');
        $this->pageRepository->getOneBy(['uuid' => 'entity-id'])->willReturn($page->reveal());
        $this->securityChecker->checkPermission(Argument::cetera())->shouldBeCalled();

        $checker->checkCurrentUser($handlerName, $entityClass, 'entity-id', 'en');

        $this->assertSame(0, $provider->supportsCalls);
    }

    /**
     * @return iterable<string, array{string, class-string}>
     */
    public static function provideBuiltInEntities(): iterable
    {
        yield 'page' => ['publish', PageInterface::class];
        yield 'snippet' => ['snippet', SnippetInterface::class];
        yield 'article' => ['article', ArticleInterface::class];
    }

    public function testTheProviderThatSupportsTheEntityTypeNamesTheCondition(): void
    {
        $this->taskHandlerFactory->create('custom')->willReturn($this->createCustomHandler());
        $first = new class implements TaskSecurityConditionProviderInterface {
            public function supports(string $entityClass): bool
            {
                return 'Other\\Entity' === $entityClass;
            }

            public function createCondition(string $entityClass, string $entityId, string $locale): SecurityCondition
            {
                return new SecurityCondition('sulu.first', $locale);
            }
        };
        $second = new class implements TaskSecurityConditionProviderInterface {
            public function supports(string $entityClass): bool
            {
                return 'Custom\\Entity' === $entityClass;
            }

            public function createCondition(string $entityClass, string $entityId, string $locale): SecurityCondition
            {
                return new SecurityCondition('sulu.second', $locale);
            }
        };
        $checker = new TaskPermissionChecker(
            $this->securityChecker->reveal(),
            $this->accessControlManager->reveal(),
            $this->userRepository->reveal(),
            $this->pageRepository->reveal(),
            $this->taskHandlerFactory->reveal(),
            [$first, $second],
        );
        $this->securityChecker->checkPermission(
            Argument::that(static fn (SecurityCondition $condition): bool => 'sulu.second' === $condition->getSecurityContext()),
            PermissionTypes::LIVE,
        )->shouldBeCalled();

        $checker->checkCurrentUser('custom', 'Custom\\Entity', 'custom-id', 'en');
    }

    public function testRemovalOfTaskOfEntityThatIsGoneIsNotCheckedForAProvider(): void
    {
        $this->taskHandlerFactory->create('custom')->willReturn($this->createCustomHandler());
        $provider = new class implements TaskSecurityConditionProviderInterface {
            public int $calls = 0;

            public function supports(string $entityClass): bool
            {
                return 'Custom\\Entity' === $entityClass;
            }

            public function createCondition(string $entityClass, string $entityId, string $locale): SecurityCondition
            {
                ++$this->calls;

                throw new \InvalidArgumentException('The entity is gone.');
            }
        };
        $checker = new TaskPermissionChecker(
            $this->securityChecker->reveal(),
            $this->accessControlManager->reveal(),
            $this->userRepository->reveal(),
            $this->pageRepository->reveal(),
            $this->taskHandlerFactory->reveal(),
            [$provider],
        );
        $this->securityChecker->checkPermission(Argument::cetera())->shouldNotBeCalled();

        $checker->checkCurrentUserForRemoval('custom', 'Custom\\Entity', 'gone', 'en');

        $this->assertSame(1, $provider->calls);
    }

    public function testRemovalOfTaskWithHandlerOfAnotherEntityIsNotChecked(): void
    {
        $this->securityChecker->checkPermission(Argument::cetera())->shouldNotBeCalled();

        $this->checker->checkCurrentUserForRemoval('publish', SnippetInterface::class, 'snippet-uuid', 'en');
        $this->checker->checkCurrentUserForRemoval('remove', \stdClass::class, '1', 'en');

        $this->addToAssertionCount(1);
    }

    public function testRemovalOfTaskOfUnknownHandlerIsNotChecked(): void
    {
        $this->taskHandlerFactory->create('missing')->willThrow(new TaskHandlerNotExistsException('missing'));
        $this->securityChecker->checkPermission(Argument::cetera())->shouldNotBeCalled();

        $this->checker->checkCurrentUserForRemoval('missing', PageInterface::class, 'page-uuid', 'en');

        $this->addToAssertionCount(1);
    }

    public function testCheckUserUsesPermissionOfHandler(): void
    {
        $user = new User();
        $this->userRepository->findUserById(5)->willReturn($user);
        $this->accessControlManager->getUserPermissions(Argument::cetera())
            ->willReturn([PermissionTypes::LIVE => true, PermissionTypes::DELETE => false]);

        $this->expectException(TaskPermissionDeniedException::class);

        $this->checker->checkUser(5, 'remove', SnippetInterface::class, 'snippet-uuid', 'en');
    }

    public function testCheckCurrentUserUsesPermissionOfHandler(): void
    {
        $this->securityChecker->checkPermission(Argument::type(SecurityCondition::class), PermissionTypes::DELETE)
            ->shouldBeCalled();

        $this->checker->checkCurrentUser('remove', SnippetInterface::class, 'snippet-uuid', 'en');
    }

    public function testHandlerWithoutPermissionIsNotChecked(): void
    {
        $this->securityChecker->checkPermission(Argument::cetera())->shouldNotBeCalled();
        $this->userRepository->findUserById(5)->willReturn(new User());
        $this->accessControlManager->getUserPermissions(Argument::cetera())->shouldNotBeCalled();

        $this->checker->checkCurrentUser('plain', SnippetInterface::class, 'snippet-uuid', 'en');
        $this->checker->checkUser(5, 'plain', SnippetInterface::class, 'snippet-uuid', 'en');

        $this->addToAssertionCount(1);
    }

    public function testCurrentUserChecksAreSkippedWithoutSecurityChecker(): void
    {
        $checker = new TaskPermissionChecker(
            null,
            $this->accessControlManager->reveal(),
            $this->userRepository->reveal(),
            $this->pageRepository->reveal(),
            $this->taskHandlerFactory->reveal(),
        );

        $this->assertTrue($checker->isCurrentUserAllowed(new RemoveHandler(), SnippetInterface::class, 'snippet-uuid', 'en'));

        $checker->checkCurrentUser('remove', SnippetInterface::class, 'snippet-uuid', 'en');

        $this->addToAssertionCount(1);
    }

    public function testIsCurrentUserAllowed(): void
    {
        $this->securityChecker->hasPermission(Argument::type(SecurityCondition::class), PermissionTypes::DELETE)
            ->willReturn(false);
        $this->securityChecker->hasPermission(Argument::type(SecurityCondition::class), PermissionTypes::LIVE)
            ->willReturn(true);

        $publish = new PagePublishTaskHandler($this->prophesize(MessageBusInterface::class)->reveal());
        $page = $this->prophesize(PageInterface::class);
        $page->getSecurityContext()->willReturn('sulu.webspaces.example');
        $this->pageRepository->getOneBy(['uuid' => 'page-uuid'])->willReturn($page->reveal());

        $this->assertTrue($this->checker->isCurrentUserAllowed($publish, PageInterface::class, 'page-uuid', 'de'));
        $this->assertFalse($this->checker->isCurrentUserAllowed(new RemoveHandler(), SnippetInterface::class, 's', 'de'));
        $this->assertTrue($this->checker->isCurrentUserAllowed(new FirstHandler(), SnippetInterface::class, 's', 'de'));
    }

    public function testCheckUserGranted(): void
    {
        $user = new User();
        $this->userRepository->findUserById(5)->willReturn($user);
        $this->accessControlManager->getUserPermissions(
            Argument::that(static fn (SecurityCondition $condition): bool => ArticleAdmin::SECURITY_CONTEXT === $condition->getSecurityContext()),
            $user,
        )->willReturn([PermissionTypes::LIVE => true]);

        $this->checker->checkUser(5, 'article', ArticleInterface::class, 'article-uuid', 'en');

        $this->addToAssertionCount(1);
    }

    public function testCheckUserWithoutLivePermission(): void
    {
        $user = new User();
        $this->userRepository->findUserById(5)->willReturn($user);
        $this->accessControlManager->getUserPermissions(Argument::cetera())
            ->willReturn([PermissionTypes::EDIT => true, PermissionTypes::LIVE => false]);

        $this->expectException(TaskPermissionDeniedException::class);

        $this->checker->checkUser(5, 'snippet', SnippetInterface::class, 'snippet-uuid', 'en');
    }

    public function testCheckUserWithoutAnyPermission(): void
    {
        $user = new User();
        $this->userRepository->findUserById(5)->willReturn($user);
        $this->accessControlManager->getUserPermissions(Argument::cetera())->willReturn([]);

        $this->expectException(TaskPermissionDeniedException::class);

        $this->checker->checkUser(5, 'snippet', SnippetInterface::class, 'snippet-uuid', 'en');
    }

    public function testCheckUserDisabled(): void
    {
        $user = new User();
        $user->setEnabled(false);
        $this->userRepository->findUserById(5)->willReturn($user);
        $this->accessControlManager->getUserPermissions(Argument::cetera())->shouldNotBeCalled();

        $this->expectException(TaskPermissionDeniedException::class);

        $this->checker->checkUser(5, 'snippet', SnippetInterface::class, 'snippet-uuid', 'en');
    }

    public function testCheckUserLocked(): void
    {
        $user = new User();
        $user->setEnabled(true);
        $user->setLocked(true);
        $this->userRepository->findUserById(5)->willReturn($user);
        $this->accessControlManager->getUserPermissions(Argument::cetera())->shouldNotBeCalled();

        $this->expectException(TaskPermissionDeniedException::class);

        $this->checker->checkUser(5, 'snippet', SnippetInterface::class, 'snippet-uuid', 'en');
    }

    public function testCheckUserDeleted(): void
    {
        $this->userRepository->findUserById(5)->willReturn(null);

        $this->expectException(TaskPermissionDeniedException::class);

        $this->checker->checkUser(5, 'snippet', SnippetInterface::class, 'snippet-uuid', 'en');
    }

    public function testCheckCurrentUserOfEntityTypeOfProvider(): void
    {
        $this->taskHandlerFactory->create('custom')->willReturn($this->createCustomHandler());

        $checker = $this->createCheckerWithProvider();

        $this->securityChecker->checkPermission(
            Argument::that(static fn (SecurityCondition $condition): bool => 'sulu.custom' === $condition->getSecurityContext()
                && 'de' === $condition->getLocale()
                && 'custom-id' === $condition->getObjectId()),
            PermissionTypes::LIVE,
        )->shouldBeCalled();

        $checker->checkCurrentUser('custom', 'Custom\\Entity', 'custom-id', 'de');
    }

    public function testCheckCurrentUserOfEntityTypeWithoutProviderIsDenied(): void
    {
        $this->taskHandlerFactory->create('custom')->willReturn($this->createCustomHandler());

        $this->securityChecker->checkPermission(Argument::cetera())->shouldNotBeCalled();
        $this->expectException(AccessDeniedException::class);

        $this->checker->checkCurrentUser('custom', 'Custom\\Entity', 'custom-id', 'de');
    }

    private function createCustomHandler(): ArticlePublishTaskHandler
    {
        return new class($this->prophesize(MessageBusInterface::class)->reveal()) extends ArticlePublishTaskHandler {
            public function supports(string $entityClass): bool
            {
                return 'Custom\\Entity' === $entityClass;
            }
        };
    }

    private function createCheckerWithProvider(): TaskPermissionChecker
    {
        $provider = new class implements TaskSecurityConditionProviderInterface {
            public function supports(string $entityClass): bool
            {
                return 'Custom\\Entity' === $entityClass;
            }

            public function createCondition(string $entityClass, string $entityId, string $locale): SecurityCondition
            {
                return new SecurityCondition('sulu.custom', $locale, null, $entityId);
            }
        };

        return new TaskPermissionChecker(
            $this->securityChecker->reveal(),
            $this->accessControlManager->reveal(),
            $this->userRepository->reveal(),
            $this->pageRepository->reveal(),
            $this->taskHandlerFactory->reveal(),
            [$provider],
        );
    }
}
