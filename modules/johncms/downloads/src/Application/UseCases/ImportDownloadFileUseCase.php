<?php

declare(strict_types=1);

namespace Johncms\Modules\Downloads\Application\UseCases;

use Johncms\Auth\CurrentUser;
use Johncms\Image\ImageProcessingException;
use Johncms\Image\ImageProcessorInterface;
use Johncms\Modules\Downloads\Application\DTO\ImportFileDTO;
use Johncms\Modules\Downloads\Application\Exceptions\ImportFileException;
use Johncms\Modules\Downloads\Application\Services\CategoryUploadRules;
use Johncms\Modules\Downloads\Domain\Models\DownloadCategory;
use Johncms\Modules\Downloads\Domain\Models\DownloadFile;

/**
 * Fetches a file by its link into the folder of a category and publishes it at once. Only a public
 * http(s) address is fetched, so the import cannot be turned on the server itself or its network.
 * A category that takes the uploads of the members accepts its own extensions, any other the
 * extensions a category may allow.
 */
final readonly class ImportDownloadFileUseCase
{
    private const int SCREENSHOT_WIDTH = 1920;
    private const int SCREENSHOT_HEIGHT = 1080;

    public function __construct(
        private CurrentUser $currentUser,
        private ImageProcessorInterface $imageProcessor,
        private RecountCategoriesUseCase $recount,
    ) {
    }

    /**
     * @return list<string> The extensions the category accepts.
     */
    public function allowedExtensions(DownloadCategory $category): array
    {
        return $category->field ? explode(', ', $category->text) : CategoryUploadRules::EXTENSIONS;
    }

    /**
     * @return string|null Why the screenshot was not attached; null when it was or there was none.
     * @throws ImportFileException
     */
    public function execute(DownloadCategory $category, ImportFileDTO $form): ?string
    {
        $url = trim($form->url);
        $this->checkAddress($url);

        $filename = basename((string) parse_url($url, PHP_URL_PATH));
        $extension = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
        if (trim($form->filename) !== '') {
            $filename = strtolower(trim($form->filename) . '.' . $extension);
        }
        $title = trim($form->title) !== '' ? trim($form->title) : $filename;
        $linkText = mb_substr(trim($form->linkText), 0, 200);

        $errors = [];
        if ($linkText === '') {
            $errors[] = __('The required fields are not filled');
        }
        $allowed = $this->allowedExtensions($category);
        if (! in_array($extension, $allowed, true)) {
            $errors[] = __('You can write only the following extensions') . ': ' . CategoryUploadRules::format($allowed);
        }
        if (strlen($filename) > 100) {
            $errors[] = __('The file name length must not exceed 100 characters');
        }
        if (preg_match('/[^\da-zA-Z_\-.]+/', $filename)) {
            $errors[] = __('The file name contains invalid characters');
        }
        if ($errors !== []) {
            throw new ImportFileException($errors);
        }

        if (file_exists($category->dir . '/' . $filename)) {
            $filename = time() . $filename;
        }
        if (! @copy($url, $category->dir . '/' . $filename)) {
            throw new ImportFileException([__('File not attached')]);
        }

        $file = DownloadFile::query()->create([
            'refid'    => $category->id,
            'dir'      => $category->dir,
            'time'     => time(),
            'name'     => $filename,
            'text'     => $linkText,
            'rus_name' => mb_substr($title, 0, 200),
            'type'     => 2,
            'user_id'  => $this->currentUser->id(),
            'about'    => trim($form->description),
            'desc'     => '',
        ]);

        $this->recount->incrementCategoryAndParents($category->id);

        return $form->screenshotPath !== null ? $this->attachScreenshot($file, $form->screenshotPath) : null;
    }

    /**
     * @throws ImportFileException
     */
    private function checkAddress(string $url): void
    {
        $scheme = parse_url($url, PHP_URL_SCHEME);

        if ($url === '' || filter_var($url, FILTER_VALIDATE_URL) === false || ! in_array($scheme, ['http', 'https'], true)) {
            throw new ImportFileException([__('Invalid Link')]);
        }

        $host = gethostbyname((string) parse_url($url, PHP_URL_HOST));
        if (filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false) {
            throw new ImportFileException([__('Invalid Link')]);
        }
    }

    private function attachScreenshot(DownloadFile $file, string $path): ?string
    {
        $directory = \UPLOAD_PATH . 'downloads' . \DS . 'screen' . \DS . $file->id;
        if (! is_dir($directory) && ! mkdir($directory, 0777, true)) {
            return __('File not attached');
        }

        try {
            $this->imageProcessor->saveScaledDown($path, $directory . '/' . $file->id . '.png', self::SCREENSHOT_WIDTH, self::SCREENSHOT_HEIGHT);
        } catch (ImageProcessingException $e) {
            return $e->getMessage();
        }

        return null;
    }
}
