<?php

declare(strict_types=1);

namespace CodeIgniterBoost\Boost\Tests\Unit;

use CodeIgniterBoost\Boost\Install\Agents\Agent;
use CodeIgniterBoost\Boost\Install\Agents\Factory;
use CodeIgniterBoost\Boost\Install\GuidelineComposer;
use CodeIgniterBoost\Boost\Install\SkillInstaller;
use CodeIgniterBoost\Boost\Tests\Support\TestCase;

/**
 * The installer writes into files the user owns (CLAUDE.md, AGENTS.md, editor
 * config) and re-runs on every upgrade. It must be idempotent and must never
 * eat hand-written content.
 */
final class InstallerTest extends TestCase
{
    private function agent(string $guidelines = 'CLAUDE.md', string $skills = '.claude/skills'): Agent
    {
        return new class ($guidelines, $skills) extends Agent {
            public function __construct(private string $guidelines, private string $skills)
            {
            }

            public function name(): string
            {
                return 'test_agent';
            }

            public function displayName(): string
            {
                return 'Test Agent';
            }

            protected function projectMarkers(): array
            {
                return ['.testagent'];
            }

            public function mcpConfigPath(): ?string
            {
                return '.testagent/mcp.json';
            }

            public function guidelinesPath(): string
            {
                return $this->guidelines;
            }

            public function skillsPath(): string
            {
                return $this->skills;
            }
        };
    }

    private function guidelineSource(): string
    {
        $dir = $this->tempDir('guidelines');
        file_put_contents($dir.'/00-first.md', '## First section');
        file_put_contents($dir.'/10-second.md', '## Second section');

        return $dir;
    }

    public function testComposerConcatenatesBundledGuidelinesInFilenameOrder(): void
    {
        $composed = (new GuidelineComposer($this->tempDir(), $this->guidelineSource()))->compose();

        $this->assertGreaterThan(0, strpos($composed, 'First section'));
        $this->assertTrue(
            strpos($composed, 'First section') < strpos($composed, 'Second section'),
            'Guidelines must be ordered by filename so numeric prefixes control sequence',
        );
    }

    public function testComposerAppendsProjectCustomGuidelines(): void
    {
        $project = $this->tempDir('project');
        $this->writeFile($project.'/.ai/guidelines/team.md', '## Our team rules');

        $composed = (new GuidelineComposer($project, $this->guidelineSource()))
            ->compose(['.ai/guidelines']);

        $this->assertStringContainsString('Our team rules', $composed);
        $this->assertTrue(
            strpos($composed, 'Second section') < strpos($composed, 'Our team rules'),
            'Custom guidelines should come after bundled ones so they win on conflict',
        );
    }

    public function testComposerIgnoresMissingCustomDirectory(): void
    {
        $composed = (new GuidelineComposer($this->tempDir(), $this->guidelineSource()))
            ->compose(['.ai/does-not-exist']);

        $this->assertStringContainsString('First section', $composed);
    }

    public function testWriteCreatesTheGuidelinesFile(): void
    {
        $project  = $this->tempDir('project');
        $composer = new GuidelineComposer($project, $this->guidelineSource());

        $this->assertTrue($composer->write($this->agent(), $composer->compose()));
        $this->assertFileExists($project.'/CLAUDE.md');
        $this->assertStringContainsString('First section', (string) file_get_contents($project.'/CLAUDE.md'));
    }

    public function testWritePreservesPreExistingHandWrittenContent(): void
    {
        $project = $this->tempDir('project');
        file_put_contents($project.'/CLAUDE.md', "# My own notes\n\nDo not delete this line.\n");

        $composer = new GuidelineComposer($project, $this->guidelineSource());
        $composer->write($this->agent(), $composer->compose());

        $contents = (string) file_get_contents($project.'/CLAUDE.md');

        $this->assertStringContainsString('Do not delete this line.', $contents);
        $this->assertStringContainsString('First section', $contents);
    }

    public function testRewriteReplacesOnlyTheManagedBlock(): void
    {
        $project = $this->tempDir('project');
        file_put_contents($project.'/CLAUDE.md', "# Mine\n\nKeep me.\n");

        $source   = $this->guidelineSource();
        $composer = new GuidelineComposer($project, $source);
        $composer->write($this->agent(), $composer->compose());

        // Simulate a package upgrade changing the bundled guidelines.
        file_put_contents($source.'/00-first.md', '## Replacement section');
        $composer->write($this->agent(), $composer->compose());

        $contents = (string) file_get_contents($project.'/CLAUDE.md');

        $this->assertStringContainsString('Keep me.', $contents);
        $this->assertStringContainsString('Replacement section', $contents);
        $this->assertStringNotContainsString('First section', $contents);
        $this->assertSame(1, substr_count($contents, 'codeigniter-boost:guidelines:start'));
        $this->assertSame(1, substr_count($contents, 'codeigniter-boost:guidelines:end'));
    }

    public function testRepeatedWritesDoNotGrowTheFileUnboundedly(): void
    {
        $project  = $this->tempDir('project');
        $composer = new GuidelineComposer($project, $this->guidelineSource());
        $composed = $composer->compose();

        $composer->write($this->agent(), $composed);
        $afterFirst = (string) file_get_contents($project.'/CLAUDE.md');

        $composer->write($this->agent(), $composed);
        $composer->write($this->agent(), $composed);
        $afterThird = (string) file_get_contents($project.'/CLAUDE.md');

        $this->assertSame($afterFirst, $afterThird, 'Writing identical guidelines repeatedly must be a no-op');
    }

