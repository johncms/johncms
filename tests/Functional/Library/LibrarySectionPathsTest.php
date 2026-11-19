<?php

declare(strict_types=1);

namespace Tests\Functional\Library;

use Illuminate\Database\Capsule\Manager as Capsule;
use Tests\Functional\FunctionalTestCase;
use Tests\Support\Fixture;

/**
 * The path of a section is remembered for one request only: renamed between two, it is found
 * under its new address.
 */
final class LibrarySectionPathsTest extends FunctionalTestCase
{
    public function testARenamedSectionIsFoundUnderItsNewAddress(): void
    {
        $section = Fixture::insert('library_cats', ['name' => 'A shelf', 'slug' => 'old-shelf']);
        self::assertSame(200, $this->handleRequest('/library/old-shelf/')->getStatusCode());

        Capsule::table('library_cats')->where('id', $section)->update(['slug' => 'new-shelf']);

        self::assertSame(200, $this->handleRequest('/library/new-shelf/')->getStatusCode());
        self::assertNotSame(200, $this->handleRequest('/library/old-shelf/')->getStatusCode());
    }
}
