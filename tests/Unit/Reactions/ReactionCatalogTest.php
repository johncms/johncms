<?php

declare(strict_types=1);

namespace Tests\Unit\Reactions;

use Johncms\Config\ConfigRepository;
use Johncms\Modules\Admin\Application\DTO\ReactionSettingsDTO;
use Johncms\Modules\Admin\Application\UseCases\UpdateReactionSettingsUseCase;
use Johncms\Modules\Admin\Domain\Repository\SystemConfigRepositoryInterface;
use Johncms\Reactions\ReactionCatalog;
use Johncms\Reactions\ReactionDTO;
use Johncms\Reactions\ReactionSettings;
use Johncms\Smilies\SmileyFolders;
use Johncms\Smilies\SmiliesMap;
use PHPUnit\Framework\TestCase;

/**
 * The reactions are the smilies the settings allow, in their order, as long as their pictures
 * exist; the panel keeps only the smilies a member could put.
 */
final class ReactionCatalogTest extends TestCase
{
    private string $base;
    private array $config;

    protected function setUp(): void
    {
        $this->config = ConfigRepository::all();
        $this->base = sys_get_temp_dir() . '/reaction-catalog-' . bin2hex(random_bytes(4));
        foreach (['simply', 'admin', 'user/emotions'] as $folder) {
            mkdir($this->base . '/emoticons/' . $folder, 0777, true);
        }
        mkdir($this->base . '/cache');

        foreach (['simply/D.gif', 'admin/ban.png', 'user/emotions/lol.gif', 'user/emotions/ura.gif'] as $file) {
            touch($this->base . '/emoticons/' . $file);
        }
    }

    protected function tearDown(): void
    {
        ConfigRepository::init($this->config);
        exec('rm -rf ' . escapeshellarg($this->base));
    }

    public function testTheReactionsComeInTheOrderOfTheSettingsAndOnlyWithAPicture(): void
    {
        ConfigRepository::init(['johncms' => ['reactions' => ['allowed' => [':ura:', ':missing:', ':D', ':ban:', ':ura:']]]]);

        $reactions = $this->catalog()->all();

        self::assertSame([':ura:', ':D'], array_keys($reactions));
        self::assertEquals(new ReactionDTO(code: ':ura:', picture: '/assets/emoticons/user/emotions/ura.gif', title: 'ura'), $reactions[':ura:']);
        self::assertSame(':ura:', $this->catalog()->quick()?->code);
    }

    public function testWithoutSettingsTheDefaultSetIsOffered(): void
    {
        ConfigRepository::init([]);

        self::assertSame(ReactionSettings::DEFAULT_ALLOWED, (new ReactionSettings())->allowed());
        self::assertSame([':lol:'], array_keys($this->catalog()->all()), 'Of the default set, only the smilies the site has.');
    }

    public function testThePanelOffersEverySmileyOfTheMembersOnceByItsLatinCode(): void
    {
        self::assertSame(
            [
                ':D'    => '/assets/emoticons/simply/D.gif',
                ':lol:' => '/assets/emoticons/user/emotions/lol.gif',
                ':ura:' => '/assets/emoticons/user/emotions/ura.gif',
            ],
            $this->sorted($this->catalog()->candidates()),
        );
    }

    public function testThePanelKeepsTheSetInItsOrderWithoutUnknownSmiliesAndTheNumbersInRange(): void
    {
        $repository = new class () implements SystemConfigRepositoryInterface {
            public array $saved = [];

            public function getJohncms(): array
            {
                return ['mentions' => ['per_hour' => 5]];
            }

            public function saveJohncms(array $johncms): void
            {
                $this->saved = $johncms;
            }
        };

        (new UpdateReactionSettingsUseCase($repository, $this->catalog()))->execute(new ReactionSettingsDTO(
            enabled: false,
            allowed: [':ura:', ':ban:', ':nope:', ':D', ':ura:'],
            maxKinds: 0,
            visibleChips: 500,
        ));

        self::assertSame(['per_hour' => 5], $repository->saved['mentions'], 'The other settings stay.');
        self::assertSame(
            [
                'enabled'       => false,
                'allowed'       => [':ura:', ':D'],
                'max_kinds'     => 1,
                'visible_chips' => ReactionSettings::MAX_ALLOWED,
            ],
            $repository->saved['reactions'],
        );
    }

    private function catalog(): ReactionCatalog
    {
        return new ReactionCatalog(
            settings: new ReactionSettings(),
            smilies: new SmiliesMap(new SmileyFolders($this->base . '/emoticons'), $this->base . '/cache/'),
        );
    }

    /**
     * @param array<string, string> $candidates
     * @return array<string, string>
     */
    private function sorted(array $candidates): array
    {
        ksort($candidates);

        return $candidates;
    }
}
