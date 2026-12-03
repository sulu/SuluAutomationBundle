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

use Sulu\Article\Domain\Model\ArticleDimensionContent;
use Sulu\Article\Domain\Model\ArticleInterface;
use Sulu\Article\Domain\Repository\ArticleRepositoryInterface;
use Sulu\Article\Infrastructure\Sulu\Admin\ArticleAdmin;
use Sulu\Content\Domain\Model\DimensionContentCollection;
use Sulu\Content\Domain\Model\DimensionContentInterface;
use Sulu\Content\Infrastructure\Doctrine\DimensionContentQueryEnhancer;
use Sulu\Page\Domain\Model\PageDimensionContent;
use Sulu\Page\Domain\Model\PageInterface;
use Sulu\Page\Domain\Repository\PageRepositoryInterface;
use Sulu\Page\Infrastructure\Sulu\Admin\PageAdmin;
use Sulu\Snippet\Domain\Model\SnippetDimensionContent;
use Sulu\Snippet\Domain\Model\SnippetInterface;
use Sulu\Snippet\Domain\Repository\SnippetRepositoryInterface;
use Sulu\Snippet\Infrastructure\Sulu\Admin\SnippetAdmin;

/**
 * Reads title, webspace and security context of the content for the activity log, like the core's request events.
 * The repository of a bundle that is not installed is null, and its content resolves to nothing.
 *
 * @internal
 *
 * @final
 */
class PublishAtResourceResolver
{
    public function __construct(
        private readonly ?PageRepositoryInterface $pageRepository = null,
        private readonly ?ArticleRepositoryInterface $articleRepository = null,
        private readonly ?SnippetRepositoryInterface $snippetRepository = null,
    ) {
    }

    /**
     * Loads the content with its draft and live dimensions, or null when it does not exist or its bundle is not installed.
     *
     * @return object|null a page, article or snippet
     */
    public function findContent(string $resourceKey, string $resourceId, string $locale): ?object
    {
        $filters = ['uuid' => $resourceId];
        $dimensionAttributes = [
            'locale' => [$locale],
            'stage' => [DimensionContentInterface::STAGE_DRAFT, DimensionContentInterface::STAGE_LIVE],
        ];
        $selects = ['selects' => [DimensionContentQueryEnhancer::GROUP_SELECT_CONTENT_ADMIN => true], 'dimensionAttributes' => $dimensionAttributes];

        if ('pages' === $resourceKey) {
            return $this->pageRepository?->findOneBy($filters, [PageRepositoryInterface::SELECT_PAGE_CONTENT => $selects]);
        }

        if ('articles' === $resourceKey) {
            return $this->articleRepository?->findOneBy($filters, [ArticleRepositoryInterface::SELECT_ARTICLE_CONTENT => $selects]);
        }

        if ('snippets' === $resourceKey) {
            return $this->snippetRepository?->findOneBy($filters, [SnippetRepositoryInterface::SELECT_SNIPPET_CONTENT => [
                'selects' => $selects['selects'],
                'dimensionAttributes' => ['locale' => $locale] + $dimensionAttributes,
            ]]);
        }

        return null;
    }

    /**
     * @return array{title: string|null, webspaceKey: string|null, securityContext: string|null}
     */
    public function resolve(string $resourceKey, string $resourceId, string $locale): array
    {
        $none = ['title' => null, 'webspaceKey' => null, 'securityContext' => null];
        $content = $this->findContent($resourceKey, $resourceId, $locale);

        if ($content instanceof PageInterface) {
            $collection = new DimensionContentCollection($content->getDimensionContents(), [], PageDimensionContent::class);

            return [
                'title' => $collection->getDimensionContent(['locale' => $locale])?->getTitle(),
                'webspaceKey' => $content->getWebspaceKey(),
                'securityContext' => PageAdmin::getPageSecurityContext($content->getWebspaceKey()),
            ];
        }

        if ($content instanceof ArticleInterface) {
            $collection = new DimensionContentCollection($content->getDimensionContents(), [], ArticleDimensionContent::class);

            return [
                'title' => $collection->getDimensionContent(['locale' => $locale])?->getTitle(),
                'webspaceKey' => null,
                'securityContext' => ArticleAdmin::SECURITY_CONTEXT,
            ];
        }

        if ($content instanceof SnippetInterface) {
            $collection = new DimensionContentCollection($content->getDimensionContents(), [], SnippetDimensionContent::class);

            return [
                'title' => $collection->getDimensionContent(['locale' => $locale])?->getTitle(),
                'webspaceKey' => null,
                'securityContext' => SnippetAdmin::SECURITY_CONTEXT,
            ];
        }

        return $none;
    }
}
