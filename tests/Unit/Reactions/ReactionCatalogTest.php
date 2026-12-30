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
use Johncms\Smilies\Domain\SmileySet;
use Tests\Support\SmileySetFactory;
use Tests\Unit\Smilies\SmiliesTestCase;

/**
 * The reactions are the smilies the settings allow, in their order, as long as their pictures
 * exist; the panel keeps only the smilies a member could put.
 */
final class ReactionCatalogTest extends SmiliesTestCase
{
    private array $config;

    protected function setUp(): void
    {
        parent::setUp();
        $this->config = ConfigRepository::all();
    }

    protected function tearDown(): void
    {
        ConfigRepository::init($this->config);
        parent::tearDown();
    }

    public function testTheReactionsComeInTheOrderOfTheSettingsAndOnlyWithAPicture(): void
    {
        ConfigRepository::init(['johncms' => ['reactions' => ['allowed' => [':ura:', ':missing:', ':D', ':ban:', ':ura:']]]]);

        $reactions = $this->catalog()->all();

        self::assertSame([':ura:', ':D'], array_keys($reactions));
        self::assertEquals(new ReactionDTO(code: ':ura:', picture: '/upload/ura.gif', title: 'ura', still: '/upload/ura.gif'), $reactions[':ura:']);
        self::assertSame(':ura:', $this->catalog()->quick()?->code);
    }

    public function testWithoutSettingsTheDefaultSetIsOffered(): void
    {
        ConfigRepository::init([]);

        self::assertSame(ReactionSettings::DEFAULT_ALLOWED, (new ReactionSettings())->allowed());
        self::assertSame([':lol:'], array_keys($this->catalog()->all()), 'Of the default set, only the smilies the site has.');
    }

    public function testThePanelOffersEverySmileyOfTheMembersOnceByItsMainCode(): void
    {
        self::assertSame(
            [
                ':D'    => '/upload/D.gif',
                ':lol:' => '/upload/lol.gif',
                ':ura:' => '/upload/ura.gif',
            ],
            $this->sorted($this->catalog()->candidates()),
        );
    }

    public function testARenamedAndAHiddenSmileyStayAReactionByTheCodeThatWasAllowed(): void
    {
        ConfigRepository::init(['johncms' => ['reactions' => ['allowed' => [':lol:', ':ura:']]]]);
        $catalog = $this->catalog([
            SmileySetFactory::make(1, 'Emotions', [['lol.gif', [':laugh:', ':lol:']], ['ura.gif', [':ura:'], 'hidden' => true]]),
        ]);

        self::assertSame([':lol:', ':ura:'], array_keys($catalog->all()));
        self::assertSame([':lol:' => '/upload/lol.gif', ':ura:' => '/upload/ura.gif'], $catalog->candidates());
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

    /** @return list<SmileySet> */
    private function reactionSets(): array
    {
        return [
            SmileySetFactory::make(1, 'Simple', [['D.gif', [':D']]]),
            SmileySetFactory::make(2, 'Emotions', [['lol.gif', [':lol:']], ['ura.gif', [':ura:', ':hurrah:']]]),
            SmileySetFactory::make(3, 'Staff', [['ban.png', [':ban:']]], staff: true),
        ];
    }

    /** @param list<SmileySet>|null $sets */
    private function catalog(?array $sets = null): ReactionCatalog
    {
        return new ReactionCatalog(
            settings: new ReactionSettings(),
            smilies: $this->map($sets ?? $this->reactionSets()),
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
