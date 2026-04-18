<?php

declare(strict_types=1);

namespace Shaarli\NetscapeBookmarkParser\Encoder;

use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;

/**
 * Generic Netscape bookmark decoder.
 */
class NetscapeBookmarkDecoder
{
    public const FORMAT = 'netscape';

    /**
     * keep_nested_tags: boolean
     *     Tag links with parent folder names
     */
    public const KEEP_NESTED_TAGS = 'keep_nested_tags';

    /**
     * normalize_dates: boolean
     *     Whether parsed dates are expected to fall within a given date/time interval
     */
    public const NORMALIZE_DATES = 'normalize_dates';

    /**
     * date_range: string
     *     Delta used to compute the "acceptable" date/time interval
     */
    public const DATE_RANGE = 'date_range';

    public const DEFAULT_KEEP_NESTED_TAGS = true;
    public const DEFAULT_NORMALIZE_DATES = true;
    public const DEFAULT_DATE_RANGE = '30 years';

    public const TRUE_PATTERN = '1|\+|array|checked|ok|okay|on|one|t|true|y|yes';
    public const FALSE_PATTERN = '-|0|die|empty|exit|f|false|n|neg|nil|no|null|off|void|zero';

    /** @var array<string, bool|string> $defaultContext */
    private array $defaultContext = [
        self::KEEP_NESTED_TAGS => self::DEFAULT_KEEP_NESTED_TAGS,
        self::NORMALIZE_DATES  => self::DEFAULT_NORMALIZE_DATES,
        self::DATE_RANGE       => self::DEFAULT_DATE_RANGE,
    ];

    /**
     * @var LoggerInterface $logger
     */
    private $logger;

    /**
     * @param array<string, bool|string> $defaultContext
     * @param LoggerInterface|null       $logger
     */
    public function __construct(array $defaultContext = [], ?LoggerInterface $logger = null)
    {
        $this->defaultContext = array_merge($this->defaultContext, $defaultContext);
        $this->logger = $logger ?? new NullLogger();
    }

    /**
     * Checks whether the deserializer can decode from given format.
     *
     * @param string $format Format name
     *
     * @return bool
     */
    public function supportsDecoding(string $format): bool
    {
        return self::FORMAT === $format;
    }

