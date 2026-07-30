<?php

declare(strict_types=1);

namespace CodeIgniterBoost\Boost\Mcp\Tools;

use CodeIgniterBoost\Boost\Mcp\BaseTool;
use CodeIgniterBoost\Boost\Support\DocsIndex;

/**
 * Searches a bundled, local keyword index of the CodeIgniter 4 user guide.
 *
 * This is the local counterpart to Laravel Boost's hosted `search-docs`
 * tool. It is keyword relevance search over a curated snapshot of the
 * manual's table of contents (resources/docs-index/index.json), not
 * semantic/embedding search -- see DocsIndex's class doc for why. Results
 * link back to the authoritative page rather than embedding full page text,
 * so the agent gets a fast pointer to the right manual section instead of a
 * guess.
 */
class SearchDocs extends BaseTool
{
    public function name(): string
    {
        return 'search_docs';
    }

    public function description(): string
    {
        return 'Search the CodeIgniter 4 user guide for a topic (e.g. "query builder joins", "csrf", '
            .'"file upload validation") and get back the matching manual page(s) with a short summary and '
            .'direct link. Use this instead of guessing framework behaviour or recalling outdated syntax -- '
            .'confirm against the real manual first. This is a local keyword index bundled with the package, '
            .'not a live search: if nothing relevant comes back, the topic may be phrased differently in the '
            .'manual, or may not be covered by this index yet.';
    }

    /**
     * @return array<string, mixed>
     */
    public function inputSchema(): array
    {
        return $this->objectSchema([
            'query' => [
                'type'        => 'string',
                'description' => 'Search terms, e.g. "database transactions" or "custom validation rule".',
            ],
            'limit' => [
                'type'        => 'integer',
                'description' => 'Maximum number of results to return (default 5, max 20).',
            ],
        ], ['query']);
    }

    /**
     * @param array<string, mixed> $arguments
     * @return array<string, mixed>
     */
    public function handle(array $arguments): array
    {
        $query = trim((string) ($arguments['query'] ?? ''));

        if ($query === '') {
            return ['error' => 'Provide a "query" describing what you\'re looking for, e.g. "route groups".'];
        }

        if (! DocsIndex::isAvailable()) {
            return ['error' => 'The bundled docs index is missing from this install.'];
        }

        $limit   = isset($arguments['limit']) ? (int) $arguments['limit'] : 5;
        $results = DocsIndex::search($query, $limit);

        if ($results === []) {
            return [
                'query'   => $query,
                'results' => [],
                'note'    => 'No matches in the local index. Try different or fewer words, or check the '
                    .'official user guide directly at https://codeigniter4.github.io/userguide/.',
            ];
        }

        return [
            'query'   => $query,
            'results' => $results,
        ];
    }
}
