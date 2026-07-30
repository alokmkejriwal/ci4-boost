<?php

declare(strict_types=1);

namespace CodeIgniterBoost\Boost\Install;

use CodeIgniterBoost\Boost\Install\Agents\Agent;

/**
 * Copies bundled (and custom) SKILL.md folders into an agent's skills
 * directory. Skills are opt-in, on-demand context, so unlike guidelines
 * we simply copy whole folders and never touch a folder the user already
 * customized (a `.boost-managed` marker file tells us it's safe to
 * overwrite).
 */
class SkillInstaller
{
    protected const MARKER_FILE = '.boost-managed';

    /**
     * @var list<string>
     */
    protected array $skipped = [];

    public function __construct(
        protected string $basePath,
        protected string $bundledSkillsPath,
        protected ?VendorResources $vendor = null,
    ) {
    }

    /**
     * @param list<string> $customPaths
     * @return list<string> names of skills installed/updated
     */
    public function install(Agent $agent, array $customPaths = []): array
    {
        $this->skipped = [];

        $destRoot = rtrim($this->basePath, '/\\').DIRECTORY_SEPARATOR
            .ltrim($agent->skillsPath(), '/\\');

        if (! is_dir($destRoot) && ! mkdir($destRoot, 0755, true) && ! is_dir($destRoot)) {
            return [];
        }

        $installed = [];

        foreach ($this->skillSources($customPaths) as $skillName => $sourceDir) {
            $destDir = $destRoot.DIRECTORY_SEPARATOR.$skillName;

            if (is_dir($destDir) && ! is_file($destDir.DIRECTORY_SEPARATOR.self::MARKER_FILE)) {
                // Someone edited this by hand (the marker is gone), so it's
                // theirs now — never clobber it.
                $this->skipped[] = $skillName;

                continue;
            }

            $this->copyDir($sourceDir, $destDir);
            file_put_contents(
                $destDir.DIRECTORY_SEPARATOR.self::MARKER_FILE,
                "Managed by `php spark boost:update`.\n"
                ."Delete this file to take ownership of the folder and stop it being overwritten.\n",
            );
            $installed[] = $skillName;
        }

        sort($installed);

        return $installed;
    }

    /**
     * Skills left untouched by the last install() because the user had
     * customized them.
     *
     * @return list<string>
     */
    public function lastSkipped(): array
    {
        return $this->skipped;
    }

    /**
     * @param list<string> $customPaths
     * @return array<string, string> skill name => absolute source directory
     */
    protected function skillSources(array $customPaths): array
    {
        $sources = [];

        foreach (glob(rtrim($this->bundledSkillsPath, '/\\').DIRECTORY_SEPARATOR.'*', GLOB_ONLYDIR) ?: [] as $dir) {
            $sources[basename($dir)] = $dir;
        }

        // Skills shipped by other Composer packages (resources/boost/skills/*)
        // override bundled ones of the same name...
        foreach ($this->vendor?->skillDirs() ?? [] as $name => $dir) {
            $sources[$name] = $dir;
        }

        // ...and the project's own skills are merged last, so they beat both.
        foreach ($customPaths as $customPath) {
            $dir = rtrim($this->basePath, '/\\').DIRECTORY_SEPARATOR.ltrim($customPath, '/\\');

            foreach (glob($dir.DIRECTORY_SEPARATOR.'*', GLOB_ONLYDIR) ?: [] as $skillDir) {
                $sources[basename($skillDir)] = $skillDir;
            }
        }

        ksort($sources);

        return $sources;
    }

    protected function copyDir(string $source, string $dest): void
    {
        if (! is_dir($dest) && ! mkdir($dest, 0755, true) && ! is_dir($dest)) {
            return;
        }

        foreach (scandir($source) ?: [] as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }

            $sourcePath = $source.DIRECTORY_SEPARATOR.$item;
            $destPath   = $dest.DIRECTORY_SEPARATOR.$item;

            if (is_dir($sourcePath)) {
                $this->copyDir($sourcePath, $destPath);
            } else {
                copy($sourcePath, $destPath);
            }
        }
    }
}
