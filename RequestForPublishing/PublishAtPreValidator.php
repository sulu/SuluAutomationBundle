<?php

/*
 * This file is part of Sulu.
 *
 * (c) Sulu GmbH
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace Sulu\Bundle\AutomationBundle\RequestForPublishing;

use Sulu\Content\Application\ContentMetadataInspector\ContentMetadataInspectorInterface;
use Sulu\Content\Application\RequestWorkflow\PreValidator\PreValidationCheckerInterface;
use Sulu\Content\Domain\Exception\WorkflowTransitionRequestPreValidationFailedException;
use Sulu\Content\Domain\Model\ContentRichEntityInterface;
use Sulu\Content\Domain\Model\DimensionContentCollection;
use Sulu\Content\Domain\Model\DimensionContentInterface;

/**
 * Runs the pre-validators of the core for the publish a task is going to run. The publish of the task has no editor
 * at the screen to tell what is missing, so the check happens while the task is planned.
 *
 * @internal
 *
 * @final
 */
class PublishAtPreValidator
{
    public function __construct(
        private readonly PublishAtTargets $targets,
        private readonly PublishAtResourceResolver $resourceResolver,
        private readonly ContentMetadataInspectorInterface $contentMetadataInspector,
        private readonly PreValidationCheckerInterface $preValidationChecker,
    ) {
    }

    /**
     * Does nothing for a handler that does not publish and for content that is gone, the task fails later.
     *
     * @throws WorkflowTransitionRequestPreValidationFailedException
     */
    public function validate(string $handlerClass, string $entityId, string $locale): void
    {
        $resourceKey = $this->targets->findResourceKey($handlerClass);
        if (null === $resourceKey) {
            return;
        }

        $content = $this->resourceResolver->findContent($resourceKey, $entityId, $locale);
        if (!$content instanceof ContentRichEntityInterface) {
            return;
        }

        $this->check($content, $locale);
    }

    /**
     * @template T of DimensionContentInterface
     *
     * @param ContentRichEntityInterface<T> $content
     *
     * @throws WorkflowTransitionRequestPreValidationFailedException
     */
    private function check(ContentRichEntityInterface $content, string $locale): void
    {
        $collection = new DimensionContentCollection(
            $content->getDimensionContents(),
            ['locale' => $locale],
            $this->contentMetadataInspector->getDimensionContentClass($content::class),
        );

        $draft = $collection->getDimensionContent($collection->getDimensionAttributes());
        if (null === $draft) {
            return;
        }

        $this->preValidationChecker->check($draft, $collection);
    }
}
