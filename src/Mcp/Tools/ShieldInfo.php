<?php

declare(strict_types=1);

namespace CodeIgniterBoost\Boost\Mcp\Tools;

use CodeIgniterBoost\Boost\Mcp\BaseTool;
use CodeIgniterBoost\Boost\Support\Redactor;
use Throwable;

class ShieldInfo extends BaseTool
{
    public function name(): string
    {
        return 'shield_info';
    }

    public function description(): string
    {
        return 'Read CodeIgniter Shield\'s auth configuration (app/Config/Auth.php and AuthGroups.php) if the '
            .'codeigniter4/shield package is installed: default authenticator, auth chain, registration and '
            .'session settings, and the groups/permissions matrix. Returns installed=false when Shield is not '
            .'present — check that first rather than assuming Shield conventions apply to this project.';
    }

    /**
     * @param array<string, mixed> $arguments
     * @return array<string, mixed>
     */
    public function handle(array $arguments): array
    {
        if (! class_exists('CodeIgniter\\Shield\\Config\\Auth') && ! class_exists('Config\\Auth')) {
            return [
                'installed' => false,
                'message'   => 'CodeIgniter Shield is not installed in this project.',
            ];
        }

        $result = ['installed' => true];

        foreach (['Auth' => 'auth', 'AuthGroups' => 'auth_groups', 'AuthToken' => 'auth_token'] as $configName => $key) {
            if (! class_exists('Config\\'.$configName)) {
                continue;
            }

            try {
                $config = config($configName);

                if (! is_object($config)) {
                    continue;
                }

                $result[$key] = Redactor::redactArray(get_object_vars($config));
            } catch (Throwable $e) {
                $result[$key] = ['error' => $e->getMessage()];
            }
        }

        return $result;
    }
}
