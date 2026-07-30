<?php

declare(strict_types=1);

namespace CodeIgniterBoost\Boost\Install;

/**
 * Discovers guidelines and skills shipped by OTHER Composer packages.
 *
 * Mirroring Laravel Boost's third-party support: a package author adds
 *
 *     resources/boost/guidelines/*.md
 *     resources/boost/skills/{skill-name}/SKILL.md
 *
 * to their package, and when a user of that package runs `boost:install` or
 * `boost:update`, those resources are picked up automatically — so e.g. a
 * CI4 payments library can teach every user's agent its own conventions.
 *
 * Discovery reads vendor/composer/installed.json (written by every Composer 2
 * install) rather than shelling out to Composer, with a directory-glob
 * fallback, so it works even where the composer binary isn't available.
 */
class VendorResources
{
    /**
     * @var list<string>|null memoized package roots containing resources/boost
     */
    protected ?array $packageRoots = null;

    public function __construct(protected string $basePath)
    {
    }

    /**
     * Guideline markdown files contributed by vendor packages, ordered by
     * package then filename so output is deterministic.
     *
     * @return list<string> absolute file paths
     */
    public function guidelineFiles(): array
    {
        $files = [];

        foreach ($this->packagesWithBoostResources() as $root) {
            $dir = $root.DIRECTORY_SEPARATOR.'guidelines';

            if (! is_dir($dir)) {
                continue;
            }

            $found = glob($dir.DIRECTORY_SEPARATOR.'*.md') ?: [];
            sort($found);

            foreach ($found as $file) {
                $files[] = $file;
            }
        }

        return $files;
    }

    /**
     * Skill folders contributed by vendor packages.
     *
     * @return array<string, string> skill name => absolute source directory
     */
    public function skillDirs(): array
    {
        $dirs = [];

        foreach ($this->packagesWithBoostResources() as $root) {
            $skillsDir = $root.DIRECTORY_SEPARATOR.'skills';

            if (! is_dir($skillsDir)) {
                continue;
            }

            foreach (glob($skillsDir.DIRECTORY_SEPARATOR.'*', GLOB_ONLYDIR) ?: [] as $skillDir) {
                if (is_file($skillDir.DIRECTORY_SEPARATOR.'SKILL.md')) {
                    $dirs[basename($skillDir)] = $skillDir;
                }
            }
        }

        ksort($dirs);

        return $dirs;
    }

    /**
     * Human-readable summary of which packages contributed resources, for
     * boost:install output.
     *
     * @return list<string> package directory names, e.g. "acme/ci4-payments"
     */
    public function contributingPackages(): array
    {
        $vendorDir = $this->vendorDir();
        $names     = [];

        foreach ($this->packagesWithBoostResources() as $root) {
            // <vendor>/<author>/<package>/resources/boost -> author/package
            $packageDir = dirname($root, 2);
            $relative   = str_starts_with($packageDir, $vendorDir)
                ? substr($packageDir, strlen($vendorDir) + 1)
                : $packageDir;

            $names[] = str_replace('\\', '/', $relative);
        }

        sort($names);

        return array_values(array_unique($names));
    }

    /**
     * Absolute paths to each installed package's resources/boost directory.
     *
     * @return list<string>
     */
    protected function packagesWithBoostResources(): array
    {
        if ($this->packageRoots !== null) {
            return $this->packageRoots;
        }

        $roots = $this->fromInstalledJson();

        if ($roots === null) {
            $roots = $this->fromGlob();
        }

        sort($roots);

        return $this->packageRoots = $roots;
    }

    /**
     * @return list<string>|null null when installed.json is absent/unreadable
     */
    protected function fromInstalledJson(): ?array
    {
        $file = $this->vendorDir().DIRECTORY_SEPARATOR.'composer'.DIRECTORY_SEPARATOR.'installed.json';

        if (! is_file($file)) {
            return null;
        }

        $data = json_decode((string) file_get_contents($file), true);

        if (! is_array($data)) {
            return null;
        }

        // Composer 2 wraps packages in a "packages" key; Composer 1 used a
        // bare array. install-path is relative to vendor/composer/.
        $packages = $data['packages'] ?? $data;

        if (! is_array($packages)) {
            return null;
        }

        $composerDir = dirname($file);
        $roots       = [];

        foreach ($packages as $package) {
            if (! is_array($package)) {
                continue;
            }

            $installPath = $package['install-path'] ?? null;

            if (! is_string($installPath) || $installPath === '') {
                continue;
            }

            $packageRoot = realpath($composerDir.DIRECTORY_SEPARATOR.$installPath);

            if ($packageRoot === false) {
                continue;
            }

            $boostDir = $packageRoot.DIRECTORY_SEPARATOR.'resources'.DIRECTORY_SEPARATOR.'boost';

            if (is_dir($boostDir)) {
                $roots[] = $boostDir;
            }
        }

        return $roots;
    }

    /**
     * Fallback when installed.json is unavailable: scan two directory levels
     * under vendor/ (author/package).
     *
     * @return list<string>
     */
    protected function fromGlob(): array
    {
        $pattern = $this->vendorDir().DIRECTORY_SEPARATOR.'*'.DIRECTORY_SEPARATOR.'*'
            .DIRECTORY_SEPARATOR.'resources'.DIRECTORY_SEPARATOR.'boost';

        return array_values(array_filter(glob($pattern, GLOB_ONLYDIR) ?: [], 'is_dir'));
    }

    protected function vendorDir(): string
    {
        return rtrim($this->basePath, '/\\').DIRECTORY_SEPARATOR.'vendor';
    }
}
