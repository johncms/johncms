<?php

declare(strict_types=1);

namespace Johncms\Modules\Admin\Application\Controllers\Smilies;

use Johncms\Http\Session;
use Johncms\Http\View\ViewResponse;
use Johncms\NavChain;
use Johncms\Smilies\Domain\Smiley;
use Johncms\Smilies\Domain\SmileyFilesInterface;
use Johncms\Smilies\Domain\SmileyRepositoryInterface;
use Johncms\Smilies\Domain\SmileySet;
use Johncms\System\i18n\LocalizedText;

/** The categories of the smilies, in the order the editor shows them. */
final readonly class SmileySetListController
{
    public const string URL = '/admin/emoticons';

    private const int PREVIEWS = 8;

    public function __construct(
        private SmileyRepositoryInterface $smilies,
        private SmileyFilesInterface $files,
        private NavChain $navChain,
        private Session $session,
        private LocalizedText $localizedText,
    ) {
    }

    public function __invoke(): ViewResponse
    {
        $title = __('Smilies');
        $this->navChain->add($title);

        $sets = $this->smilies->getSetsWithSmilies()->values();
        $last = $sets->count() - 1;

        return new ViewResponse('@admin/smiley-sets.twig', [
            'title'           => $title,
            'page_title'      => $title,
            'sys_menu'        => ['emoticons' => true],
            'rows'            => $sets->map(fn (SmileySet $set, int $position): array => [
                'name'     => $this->localizedText->pick($set->names),
                'url'      => self::URL . '/' . $set->id,
                'active'   => $set->active,
                'staff'    => $set->staff,
                'count'    => $set->smilies->count(),
                'previews' => $this->previews($set),
                'actions'  => $this->actions($set, $position === 0, $position === $last),
            ])->all(),
            'add_url'         => self::URL . '/new',
            'catalog_url'     => '/help/smilies/',
            'success_message' => (string) $this->session->getFlash('success_message'),
        ]);
    }

    /** @return list<string> */
    private function previews(SmileySet $set): array
    {
        return array_values(
            $set->smilies
                ->filter(static fn (Smiley $smiley): bool => $smiley->active)
                ->take(self::PREVIEWS)
                ->map(fn (Smiley $smiley): string => $this->files->url($smiley->stillPath()))
                ->all()
        );
    }

    /** @return list<array<string, mixed>> */
    private function actions(SmileySet $set, bool $first, bool $last): array
    {
        $url = self::URL . '/' . $set->id;
        $actions = [$this->action('get', $url . '/edit', __('Edit'), 'pencil')];
        if (! $first) {
            $actions[] = $this->action('post', $url . '/order', __('Up'), 'chevron-up', ['direction' => 'up']);
        }
        if (! $last) {
            $actions[] = $this->action('post', $url . '/order', __('Down'), 'chevron-down', ['direction' => 'down']);
        }
        $actions[] = ['danger' => true, 'dialog' => true] + $this->action('get', $url . '/delete', __('Delete'), 'trash-2');

        return $actions;
    }

    /**
     * @param array<string, string> $fields
     * @return array<string, mixed>
     */
    private function action(string $method, string $url, string $title, string $icon, array $fields = []): array
    {
        return [
            'method' => $method,
            'url'    => $url,
            'title'  => $title,
            'icon'   => $icon,
            'fields' => $fields,
            'danger' => false,
            'dialog' => false,
        ];
    }
}
