<?php

declare(strict_types=1);

namespace Johncms\Modules\Help\Application\Controllers\Admin;

use Johncms\Http\Session;
use Johncms\Http\View\ViewResponse;
use Johncms\Modules\Help\Application\UseCases\GetAvatarsUseCase;
use Johncms\Modules\Help\Domain\Models\AvatarSet;
use Johncms\Modules\Help\Domain\Repository\AvatarCatalogRepositoryInterface;
use Johncms\NavChain;
use Johncms\System\i18n\LocalizedText;

final readonly class AvatarSetListController
{
    public const string URL = '/admin/avatars';

    public function __construct(
        private AvatarCatalogRepositoryInterface $catalog,
        private GetAvatarsUseCase $avatars,
        private NavChain $navChain,
        private Session $session,
        private LocalizedText $localizedText,
    ) {
    }

    public function __invoke(): ViewResponse
    {
        $title = __('Avatars');
        $this->navChain->add($title);

        $sets = $this->catalog->getSets()->values();
        $last = $sets->count() - 1;

        return new ViewResponse('@help/admin/avatar-sets.twig', [
            'title'           => $title,
            'page_title'      => $title,
            'sys_menu'        => ['avatars' => true],
            'rows'            => $sets->map(fn (AvatarSet $set, int $position): array => [
                'name'     => $this->localizedText->pick($set->names),
                'url'      => self::URL . '/' . $set->id,
                'active'   => $set->active,
                'count'    => (int) $set->avatars_count,
                'previews' => $this->avatars->previews($set->id),
                'actions'  => $this->actions($set, $position === 0, $position === $last),
            ])->all(),
            'add_url'         => self::URL . '/new',
            'catalog_url'     => '/help/avatars/',
            'success_message' => (string) $this->session->getFlash('success_message'),
        ]);
    }

    /** @return list<array<string, mixed>> */
    private function actions(AvatarSet $set, bool $first, bool $last): array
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
