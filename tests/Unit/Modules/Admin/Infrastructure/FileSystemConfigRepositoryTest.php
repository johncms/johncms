<?php

declare(strict_types=1);

namespace Tests\Unit\Modules\Admin\Infrastructure;

use Johncms\Config\ConfigRepository;
use Johncms\Modules\Admin\Infrastructure\Config\FileSystemConfigRepository;
use PHPUnit\Framework\TestCase;

final class FileSystemConfigRepositoryTest extends TestCase
{
    /** @var array<string, mixed> */
    private array $config;

    private string $directory;

    protected function setUp(): void
    {
        $this->config = ConfigRepository::all();
        $this->directory = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'johncms-config-' . bin2hex(random_bytes(6)) . DIRECTORY_SEPARATOR;
        mkdir($this->directory . 'autoload', 0777, true);
    }

    protected function tearDown(): void
    {
        ConfigRepository::init($this->config);
        @unlink($this->directory . 'autoload/system.local.php');
        rmdir($this->directory . 'autoload');
        rmdir($this->directory);
    }

    /** The settings form saves the fields, the logo and the icon one after another. */
    public function testASecondSaveOfTheRequestKeepsWhatTheFirstOneWrote(): void
    {
        ConfigRepository::init(['johncms' => ['copyright' => 'Old', 'site_logo' => ''], 'mail' => ['kept' => true]]);
        $repository = new FileSystemConfigRepository($this->directory, $this->directory);

        $repository->saveJohncms(['copyright' => 'New'] + $repository->getJohncms());
        $repository->saveJohncms(['site_logo' => 'site/logo-1.png'] + $repository->getJohncms());

        $written = require $this->directory . 'autoload/system.local.php';
        self::assertEquals(['johncms' => ['copyright' => 'New', 'site_logo' => 'site/logo-1.png']], $written);
        self::assertTrue(ConfigRepository::get('mail.kept'));
    }
}
