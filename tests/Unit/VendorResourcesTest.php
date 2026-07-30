<?php

declare(strict_types=1);

namespace CodeIgniterBoost\Boost\Tests\Unit;

use CodeIgniterBoost\Boost\Install\Agents\Agent;
use CodeIgniterBoost\Boost\Install\GuidelineComposer;
use CodeIgniterBoost\Boost\Install\SkillInstaller;
use CodeIgniterBoost\Boost\Install\VendorResources;
use CodeIgniterBoost\Boost\Tests\Support\TestCase;

/**
 * Third-party package discovery: other Composer packages can ship
 * resources/boost/guidelines/*.md and resources/boost/skills/&#42;/SKILL.md,
 * and Boost picks them up from vendor/ — mirroring Laravel Boost's
 * third-party guideline/skill support.
 */
final class VendorResourcesTest extends TestCase
{
    private function agent(): Agent
    {
        return new class () extends Agent {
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

            public function guidelinesPath(): string
            {
                return 'CLAUDE.md';
            }

            public function skillsPath(): string
            {
                return '.claude/skills';
            }
        };
    }

    /**
     * Build a project with a vendor/ tree the way Composer 2 lays it out.
     *
     * @param bool $withInstalledJson whether to write vendor/composer/installed.json
     */
    private function projectWithVendorPackage(bool $withInstalledJson = true): string
    {
        $project = $this->tempDir('project');

        $pkg = $project.'/vendor/acme/ci4-payments';
        $this->writeFile(
            $pkg.'/resources/boost/guidelines/90-acme-payments.md',
            '## Acme Payments conventions from vendor',
        );
        $this->writeFile(
            $pkg.'/resources/boost/skills/acme-payments/SKILL.md',
            "---\nname: acme-payments\n---\nVendor skill body",
        );

        // A package without boost resources, to prove it is ignored.
        $this->writeFile($project.'/vendor/other/lib/composer.json', '{}');

        if ($withInstalledJson) {
            // install-path is relative to vendor/composer/, as Composer writes it.
            $this->writeFile(
                $project.'/vendor/composer/installed.json',
                (string) json_encode([
                    'packages' => [
                        ['name' => 'acme/ci4-payments', 'install-path' => '../acme/ci4-payments'],
                        ['name' => 'other/lib', 'install-path' => '../other/lib'],
                    ],
                ]),
            );
        }

        return $project;
    }

    public function testDiscoversGuidelinesAndSkillsViaInstalledJson(): void
    {
        $vendor = new VendorResources($this->projectWithVendorPackage());

        $guidelines = $vendor->guidelineFiles();
        $this->assertCount(1, $guidelines);
        $this->assertStringContainsString('90-acme-payments.md', $guidelines[0]);

        $skills = $vendor->skillDirs();
        $this->assertArrayHasKey('acme-payments', $skills);

        $this->assertSame(['acme/ci4-payments'], $vendor->contributingPackages());
    }

    public function testFallsBackToDirectoryScanWithoutInstalledJson(): void
    {
        $vendor = new VendorResources($this->projectWithVendorPackage(withInstalledJson: false));

        $this->assertCount(1, $vendor->guidelineFiles());
        $this->assertArrayHasKey('acme-payments', $vendor->skillDirs());
    }

    public function testProjectWithoutVendorDirectoryYieldsNothing(): void
    {
        $vendor = new VendorResources($this->tempDir('empty-project'));

        $this->assertSame([], $vendor->guidelineFiles());
        $this->assertSame([], $vendor->skillDirs());
        $this->assertSame([], $vendor->contributingPackages());
    }

    public function testCorruptInstalledJsonFallsBackInsteadOfCrashing(): void
    {
        $project = $this->projectWithVendorPackage(withInstalledJson: false);
        $this->writeFile($project.'/vendor/composer/installed.json', '{not valid json');

        $vendor = new VendorResources($project);

        $this->assertCount(1, $vendor->guidelineFiles());
    }

    public function testVendorGuidelinesAppearInComposedOutput(): void
    {
        $project = $this->projectWithVendorPackage();

        $bundled = $this->tempDir('bundled');
        $this->writeFile($bundled.'/00-core.md', '## Bundled core');

        $composer = new GuidelineComposer($project, $bundled, new VendorResources($project));
        $composed = $composer->compose();

        $this->assertStringContainsString('Bundled core', $composed);
        $this->assertStringContainsString('Acme Payments conventions from vendor', $composed);
    }

