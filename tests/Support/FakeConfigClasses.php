<?php

declare(strict_types=1);

namespace Config;

use CodeIgniter\Config\BaseConfig;

/**
 * Stand-in Config\* classes for the simulated CodeIgniter environment.
 *
 * Only loaded when the real framework is absent (see FakeCodeIgniter.php), so
 * these can never shadow a real application's config classes.
 */
if (! class_exists(Database::class, false)) {
    #[\AllowDynamicProperties]
    class Database extends BaseConfig
    {
        public string $defaultGroup = 'default';

        /** @var array<string, mixed> */
        public array $default = [];
    }
}

if (! class_exists(Email::class, false)) {
    #[\AllowDynamicProperties]
    class Email extends BaseConfig
    {
    }
}

if (! class_exists(Filters::class, false)) {
    #[\AllowDynamicProperties]
    class Filters extends BaseConfig
    {
        /** @var array<string, mixed> */
        public array $aliases = [];

        /** @var array<string, mixed> */
        public array $globals = [];

        /** @var array<string, mixed> */
        public array $methods = [];

        /** @var array<string, mixed> */
        public array $filters = [];
    }
}

if (! class_exists(Validation::class, false)) {
    #[\AllowDynamicProperties]
    class Validation extends BaseConfig
    {
        /** @var list<string> */
        public array $ruleSets = [];

        /** @var array<string, string> */
        public array $templates = [];
    }
}
