<?php

declare(strict_types=1);

namespace Johncms\Modules\Library\Application\Articles;

use Johncms\Modules\Library\Application\Sections\LibrarySectionTree;
use Johncms\Modules\Library\Domain\Models\LibraryText;
use Johncms\Modules\Library\Domain\Storage\ArticleCoversInterface;
use Johncms\Utils\DateFormatterInterface;

/**
 * The rows of the list of the articles in the panel, each with the menu of what can be done with
 * it, and an article waiting for a moderator with a button to publish it at once.
 */
final readonly class ArticleListRows
{
    public function __construct(
        private ArticleCoversInterface $covers,
        private DateFormatterInterface $dateFormatter,
    ) {
    }

    /**
     * @param iterable<LibraryText> $articles
     * @param string                $backUrl  The list as it is, where an action leads back.
     * @return list<array<string, mixed>>
     */
    public function map(iterable $articles, LibrarySectionTree $tree, string $backUrl): array
    {
        $rows = [];
        foreach ($articles as $article) {
            $rows[] = $this->row($article, $tree, $backUrl);
        }

        return $rows;
    }

    /** @return array<string, mixed> */
    private function row(LibraryText $article, LibrarySectionTree $tree, string $backUrl): array
    {
        $id = (int) $article->getKey();
        $sectionId = (int) $article->getAttribute('cat_id');
        $awaiting = $article->isAwaiting();
        $baseUrl = ArticleListControls::ARTICLES_PATH . '/' . $id;
        $publish = $this->action('post', $baseUrl . '/publish', __('Publish'), 'check', fields: ['back' => $backUrl]);
        $dialogQuery = '?' . http_build_query(['back' => $backUrl]);
        $editUrl = ArticleListControls::editUrl($id, $backUrl);
        $cover = $this->covers->pageCoverUrl($id);
        $authorId = (int) $article->getAttribute('uploader_id');

        $actions = [
            $this->action('get', $editUrl, __('Edit'), 'pencil'),
            $this->action('get', (string) $article->getAttribute('url'), d__('admin', 'Open on the site'), 'external-link'),
        ];
        // An article of the queue has a button of its own to publish it; hiding declines it.
        $actions[] = $article->isHidden()
            ? $publish
            : $this->action('post', $baseUrl . '/unpublish', $awaiting ? __('Hide') : __('Unpublish'), 'eye-off', fields: ['back' => $backUrl]);
        if ($cover !== '') {
            $actions[] = $this->action('get', $baseUrl . '/cover/delete' . $dialogQuery, __('Delete Cover Image'), 'image', danger: true, dialog: true);
        }
        $actions[] = $this->action('get', $baseUrl . '/delete' . $dialogQuery, __('Delete'), 'trash-2', danger: true, dialog: true);

        return [
            'id'          => $id,
            'title'       => (string) $article->getAttribute('name'),
            'edit_url'    => $editUrl,
            'cover'       => $cover,
            'section'     => $tree->has($sectionId) ? $tree->pathName($sectionId) : '',
            'section_url' => ArticleListControls::PATH . '?section=' . $sectionId,
            'author'      => (string) $article->getAttribute('uploader'),
            'author_id'   => $authorId > 0 ? $authorId : null,
            'views'       => (int) $article->getAttribute('count_views'),
            'date'        => $this->dateFormatter->format((int) $article->getAttribute('time')),
            'awaiting'    => $awaiting,
            'hidden'      => $article->isHidden(),
            'publish'     => $awaiting ? $publish : null,
            'actions'     => $actions,
        ];
    }

    /**
     * @param array<string, string> $fields
     * @return array<string, mixed>
     */
    private function action(string $method, string $url, string $title, string $icon, bool $danger = false, bool $dialog = false, array $fields = []): array
    {
        return [
            'method' => $method,
            'url'    => $url,
            'title'  => $title,
            'icon'   => $icon,
            'danger' => $danger,
            'dialog' => $dialog,
            'fields' => $fields,
        ];
    }
}
