<?php

/*
 * This file is part of Sulu.
 *
 * (c) Sulu GmbH
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace Sulu\Bundle\AutomationBundle\Tests\Unit\RequestForPublishing;

use PHPUnit\Framework\TestCase;
use Prophecy\Argument;
use Prophecy\PhpUnit\ProphecyTrait;
use Prophecy\Prophecy\ObjectProphecy;
use Sulu\Bundle\AutomationBundle\RequestForPublishing\PublishAtPreValidationChecker;
use Sulu\Bundle\AutomationBundle\RequestForPublishing\PublishAtResourceResolver;
use Sulu\Bundle\AutomationBundle\RequestForPublishing\PublishAtTargets;
use Sulu\Bundle\AutomationBundle\TaskHandler\PagePublishTaskHandler;
use Sulu\Content\Application\ContentMetadataInspector\ContentMetadataInspectorInterface;
use Sulu\Content\Application\RequestWorkflow\PreValidator\PreValidationCheckerInterface;
use Sulu\Content\Domain\Exception\WorkflowTransitionRequestPreValidationFailedException;
use Sulu\Content\Domain\Model\DimensionContentCollectionInterface;
use Sulu\Content\Domain\Model\DimensionContentInterface;
use Sulu\Page\Domain\Model\Page;
use Sulu\Page\Domain\Model\PageDimensionContent;

class PublishAtPreValidationCheckerTest extends TestCase
{
    use ProphecyTrait;

    /** @var ObjectProphecy<PublishAtResourceResolver> */
    private ObjectProphecy $resolver;

    /** @var ObjectProphecy<PreValidationCheckerInterface> */
    private ObjectProphecy $checker;

    private PublishAtPreValidationChecker $publishAtPreValidationChecker;

    protected function setUp(): void
    {
        $this->resolver = $this->prophesize(PublishAtResourceResolver::class);
        $this->checker = $this->prophesize(PreValidationCheckerInterface::class);

        $inspector = $this->prophesize(ContentMetadataInspectorInterface::class);
        $inspector->getDimensionContentClass(Page::class)->willReturn(PageDimensionContent::class);

        $this->publishAtPreValidationChecker = new PublishAtPreValidationChecker(
            new PublishAtTargets(),
            $this->resolver->reveal(),
            $inspector->reveal(),
            $this->checker->reveal(),
        );
    }

    public function testChecksTheDraftOfTheContentForThePublishOfAPage(): void
    {
        $page = new Page('page-uuid');
        $draft = new PageDimensionContent($page);
        $draft->setLocale('en');
        $draft->setStage(DimensionContentInterface::STAGE_DRAFT);
        $page->addDimensionContent($draft);
        $this->resolver->findContent('pages', 'page-uuid', 'en')->willReturn($page);

        $this->checker->check(
            Argument::that(static fn ($dimensionContent) => $dimensionContent === $draft),
            Argument::type(DimensionContentCollectionInterface::class),
        )->shouldBeCalledTimes(1);

        $this->publishAtPreValidationChecker->validate(PagePublishTaskHandler::class, 'page-uuid', 'en');
    }

    public function testLetsTheRefusalOfTheChecksThrough(): void
    {
        $page = new Page('page-uuid');
        $draft = new PageDimensionContent($page);
        $draft->setLocale('en');
        $draft->setStage(DimensionContentInterface::STAGE_DRAFT);
        $page->addDimensionContent($draft);
        $this->resolver->findContent('pages', 'page-uuid', 'en')->willReturn($page);
        $this->checker->check(Argument::any(), Argument::any())->willThrow(new WorkflowTransitionRequestPreValidationFailedException([
            ['key' => 'seo_required', 'passed' => false, 'messages' => []],
        ]));

        $this->expectException(WorkflowTransitionRequestPreValidationFailedException::class);

        $this->publishAtPreValidationChecker->validate(PagePublishTaskHandler::class, 'page-uuid', 'en');
    }

    public function testChecksNothingForAHandlerThatDoesNotPublish(): void
    {
        $this->resolver->findContent(Argument::cetera())->shouldNotBeCalled();
        $this->checker->check(Argument::cetera())->shouldNotBeCalled();

        $this->publishAtPreValidationChecker->validate('Other\\Handler', 'page-uuid', 'en');
    }

    public function testChecksNothingForContentThatIsGone(): void
    {
        $this->resolver->findContent('pages', 'gone', 'en')->willReturn(null);
        $this->checker->check(Argument::cetera())->shouldNotBeCalled();

        $this->publishAtPreValidationChecker->validate(PagePublishTaskHandler::class, 'gone', 'en');
    }

    public function testChecksNothingForContentWithoutADraftOfTheLocale(): void
    {
        $this->resolver->findContent('pages', 'page-uuid', 'de')->willReturn(new Page('page-uuid'));
        $this->checker->check(Argument::cetera())->shouldNotBeCalled();

        $this->publishAtPreValidationChecker->validate(PagePublishTaskHandler::class, 'page-uuid', 'de');
    }
}