    /**
     * Decodes a string containing Netscape-formatted bookmarks into PHP data.
     *
     * Output format:
     *
     * array(2) {
     *     [0]=> array(7) {
     *         ['name'] => string(9) 'Some page'
     *         ['image'] => string(26) 'data:image/png;base64, ...'
     *         ['url'] => string(37) 'https://domain.tld:5678/some-page.html'
     *         ['tags'] => array(4) {
     *             [0] => string(1) 'a'
     *             [1] => string(4) 'list'
     *             [2] => string(2) 'of'
     *             [3] => string(4) 'tags'
     *         }
     *         ['description'] => string(29) 'Some comments about this link'
     *         ['dateCreated'] => int(1234567890)
     *         ['public'] => bool(true)
     *     }
     *     [1]=> array(7) {
     *         // ...
     *     }
     * }
     *
     * @param string $data    The encoded string containing Netscape bookmarks
     * @param array<string, bool|string>  $context An optional set of options for the decoder; see below
     *
     * The $context array is a simple key=>value array, with the following supported keys:
     *
     * keep_nested_tags: boolean
     *     Tag links with parent folder names
     *
     * normalize_dates: boolean
     *     Whether parsed dates are expected to fall within a given date/time interval
     *
     * date_range: string
     *     Delta used to compute the "acceptable" date/time interval
     *
     * @return list<array{
     *              name: string|null,
     *              url: string|null,
     *              image: string|null,
     *              tags: string[]|null,
     *              description: string|null,
     *              dateCreated: int|null,
     *              dateModified: int|null,
     *              public: bool|null
     *        }> An associative array containing parsed links
     *
     * @throws \Exception
     */
    public function decode(string $data, array $context = []): array
    {
        /** @var bool $keepNestedTags */
        $keepNestedTags = $context[self::KEEP_NESTED_TAGS] ?? $this->defaultContext[self::KEEP_NESTED_TAGS];
        /** @var bool $normalizeDates */
        $normalizeDates = $context[self::NORMALIZE_DATES] ?? $this->defaultContext[self::NORMALIZE_DATES];
        /** @var string $dateRange */
        $dateRange = $context[self::DATE_RANGE] ?? $this->defaultContext[self::DATE_RANGE];

        /** @var list<array{
         *              name: null|string,
         *              image: null|string,
         *              url: null|string,
         *              tags: null|string[],
         *              description: null|string,
         *              dateCreated: null|int,
         *              dateModified: null|int,
         *              public: null|bool
         *          }> $items
         */
        $items = [];
        /** @var list<string> $folderTags */
        $folderTags = [];
        /** @var list<string|list<string>> $groupedFolderTags */
        $groupedFolderTags = [];

        $lines = explode("\n", $this->sanitizeString($data));

        foreach ($lines as $lineNumber => $line) {
            $item = [
                'name'         => null,
                'image'        => null,
                'url'          => null,
                'tags'         => null,
                'description'  => null,
                'dateCreated'  => null,
                'dateModified' => null,
                'public'       => null,
            ];

            $this->logger->info('PARSING LINE #' . $lineNumber);
            $this->logger->debug('[#' . $lineNumber . '] Content: ' . $line);
            if (preg_match('/^<h\d.*>(.*)<\/h\d>/i', $line, $header)) {
                // a header is matched:
                // - links may be grouped in a (sub-)folder
                // - append the header's content to the folder tags
                $tag = static::sanitizeTags($header[1]);

                if (!empty($tag)) {
                    $groupedFolderTags[] = $tag;
                }
                $folderTags = static::flattenTagsList($groupedFolderTags);
                $this->logger->debug('[#' . $lineNumber . '] Header found: ' . implode(' ', $tag));

                continue;
            } elseif (preg_match('/^<\/DL>/i', $line)) {
                array_pop($groupedFolderTags);
                // </DL> matched: stop using header value
                $folderTags = static::flattenTagsList($groupedFolderTags);
                $this->logger->debug('[#' . $lineNumber . '] Header ended: ' . implode(' ', $tag ?? []));
                continue;
            }

            if (preg_match('/<a/i', $line)) {
                // match bookmark url
                if (preg_match('/href="(.*?)"/i', $line, $href)) {
                    $item['url'] = $href[1] ? $href[1] : null;
                }
                $this->logger->debug(
                    sprintf('[#%s] %s', $lineNumber, $item['url'] ? 'URL found: ' . $item['url'] : 'Empty URL')
                );

                // match bookmark icon
                if (preg_match('/icon="(.*?)"/i', $line, $icon)) {
                    $item['image'] = $icon[1] ? $icon[1] : null;
                }
                $this->logger->debug(
                    sprintf(
                        '[#%s] %s',
                        $lineNumber,
                        $item['image'] ? 'ICON found: ' . substr($item['image'], 0, 50) . ' ...' : 'Empty ICON'
                    )
                );

                // match bookmark title
                if (preg_match('/<a.*?[^br]>(.*?)<\/a>/i', $line, $title)) {
                    $item['name'] = $title[1] ? $title[1] : null;
                }
                $this->logger->debug(
                    sprintf('[#%s] %s', $lineNumber, $item['name'] ? 'TITLE found: ' . $item['name'] : 'Empty TITLE')
                );

                // match bookmark note
                if (preg_match('/(description|note)="(.*?)"/i', $line, $note)) {
                    $note = $note[2];
                } elseif (preg_match('/<dd>(.*?)$/i', $line, $note)) {
                    // match bookmark note (alternative syntax)
                    $note = str_replace('<br>', "\n", $note[1]);
                }
                $item['description'] = $note ? $note : null;
                // phpcs:disable Generic.Files.LineLength
                $this->logger->debug(
                    sprintf(
                        '[#%s] %s',
                        $lineNumber,
                        $item['description'] ? 'DESCRIPTION found: ' . substr($item['description'], 0, 50) . ' ...' : 'Empty DESCRIPTION'
                    )
                );
                // phpcs:enable

                $tags = [];
                // merge nested tags
                if ($keepNestedTags) {
                    $tags = array_merge($tags, $folderTags);
                }

                // match bookmark tags
                if (preg_match('/(tags?|labels?|folders?)="(.*?)"/i', $line, $labels)) {
                    $separator = false !== strpos($labels[2], ',') ? ',' : ' ';
                    if (!empty($labels[2])) {
                        $tags = array_merge(
                            $tags,
                            static::splitTagString($labels[2], $separator)
                        );
                    }
                }
                $item['tags'] = $tags;

                // match bookmark date created
                if (preg_match('/add_date="(.*?)"/i', $line, $addDate)) {
                    $time = $this->parseDate($addDate[1], $normalizeDates, $dateRange);
                    $item['dateCreated'] = $time ? $time : null;
                }

                // match bookmark date modified
                if (preg_match('/last_modified="(.*?)"/i', $line, $dateModified)) {
                    $time = $this->parseDate($dateModified[1], $normalizeDates, $dateRange);
                    $item['dateModified'] = $time ? $time : null;
                }

                // phpcs:disable Generic.Files.LineLength
                $this->logger->debug(
                    sprintf(
                        '[#%s] %s',
                        $lineNumber,
                        $item['dateCreated'] ? 'DATE found: ' . $item['dateCreated'] : 'Empty DATE'
                    )
                );
                // phpcs:enable

                // match bookmark visibility
                if (preg_match('/(public|published|pub)="(.*?)"/i', $line, $public)) {
                    // bookmark visibility is public
                    $item['public'] = $this->parseBoolean($public[2]);
                } elseif (preg_match('/(private|shared)="(.*?)"/i', $line, $private)) {
                    // bookmark visibility is private (inverse values)
                    $item['public'] = !$this->parseBoolean($private[2]);
                }
                $this->logger->debug(
                    sprintf('[#%s] %s', $lineNumber, $item['public'] ? 'public' : 'private')
                );

                $this->logger->info('File parsing ended');
                $items[] = $item;
            }
        }

        return $items;
    }

