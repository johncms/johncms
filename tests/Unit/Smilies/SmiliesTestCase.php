<?php

declare(strict_types=1);

namespace Tests\Unit\Smilies;

use Gettext\Translator;
use Gettext\TranslatorFunctions;
use Illuminate\Database\Eloquent\Collection;
use Johncms\Cache\CacheInterface;
use Johncms\Database\TransactionManagerInterface;
use Johncms\Smilies\Domain\SmileyFilesInterface;
use Johncms\Smilies\Domain\SmileyRepositoryInterface;
use Johncms\Smilies\Domain\SmileySet;
use Johncms\Smilies\SmiliesMap;
use PHPUnit\Framework\TestCase;
use Tests\Support\InMemoryCache;
use Tests\Support\SmileySetFactory;

abstract class SmiliesTestCase extends TestCase
{
    protected CacheInterface $cache;

    protected function setUp(): void
    {
        parent::setUp();
        TranslatorFunctions::register(new Translator());
        $this->cache = InMemoryCache::create();
    }

    /** @return list<SmileySet> */
    protected function standardSets(): array
    {
        return [
            SmileySetFactory::make(1, 'Simple', [['d.gif', [':D']]]),
            SmileySetFactory::make(2, 'Animals', [['kot.gif', [':kot:', ':cat:']], ['old.gif', [':old:'], 'hidden' => true]]),
            SmileySetFactory::make(3, 'Retired', [['retired.gif', [':retired:']]], active: false),
            SmileySetFactory::make(4, 'Empty', []),
            SmileySetFactory::make(5, 'Staff', [['ban.png', [':ban:']]], staff: true),
        ];
    }

    /** @param list<SmileySet>|null $sets */
    protected function map(?array $sets = null): SmiliesMap
    {
        $repository = $this->createStub(SmileyRepositoryInterface::class);
        $repository->method('getSetsWithSmilies')->willReturn(new Collection($sets ?? $this->standardSets()));
        $files = $this->createStub(SmileyFilesInterface::class);
        $files->method('url')->willReturnCallback(static fn (string $path): string => '/upload/' . $path);

        return new SmiliesMap($repository, $files, $this->cache, $this->createStub(TransactionManagerInterface::class));
    }
}
