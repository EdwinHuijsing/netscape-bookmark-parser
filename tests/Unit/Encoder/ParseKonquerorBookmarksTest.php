<?php

declare(strict_types=1);

namespace Shaarli\NetscapeBookmarkParser\Tests\Unit\Encoder;

use Shaarli\NetscapeBookmarkParser\Encoder\NetscapeBookmarkDecoder;
use PHPUnit\Framework\TestCase;

/**
 * Ensure Konqueror exports are properly parsed.
 *
 * Maybe not the most used browser but there were some problems
 * processing it.
 *
 * @see https://apps.kde.org/konqueror/
 */
class ParseKonquerorBookmarksTest extends TestCase
{
    public const FIXTURE_DIRECTORY = __DIR__ . '/../../Fixtures/Encoder/';

    // phpcs:disable Generic.Files.LineLength
    public const EXPECTED_1 = [
        [
            "name" => "Docker: Accelerated Container Application Development",
            "image" => NULL,
            "url" => "https://www.docker.com/",
            "tags" => [],
            "description" => NULL,
            "dateCreated" => NULL,
            "dateModified" => NULL,
            "public" => NULL,
        ],
        [
            "name" => "Docker Hub Container Image Library | App Containerization",
            "image" => NULL,
            "url" => "https://hub.docker.com/",
            "tags" => [],
            "description" => NULL,
            "dateCreated" => NULL,
            "dateModified" => NULL,
            "public" => NULL,
        ],
        [
            "name" => "PHP",
            "image" => NULL,
            "url" => "https://www.php.net/",
            "tags" => [],
            "description" => NULL,
            "dateCreated" => NULL,
            "dateModified" => NULL,
            "public" => NULL,
        ],
        [
            "name" => "GitHub - shaarli/Shaarli: The personal, minimalist, super-fast, database free, bookmarking service - community repo · GitHub",
            "image" => NULL,
            "url" => "https://github.com/shaarli/Shaarli",
            "tags" => [],
            "description" => NULL,
            "dateCreated" => NULL,
            "dateModified" => NULL,
            "public" => NULL,
        ],
        [
            "name" => "GitHub - shaarli/netscape-bookmark-parser: PHP library to parse Netscape bookmark files · GitHub",
            "image" => NULL,
            "url" => "https://github.com/shaarli/netscape-bookmark-parser",
            "tags" => [],
            "description" => NULL,
            "dateCreated" => NULL,
            "dateModified" => NULL,
            "public" => NULL,
        ]
    ];
    // phpcs:enable


    /**
     * @var NetscapeBookmarkDecoder
     */
    private NetscapeBookmarkDecoder $decoder;

    /**
     * Parse bookmarks as exported by Konqueror.
     */
    public function testParse(): void
    {
        $content = \file_get_contents(self::FIXTURE_DIRECTORY . 'input/Konqueror.html');
        $result = $content === false ? $content : $this->decoder->decode($content);

        $this->assertEquals(self::EXPECTED_1, $result);
    }

    // --------------------------------------------------
    // Setup / Tear Down
    // --------------------------------------------------

    protected function setUp(): void
    {
        $this->decoder = new NetscapeBookmarkDecoder();
    }

    protected function tearDown(): void
    {
        unset($this->decoder);
    }
}