    /**
     * Parses a formatted date.
     *
     * @see http://php.net/manual/en/datetime.formats.compound.php
     * @see http://php.net/manual/en/function.strtotime.php
     *
     * @param string $date           Formatted date
     * @param bool   $normalizeDates Normalize dates true or false
     * @param string $dateRange      String representing date range
     *
     * @return int Unix timestamp corresponding to a successfully parsed date,
     *             else current date and time
     *
     * @throws \Exception
     */
    public function parseDate(string $date, bool $normalizeDates, string $dateRange): int
    {
        $epoch = 0;

        // If numeric assume epoch
        $epoch =  strtotime('@' . $date);
        if ($epoch != false) {
            if ($normalizeDates) {
                $epoch = $this->normalizeDate($date, $dateRange);
            }

            $epoch =  strtotime('@' . $epoch);
            if ($epoch != false) {
                return $epoch;
            }
        }

        // Check for date string
        $epoch = strtotime($date);
        if ($epoch != false) {
            return $epoch;
        }

        // current date & time
        return time();
    }

    /**
     * Normalizes a date by supposing it is comprised in a given range.
     *
     * Although most bookmarking services return dates formatted as a Unix epoch
     * (seconds elapsed since 1970-01-01 00:00:00) or human-readable strings,
     * some services return microtime epochs (microseconds elapsed since
     * 1970-01-01 00:00:00.000000) WITHOUT using a delimiter for the microseconds
     * part...
     *
     * This is likely to raise issues in the distant future!
     *
     * @see https://stackoverflow.com/questions/33691428/datetime-with-microseconds
     * @see https://stackoverflow.com/questions/23929145/how-to-test-if-a-given-time-stamp-is-in-seconds-or-milliseconds
     * @see https://stackoverflow.com/questions/539900/google-bookmark-export-date-format
     * @see https://www.wired.com/2010/11/1110mars-climate-observer-report/
     *
     * @param string $epoch     Unix timestamp to normalize
     * @param string $dateRange String representing date range
     *
     * @return int Unix timestamp in seconds, within the expected range
     *
     * @throws \Exception
     */
    public function normalizeDate(string $epoch, string $dateRange): int
    {
        $date = new \DateTime('@' . $epoch);
        $maxDate = new \DateTime('+' . $dateRange);

        for ($i = 1; $date > $maxDate; ++$i) {
            // trim the provided date until it falls within the expected range
            $date = new \DateTime('@' . substr($epoch, 0, \strlen($epoch) - $i));
        }

        return $date->getTimestamp();
    }

    /**
     * Parses the value of a supposedly boolean attribute.
     *
     * @param string $value Attribute value to evaluate
     *
     * @return bool 'true' when the value is evaluated as true 'false' when the value is evaluated as false
     *              or the value is undefined
     */
    public function parseBoolean(string $value): bool
    {
        if (preg_match('/^(' . self::TRUE_PATTERN . ')$/i', $value)) {
            return true;
        }

        if (preg_match('/^(' . self::FALSE_PATTERN . ')$/i', $value)) {
            return false;
        }

        return false;
    }

