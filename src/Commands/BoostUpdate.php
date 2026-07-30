<?php

declare(strict_types=1);

namespace CodeIgniterBoost\Boost\Commands;

use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;
use CodeIgniterBoost\Boost\Boost;
use CodeIgniterBoost\Boost\Install\Agents\Factory;
use CodeIgniterBoost\Boost\Install\GuidelineComposer;
use CodeIgniterBoost\Boost\Install\SkillInstaller;
use CodeIgniterBoost\Boost\Install\VendorResources;
use CodeIgniterBoost\Boost\Support\BoostConfig;

/**
 * php spark boost:update
 *
 * Regenerates guidelines and skills for every agent already configured in this
 * project, picking up newly added custom guidelines/skills or an upgraded
 * package. Deliberately does not touch MCP server configuration — re-run
 * boost:install for that.
 */
class BoostUpdate extends BaseCommand
{
    protected $group       = 'Boost';
    protected $name        = 'boost:update';
    protected $description = 'Refresh Boost guidelines and skills for already-configured agents.';
    protected $usage       = 'boost:update';

    public function run(array $params): int
    {
        $basePath = Boost::basePath();
        $agents   = Factory::detected($basePath);

        if ($agents === []) {
            CLI::error('No configured agents detected. Run "php spark boost:install" first.');

            return EXIT_ERROR;
        }

        $config = BoostConfig::get();
        $vendor = new VendorResources($basePath);

        $composer = new GuidelineComposer($basePath, Boost::resourcePath('guidelines'), $vendor);
        $composed = $composer->compose($config->customGuidelinePaths);

        $installer = new SkillInstaller($basePath, Boost::resourcePath('skills'), $vendor);

        $contributors = $vendor->contributingPackages();

        if ($contributors !== []) {
            CLI::write('Including resources from: '.implode(', ', $contributors), 'dark_gray');
        }

        $writtenGuidelines = [];

        foreach ($agents as $agent) {
            $path = $agent->guidelinesPath();

            if (! isset($writtenGuidelines[$path])) {
                $composer->write($agent, $composed);
                $writtenGuidelines[$path] = true;
            }

            $installed = $installer->install($agent, $config->customSkillPaths);
            $skipped   = $installer->lastSkipped();

            $message = sprintf(
                '[ok] %s: guidelines refreshed, %d skill(s) updated',
                $agent->displayName(),
                count($installed),
            );

            if ($skipped !== []) {
                $message .= sprintf(', %d left alone (customized)', count($skipped));
            }

            CLI::write($message, 'green');
        }

        return EXIT_SUCCESS;
    }
}
