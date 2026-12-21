<?php

declare(strict_types=1);

namespace Johncms\Modules\Library\Application\Articles;

use Johncms\Modules\Library\Application\Exceptions\ArticleTextFileException;

/** The text of an article sent as a .txt file. */
final readonly class ArticleTextFile
{
    /**
     * The lines of the file as paragraphs, read as UTF-8 or Windows-1251.
     *
     * @param string $path Empty when the file did not arrive whole.
     * @param string $name The name it had on the computer of the sender.
     * @throws ArticleTextFileException
     */
    public function read(string $path, string $name): string
    {
        if (mb_strtolower(pathinfo($name, PATHINFO_EXTENSION)) !== 'txt') {
            throw new ArticleTextFileException(__('Invalid file format allowed * .txt'));
        }

        $content = $path !== '' ? (string) file_get_contents($path) : '';
        if (! mb_check_encoding($content, 'UTF-8')) {
            $converted = mb_check_encoding($content, 'windows-1251') ? @iconv('windows-1251', 'UTF-8', $content) : false;
            if ($converted === false) {
                throw new ArticleTextFileException(__('The file is invalid encoding, preferably UTF-8'));
            }
            $content = $converted;
        }

        $paragraphs = [];
        foreach (preg_split('/\R/u', trim($content)) ?: [] as $line) {
            $line = trim($line);
            if ($line !== '') {
                $paragraphs[] = '<p>' . htmlspecialchars($line, ENT_QUOTES, 'UTF-8') . '</p>';
            }
        }

        return $paragraphs !== [] ? implode('', $paragraphs) : throw new ArticleTextFileException(__('You have not entered text'));
    }
}