    /**
     * Sanitizes the content of a string containing Netscape bookmarks.
     *
     * This removes:
     * - comment blocks
     * - metadata: DOCTYPE, H1, META, TITLE
     * - extra newlines, trailing spaces and tabs
     *
     * @param string $bookmark Original bookmark string
     *
     * @return string Sanitized bookmark string
     */
    public static function sanitizeString(string $bookmark): string
    {
        // remove comments
        $temp = preg_replace('@<!--.*?-->@mis', '', $bookmark);
        $bookmark = is_null($temp) ? $bookmark : $temp;

        // keep one XML element per line to prepare for linear parsing
        $temp = preg_replace('@>(\s*?)<@mis', ">\n<", $bookmark);
        $bookmark = is_null($temp) ? $bookmark : $temp;

        // remove unused metadata
        $temp = preg_replace('@(<!DOCTYPE|<META|<TITLE|<H1|<P).*\n@i', '', $bookmark);
        $bookmark = is_null($temp) ? $bookmark : $temp;

        // trim whitespace
        $bookmark = trim($bookmark);

        // remove carriage returns
        $bookmark = str_replace("\r", '', $bookmark);

        // convert multiline descriptions to one-line descriptions
        // convert new line to <br>
        $temp = preg_replace_callback(
            '@<DD>(.*?)(</?(:?DT|DD|DL))@mis',
            function ($match) {
                return '<DD>' . str_replace("\n", '<br>', trim($match[1])) . PHP_EOL . $match[2];
            },
            $bookmark
        );
        $bookmark = is_null($temp) ? $bookmark : $temp;

        // convert multiline descriptions inside <A> tags to one-line descriptions
        // convert new line to <br>
        $temp = preg_replace_callback(
            '@<A(.*?)</A>@mis',
            function ($match) {
                return '<A ' . str_replace("\n", '<br>', trim($match[1])) . '</A>';
            },
            $bookmark
        );
        $bookmark = is_null($temp) ? $bookmark : $temp;

        // concatenate all data related to the same entry on the same line
        // e.g. <A HREF="...">My Link</A><DD>List<br>- item1<br>- item2
        $temp = preg_replace('@\n<br>@mis', '<br>', $bookmark);
        $bookmark = is_null($temp) ? $bookmark : $temp;
        $temp = preg_replace('@\n<DD@i', '<DD', $bookmark);
        $bookmark = is_null($temp) ? $bookmark : $temp;

        return $bookmark;
    }

    /**
     * Split tag string using provided separator.
     *
     * @param non-empty-string $tagString Tag string
     * @param non-empty-string $separator tag separator
     *
     * @return string[] List of tags (trimmed and filtered)
     */
    public static function splitTagString(string $tagString, string $separator): array
    {
        $tags = explode($separator, strtolower($tagString));

        // remove multiple consecutive whitespaces
        $tags = preg_replace('/\s{2,}/', ' ', $tags);

        return array_values(array_filter(array_map('trim', $tags)));
    }

    /**
     * Sanitizes a space-separated list of tags.
     *
     * This removes:
     * - duplicate whitespace
     * - leading punctuation
     * - undesired characters
     *
     * @param string $tagString Space-separated list of tags
     *
     * @return list<string> List of sanitized tags
     */
    public static function sanitizeTags(string $tagString): array
    {
        if (empty($tagString)) {
            return [];
        }

        $separator = false !== strpos($tagString, ',') ? ',' : ' ';
        $tags = static::splitTagString($tagString, $separator);

        foreach ($tags as $key => &$value) {
            if (ctype_alnum($value)) {
                continue;
            }

            $keepWhiteSpaces = ' ' !== $separator;

            $value = strtolower($value);

            // trim leading punctuation
            $temp = preg_replace('/^[[:punct:]]/', '', $value);
            $value = is_null($temp) ? $value : $temp;

            // trim all but alphanumeric characters, underscores and non-leading dashes
            $temp = preg_replace('/[^\p{L}\p{N}\-_' . ($keepWhiteSpaces ? ' ' : '') . ']++/u', '', $value);
            $value = is_null($temp) ? $value : $temp;

            if ('' == $value) {
                unset($tags[$key]);
            }
        }

        return array_values($tags);
    }

    /**
     * Flatten a multi-dimensions array of tags into a one-dimension array.
     *
     * @param list<string|list<string>> $groupedTags Array of arrays of tags
     *
     * @return list<string> Flatten tags list
     */
    public static function flattenTagsList(array $groupedTags): array
    {
        // @phpstan-ignore return.type
        return array_reduce(
            $groupedTags,
            // @phpstan-ignore argument.type
            function (array $carry, array $item) {
                return array_merge($carry, $item);
            },
            []
        );
    }
}