    public function testProjectGuidelineOverridesBundledFileOfSameName(): void
    {
        // Laravel Boost's override semantics: matching filename replaces the
        // bundled content at its original position instead of duplicating it.
        $project = $this->tempDir('project');
        $this->writeFile($project.'/.ai/guidelines/10-database.md', '## OUR database rules');

        $bundled = $this->tempDir('bundled');
        $this->writeFile($bundled.'/00-core.md', '## Bundled core');
        $this->writeFile($bundled.'/10-database.md', '## BUNDLED database rules');
        $this->writeFile($bundled.'/20-models.md', '## Bundled models');

        $composed = (new GuidelineComposer($project, $bundled))->compose(['.ai/guidelines']);

        $this->assertStringContainsString('OUR database rules', $composed);
        $this->assertStringNotContainsString('BUNDLED database rules', $composed);
        // Replacement keeps the original slot: core, then database, then models.
        $this->assertTrue(
            strpos($composed, 'Bundled core') < strpos($composed, 'OUR database rules')
            && strpos($composed, 'OUR database rules') < strpos($composed, 'Bundled models'),
            'Overridden section must keep its original position',
        );
    }

    public function testProjectGuidelineOverridesVendorGuidelineOfSameName(): void
    {
        $project = $this->projectWithVendorPackage();
        $this->writeFile($project.'/.ai/guidelines/90-acme-payments.md', '## Project override of vendor');

        $bundled = $this->tempDir('bundled');
        $this->writeFile($bundled.'/00-core.md', '## Bundled core');

        $composed = (new GuidelineComposer($project, $bundled, new VendorResources($project)))
            ->compose(['.ai/guidelines']);

        $this->assertStringContainsString('Project override of vendor', $composed);
        $this->assertStringNotContainsString('conventions from vendor', $composed);
    }

    public function testVendorSkillsAreInstalledForAgents(): void
    {
        $project = $this->projectWithVendorPackage();

        $bundled = $this->tempDir('bundled-skills');
        $this->writeFile($bundled.'/demo-skill/SKILL.md', 'Bundled skill');

        $installer = new SkillInstaller($project, $bundled, new VendorResources($project));
        $installed = $installer->install($this->agent());

        $this->assertContains('demo-skill', $installed);
        $this->assertContains('acme-payments', $installed);
        $this->assertStringContainsString(
            'Vendor skill body',
            (string) file_get_contents($project.'/.claude/skills/acme-payments/SKILL.md'),
        );
    }

    public function testProjectSkillBeatsVendorSkillOfSameName(): void
    {
        $project = $this->projectWithVendorPackage();
        $this->writeFile($project.'/.ai/skills/acme-payments/SKILL.md', 'PROJECT skill wins');

        $installer = new SkillInstaller($project, $this->tempDir('bundled-skills'), new VendorResources($project));
        $installer->install($this->agent(), ['.ai/skills']);

        $this->assertStringContainsString(
            'PROJECT skill wins',
            (string) file_get_contents($project.'/.claude/skills/acme-payments/SKILL.md'),
        );
    }

    public function testGuidelineContainingRegexReplacementTokensSurvivesWrite(): void
    {
        // Regression guard for the preg_replace '$1'/backslash pitfall: PHP
        // code samples in guidelines are full of $variables.
        $project = $this->tempDir('project');
        file_put_contents($project.'/CLAUDE.md', "# Mine\n");

        $bundled = $this->tempDir('bundled');
        $this->writeFile($bundled.'/00-code.md', 'Use `$model->find($1)` and C:\\paths\\too');

        $composer = new GuidelineComposer($project, $bundled);
        $composer->write($this->agent(), $composer->compose());
        // Second write exercises the marker-replacement branch.
        $composer->write($this->agent(), $composer->compose());

        $contents = (string) file_get_contents($project.'/CLAUDE.md');

        $this->assertStringContainsString('$model->find($1)', $contents);
        $this->assertStringContainsString('C:\\paths\\too', $contents);
    }
}
