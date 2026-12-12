<?php

declare(strict_types=1);

namespace Johncms\Sitemap;

/**
 * Keeps the Sitemap line of public/robots.txt pointing at the index. The file belongs to the
 * administrator and is not in git: a missing one is created from the default rules of
 * config/robots.txt.dist, an existing one keeps every rule as it was written.
 */
final class RobotsTxtUpdater
{
    public function __construct(
        private string $publicPath = PUBLIC_PATH,
        private string $defaultsPath = CONFIG_PATH . 'robots.txt.dist',
    ) {
    }

    public function update(string $homeUrl): void
    {
        $robotsPath = $this->publicPath . 'robots.txt';
        $sitemapLine = 'Sitemap: ' . $homeUrl . '/sitemap.xml';

        $sourcePath = is_file($robotsPath) ? $robotsPath : $this->defaultsPath;
        $lines = [];
        if (is_file($sourcePath)) {
            $content = file_get_contents($sourcePath);
            if ($content !== false) {
                $lines = preg_split('/\r\n|\r|\n/', $content) ?: [];
            }
        }

        $result = [];
        foreach ($lines as $line) {
            if ($line === null) {
                continue;
            }

            if (stripos(trim($line), 'Sitemap:') === 0) {
                continue;
            }

            $result[] = rtrim($line, "\r\n");
        }

        while ($result !== [] && trim((string) end($result)) === '') {
            array_pop($result);
        }

        $result[] = $sitemapLine;

        $payload = implode(PHP_EOL, $result) . PHP_EOL;
        $this->atomicWrite($robotsPath, $payload);
    }

    private function atomicWrite(string $path, string $content): void
    {
        $tempPath = $path . '.tmp';
        if (file_put_contents($tempPath, $content, LOCK_EX) === false) {
            throw new \RuntimeException('Failed to write temporary file: ' . $tempPath);
        }

        if (! rename($tempPath, $path)) {
            @unlink($tempPath);
            throw new \RuntimeException('Failed to move temporary file into place: ' . $path);
        }
    }
}