    private function skillSource(): string
    {
        $dir = $this->tempDir('skills');
        mkdir($dir.'/demo-skill', 0777, true);
        file_put_contents($dir.'/demo-skill/SKILL.md', "---\nname: demo-skill\n---\nBundled body");
        mkdir($dir.'/other-skill', 0777, true);
        file_put_contents($dir.'/other-skill/SKILL.md', "---\nname: other-skill\n---\nBody");

        return $dir;
    }

    public function testSkillsAreInstalledIntoTheAgentDirectory(): void
    {
        $project   = $this->tempDir('project');
        $installer = new SkillInstaller($project, $this->skillSource());

        $installed = $installer->install($this->agent());

        $this->assertCount(2, $installed);
        $this->assertContains('demo-skill', $installed);
        $this->assertFileExists($project.'/.claude/skills/demo-skill/SKILL.md');
        $this->assertStringContainsString(
            'Bundled body',
            (string) file_get_contents($project.'/.claude/skills/demo-skill/SKILL.md'),
        );
    }

    public function testManagedSkillsAreRefreshedOnReinstall(): void
    {
        $project   = $this->tempDir('project');
        $source    = $this->skillSource();
        $installer = new SkillInstaller($project, $source);

        $installer->install($this->agent());

        file_put_contents($source.'/demo-skill/SKILL.md', "---\nname: demo-skill\n---\nUpdated body");
        $installer->install($this->agent());

        $this->assertStringContainsString(
            'Updated body',
            (string) file_get_contents($project.'/.claude/skills/demo-skill/SKILL.md'),
        );
    }

    public function testUserCustomizedSkillIsNeverOverwritten(): void
    {
        $project   = $this->tempDir('project');
        $installer = new SkillInstaller($project, $this->skillSource());
        $installer->install($this->agent());

        // Taking ownership = deleting the marker file, as the marker explains.
        $skillDir = $project.'/.claude/skills/demo-skill';
        unlink($skillDir.'/.boost-managed');
        file_put_contents($skillDir.'/SKILL.md', 'MY OWN CONTENT');

        $installed = $installer->install($this->agent());

        $this->assertSame('MY OWN CONTENT', (string) file_get_contents($skillDir.'/SKILL.md'));
        $this->assertNotContains('demo-skill', $installed);
        $this->assertContains('demo-skill', $installer->lastSkipped());
    }

    public function testProjectSkillOverridesBundledSkillOfTheSameName(): void
    {
        $project = $this->tempDir('project');
        $this->writeFile($project.'/.ai/skills/demo-skill/SKILL.md', 'PROJECT VERSION');

        $installer = new SkillInstaller($project, $this->skillSource());
        $installer->install($this->agent(), ['.ai/skills']);

        $this->assertStringContainsString(
            'PROJECT VERSION',
            (string) file_get_contents($project.'/.claude/skills/demo-skill/SKILL.md'),
        );
    }

    public function testMcpConfigIsWrittenRelativeToTheProjectRootNotTheCwd(): void
    {
        // Regression test: `spark` chdir()s into public/ before commands run, so
        // resolving the agent's relative config path against the cwd used to
        // write .mcp.json into public/.
        $project = $this->tempDir('project');
        mkdir($project.'/public');

        $originalCwd = getcwd();
        chdir($project.'/public');

        try {
            $this->agent()->installMcp($project, 'codeigniter-boost', 'php', ['spark', 'boost:mcp', '--no-header']);
        } finally {
            if (is_string($originalCwd)) {
                chdir($originalCwd);
            }
        }

        $this->assertFileExists($project.'/.testagent/mcp.json');
        $this->assertFalse(
            is_file($project.'/public/.testagent/mcp.json'),
            'Config must not be written into public/',
        );
    }

    public function testEveryShippedAgentHasDistinctIdentityAndSanePaths(): void
    {
        $names = [];

        foreach (Factory::all() as $agent) {
            $names[] = $agent->name();

            $this->assertNotSame('', $agent->displayName(), $agent->name().' needs a display name');
            $this->assertNotSame('', $agent->guidelinesPath(), $agent->name().' needs a guidelines path');
            $this->assertNotSame('', $agent->skillsPath(), $agent->name().' needs a skills path');

            foreach ([$agent->guidelinesPath(), $agent->skillsPath(), $agent->mcpConfigPath() ?? 'x'] as $path) {
                $this->assertFalse(
                    str_starts_with($path, '/') || str_contains($path, '..'),
                    $agent->name().' paths must be project-relative and must not traverse: '.$path,
                );
            }
        }

        $this->assertSame(count($names), count(array_unique($names)), 'Agent names must be unique');
    }

    public function testFactoryFindsAgentsByNameAndReturnsNullOtherwise(): void
    {
        $this->assertNotNull(Factory::find('claude_code'));
        $this->assertSame('claude_code', Factory::find('claude_code')->name());
        $this->assertNull(Factory::find('not_a_real_agent'));
    }

    public function testCodexAndAntigravityAreNotConfusedByTheSharedAgentsDirectory(): void
    {
        // Regression test: Codex writes skills to .agents/skills, which used to
        // make every Codex project look like an Antigravity project too.
        $project = $this->tempDir('project');
        mkdir($project.'/.agents/skills', 0777, true);

        $this->assertFalse(
            Factory::find('antigravity')->detectInProject($project),
            'Antigravity must not be detected purely from .agents/',
        );
    }

    public function testClaudeCodeIsDetectedFromItsOwnMarkers(): void
    {
        $project = $this->tempDir('project');
        mkdir($project.'/.claude');

        $detected = array_map(
            static fn (Agent $agent): string => $agent->name(),
            Factory::detected($project),
        );

        $this->assertContains('claude_code', $detected);
    }
}
