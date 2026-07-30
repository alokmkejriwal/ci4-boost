<?php

declare(strict_types=1);

namespace CodeIgniterBoost\Boost\Tests\Unit;

use CodeIgniterBoost\Boost\Mcp\Tools\SearchDocs;
use CodeIgniterBoost\Boost\Support\DocsIndex;
use CodeIgniterBoost\Boost\Tests\Support\TestCase;

/**
 * DocsIndex is plain PHP over a bundled JSON file -- no CodeIgniter runtime
 * involved -- so unlike ToolBehaviourTest these run unconditionally, under
 * both PHPUnit and the standalone runner.
 */
final class DocsIndexTest extends TestCase
{
    public function testIndexFileIsBundledAndParses(): void
    {
        $this->assertTrue(DocsIndex::isAvailable(), 'resources/docs-index/index.json must ship with the package');
        $this->assertGreaterThan(50, DocsIndex::count(), 'index should cover a meaningful slice of the user guide');
    }

    public function testSearchFindsATopicByExactPhraseInTheTitle(): void
    {
        $results = DocsIndex::search('query builder', 5);

        $this->assertNotEmpty($results);
        $this->assertSame('Query Builder Class', $results[0]['title']);
        $this->assertStringContainsString('userguide/database/query_builder.html', $results[0]['url']);
    }

    public function testSearchMatchesOnKeywordsNotJustTitleWords(): void
    {
        // "csrf" appears in the Security page's keywords, not its title.
        $results = DocsIndex::search('csrf token', 5);

        $titles = array_column($results, 'title');
        $this->assertContains('Security', $titles);
    }

    public function testSearchIsCaseInsensitive(): void
    {
        $lower = DocsIndex::search('migrations', 3);
        $upper = DocsIndex::search('MIGRATIONS', 3);

        $this->assertSame(array_column($lower, 'title'), array_column($upper, 'title'));
        $this->assertNotEmpty($lower);
    }

    public function testSearchRanksStrongerMatchesFirst(): void
    {
        // "Database Migrations" should outrank pages that only mention
        // migrations in passing (e.g. via the MigrationRunner keyword).
        $results = DocsIndex::search('database migrations', 10);

        $this->assertNotEmpty($results);
        $this->assertSame('Database Migrations', $results[0]['title']);

        for ($i = 1, $count = count($results); $i < $count; $i++) {
            $this->assertGreaterThanOrEqual(
                $results[$i]['score'],
                $results[$i - 1]['score'],
                'results must be sorted by descending relevance',
            );
        }
    }

    public function testSearchReturnsEmptyArrayForNonsenseQuery(): void
    {
        $this->assertSame([], DocsIndex::search('zzqxw qflurm vworxx blorptastic', 5));
    }

    public function testSearchReturnsEmptyArrayForBlankQuery(): void
    {
        $this->assertSame([], DocsIndex::search('', 5));
        $this->assertSame([], DocsIndex::search('   ', 5));
    }

    public function testSearchLimitIsRespectedAndClamped(): void
    {
        $this->assertLessThanOrEqual(2, count(DocsIndex::search('database', 2)));
        // A silly limit shouldn't blow past a sane ceiling.
        $this->assertLessThanOrEqual(20, count(DocsIndex::search('database', 500)));
        // Zero or negative limits still return at least one result rather than none.
        $this->assertNotEmpty(DocsIndex::search('database', 0));
    }

    public function testEveryEntryHasAWorkingShapeForJsonOutput(): void
    {
        foreach (DocsIndex::search('validation', 20) as $entry) {
            $this->assertArrayHasKey('title', $entry);
            $this->assertArrayHasKey('url', $entry);
            $this->assertArrayHasKey('section', $entry);
            $this->assertArrayHasKey('summary', $entry);
            $this->assertStringStartsWith('https://', $entry['url']);
        }
    }

    public function testSearchDocsToolRequiresAQuery(): void
    {
        $result = (new SearchDocs())->handle([]);

        $this->assertArrayHasKey('error', $result);
    }

    public function testSearchDocsToolReturnsResultsForAKnownTopic(): void
    {
        $result = (new SearchDocs())->handle(['query' => 'validation rules']);

        $this->assertArrayNotHasKey('error', $result);
        $this->assertSame('validation rules', $result['query']);
        $this->assertNotEmpty($result['results']);
        $this->assertArrayHasKey('url', $result['results'][0]);
    }

    public function testSearchDocsToolReturnsANoteRatherThanAnErrorWhenNothingMatches(): void
    {
        $result = (new SearchDocs())->handle(['query' => 'zzqxw qflurm vworxx blorptastic']);

        $this->assertArrayNotHasKey('error', $result);
        $this->assertSame([], $result['results']);
        $this->assertArrayHasKey('note', $result);
    }

    public function testSearchDocsToolRespectsExplicitLimit(): void
    {
        $result = (new SearchDocs())->handle(['query' => 'database', 'limit' => 1]);

        $this->assertCount(1, $result['results']);
    }

    public function testSearchDocsToolResultIsJsonEncodable(): void
    {
        $result = (new SearchDocs())->handle(['query' => 'routing']);

        $this->assertIsString(json_encode($result));
    }

    public function testSearchDocsIsReadOnlyAndWellDescribed(): void
    {
        $tool = new SearchDocs();

        $this->assertTrue($tool->isReadOnly());
        $this->assertSame('search_docs', $tool->name());
        $this->assertTrue(strlen($tool->description()) > 40);

        $schema = $tool->inputSchema();
        $this->assertSame(['query'], $schema['required'] ?? null);
        $this->assertArrayHasKey('query', $schema['properties']);
    }
}
