<?php

declare(strict_types=1);

namespace CodeIgniterBoost\Boost\Support;

/**
 * Local keyword search over a bundled snapshot of the CodeIgniter 4 user
 * guide's table of contents (see resources/docs-index/index.json).
 *
 * This is deliberately NOT semantic search. Laravel Boost's `search-docs`
 * tool calls a hosted service that embeds and ranks the entire framework
 * manual; replicating that would mean either shipping a vector index and an
 * embedding model, or calling out to a network service on every search --
 * both at odds with this package's zero-runtime-dependency, fully-local
 * design. Instead this scores a bundled index of page titles, keywords and
 * short summaries against the query's words, and returns links back to the
 * authoritative page. It is coarser than semantic search but requires
 * nothing beyond PHP, works offline, and its entire behaviour is visible in
 * one file.
 */
class DocsIndex
{
    /**
     * @var list<array{title: string, url: string, section: string, keywords: list<string>, summary: string}>|null
     */
    protected static ?array $entries = null;

    /**
     * @return list<array{title: string, url: string, section: string, summary: string, score: int}>
     */
    public static function search(string $query, int $limit = 5): array
    {
        $query = trim($query);

        if ($query === '') {
            return [];
        }

        $limit = max(1, min($limit, 20));

        $words = self::tokenize($query);

        if ($words === []) {
            return [];
        }

        $scored = [];

        foreach (self::entries() as $entry) {
            $score = self::score($query, $words, $entry);

            if ($score > 0) {
                $scored[] = [
                    'title'   => $entry['title'],
                    'url'     => $entry['url'],
                    'section' => $entry['section'],
                    'summary' => $entry['summary'],
                    'score'   => $score,
                ];
            }
        }

        usort($scored, static function (array $a, array $b): int {
            return $b['score'] <=> $a['score'] ?: $a['title'] <=> $b['title'];
        });

        return array_slice($scored, 0, $limit);
    }

    public static function isAvailable(): bool
    {
        return is_file(self::indexPath());
    }

    public static function count(): int
    {
        return count(self::entries());
    }

    /**
     * @return list<array{title: string, url: string, section: string, keywords: list<string>, summary: string}>
     */
    protected static function entries(): array
    {
        if (self::$entries !== null) {
            return self::$entries;
        }

        self::$entries = [];

        $path = self::indexPath();

        if (! is_file($path)) {
            return self::$entries;
        }

        $raw = file_get_contents($path);

        if ($raw === false) {
            return self::$entries;
        }

        $decoded = json_decode($raw, true);

        if (! is_array($decoded) || ! isset($decoded['entries']) || ! is_array($decoded['entries'])) {
            return self::$entries;
        }

        foreach ($decoded['entries'] as $entry) {
            if (! is_array($entry) || ! isset($entry['title'], $entry['url'], $entry['summary'])) {
                continue;
            }

            self::$entries[] = [
                'title'    => (string) $entry['title'],
                'url'      => (string) $entry['url'],
                'section'  => (string) ($entry['section'] ?? ''),
                'keywords' => array_map('strval', (array) ($entry['keywords'] ?? [])),
                'summary'  => (string) $entry['summary'],
            ];
        }

        return self::$entries;
    }

    protected static function indexPath(): string
    {
        return dirname(__DIR__, 2).'/resources/docs-index/index.json';
    }

    /**
     * @return list<string>
     */
    protected static function tokenize(string $query): array
    {
        $lower = strtolower($query);
        $lower = (string) preg_replace('/[^a-z0-9]+/', ' ', $lower);

        $words = array_filter(explode(' ', $lower), static fn (string $w): bool => strlen($w) >= 2);

        return array_values($words);
    }

    /**
     * Weighted relevance score: an exact-phrase title match wins outright,
     * then per-word matches in the title, keywords, section and summary in
     * descending order of how strongly that field signals relevance.
     *
     * @param list<string>                                                                    $words
     * @param array{title: string, url: string, section: string, keywords: list<string>, summary: string} $entry
     */
    protected static function score(string $query, array $words, array $entry): int
    {
        $titleLower    = strtolower($entry['title']);
        $sectionLower  = strtolower($entry['section']);
        $summaryLower  = strtolower($entry['summary']);
        $keywordsLower = array_map('strtolower', $entry['keywords']);

        $score = 0;

        if (str_contains($titleLower, strtolower($query))) {
            $score += 10;
        }

        foreach ($words as $word) {
            if (str_contains($titleLower, $word)) {
                $score += 5;
            }

            foreach ($keywordsLower as $keyword) {
                if (str_contains($keyword, $word)) {
                    $score += 3;

                    break;
                }
            }

            if (str_contains($sectionLower, $word)) {
                $score += 1;
            }

            if (str_contains($summaryLower, $word)) {
                $score += 1;
            }
        }

        return $score;
    }
}
