<?php

declare(strict_types=1);

namespace Johncms\View\SiteIcon;

use Johncms\View\Asset\AssetResolver;

/**
 * The web app manifest: how the site is called and what it looks like on the home screen.
 *
 * The theme carries the base of it — the colors, the display mode, the default icons — in
 * assets/site.webmanifest. The name and the icons set by the administrator are put over it.
 */
final readonly class SiteManifest
{
    private const string THEME_MANIFEST = 'site.webmanifest';

    public function __construct(private AssetResolver $assets)
    {
    }

    /** @return array<string, mixed> */
    public function build(): array
    {
        $manifest = $this->themeManifest();

        $name = trim((string) config('johncms.copyright', ''));
        if ($name !== '') {
            $manifest['name'] = $name;
            $manifest['short_name'] = trim((string) config('johncms.site_short_name', '')) ?: $name;
        }

        $icons = $this->siteIcons();
        if ($icons !== []) {
            $manifest['icons'] = $icons;
        }

        return $manifest;
    }

    /**
     * The addresses in the file are relative to it, while the manifest is served from the root.
     *
     * @return array<string, mixed>
     */
    private function themeManifest(): array
    {
        $file = $this->assets->path(self::THEME_MANIFEST);
        $manifest = $file === null ? null : json_decode((string) file_get_contents($file), true);
        if (! is_array($manifest)) {
            return ['id' => '/', 'start_url' => '/', 'scope' => '/', 'display' => 'standalone'];
        }

        $directory = dirname($this->assets->url(self::THEME_MANIFEST)) . '/';
        foreach ($manifest['icons'] ?? [] as $index => $icon) {
            if (isset($icon['src']) && preg_match('#^(?:/|[a-z][a-z0-9+.-]*:)#i', $icon['src']) !== 1) {
                $manifest['icons'][$index]['src'] = $directory . $icon['src'];
            }
        }

        return $manifest;
    }

    /** @return list<array{src: string, sizes: string, type: string, purpose: string}> */
    private function siteIcons(): array
    {
        $urls = (array) config('johncms.site_icon.urls', []);
        $icons = [];

        foreach (SiteIconFile::cases() as $file) {
            $purpose = $file->manifestPurpose();
            if ($purpose !== null && ($urls[$file->value] ?? '') !== '') {
                $icons[] = [
                    'src'     => $urls[$file->value],
                    'sizes'   => $file->side() . 'x' . $file->side(),
                    'type'    => 'image/png',
                    'purpose' => $purpose,
                ];
            }
        }

        return $icons;
    }
}
