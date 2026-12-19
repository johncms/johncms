<?php

declare(strict_types=1);

namespace Tests\Unit\View\Homepage;

use Johncms\View\Homepage\HomepageMeta;
use Johncms\View\Homepage\HomepageMetaProviderInterface;
use Johncms\View\Homepage\HomepageMetaResolver;
use PHPUnit\Framework\TestCase;

/**
 * The title and the description of the home page: the first module that names the page wins,
 * field by field, and without one the settings speak.
 */
final class HomepageMetaResolverTest extends TestCase
{
    public function testWithoutAModuleTheSettingsSpeak(): void
    {
        $meta = (new HomepageMetaResolver([]))->resolve(title: 'Settings', description: 'Of the settings');

        self::assertSame('Settings', $meta->title);
        self::assertSame('Of the settings', $meta->description);
    }

    public function testTheFirstModuleThatNamesThePageWins(): void
    {
        $resolver = new HomepageMetaResolver([
            $this->provider(null),
            $this->provider(new HomepageMeta(title: 'Landing')),
            $this->provider(new HomepageMeta(title: 'Another', description: 'Of another')),
        ]);

        $meta = $resolver->resolve(title: 'Settings', description: 'Of the settings');

        self::assertSame('Landing', $meta->title);
        self::assertSame('Of the settings', $meta->description, 'What the module leaves out comes from the settings.');
    }

    private function provider(?HomepageMeta $meta): HomepageMetaProviderInterface
    {
        return new readonly class ($meta) implements HomepageMetaProviderInterface {
            public function __construct(private ?HomepageMeta $meta)
            {
            }

            public function homepageMeta(): ?HomepageMeta
            {
                return $this->meta;
            }
        };
    }
}
