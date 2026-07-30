<?php

declare(strict_types=1);

namespace CodeIgniterBoost\Boost\Mcp\Tools;

use CodeIgniterBoost\Boost\Mcp\BaseTool;
use ReflectionClass;
use ReflectionMethod;
use Throwable;

class ValidationRuleList extends BaseTool
{
    /**
     * Properties on Config\Validation that are not rule groups.
     *
     * @var list<string>
     */
    protected const NON_GROUP_PROPERTIES = ['ruleSets', 'templates'];

    public function name(): string
    {
        return 'validation_rule_list';
    }

    public function description(): string
    {
        return 'List named validation rule groups declared in app/Config/Validation.php (used via '
            .'$validation->run($data, "groupName")), plus every registered rule-set class and the custom '
            .'rule methods each provides. Check this before adding a rule group or custom rule so you '
            .'extend the existing set instead of duplicating it.';
    }

    /**
     * @param array<string, mixed> $arguments
     * @return array<string, mixed>
     */
    public function handle(array $arguments): array
    {
        try {
            $config = config('Validation');
        } catch (Throwable $e) {
            return ['error' => 'Could not read Validation config: '.$e->getMessage()];
        }

        if (! is_object($config)) {
            return ['error' => 'app/Config/Validation.php could not be loaded.'];
        }

        $groups = [];

        foreach (get_object_vars($config) as $name => $value) {
            if (in_array($name, self::NON_GROUP_PROPERTIES, true) || ! is_array($value) || $value === []) {
                continue;
            }

            // A rule group maps field names to rules, so its keys are strings.
            // A list (sequential integer keys) is something else.
            if (array_is_list($value)) {
                continue;
            }

            $groups[$name] = $value;
        }

        return [
            'rule_groups' => $groups,
            'rule_sets'   => $this->ruleSets($config->ruleSets ?? []),
        ];
    }

    /**
     * @param array<int|string, mixed> $ruleSets
     * @return array<string, list<string>|string>
     */
    protected function ruleSets(array $ruleSets): array
    {
        $out = [];

        foreach ($ruleSets as $ruleSet) {
            $class = is_object($ruleSet) ? $ruleSet::class : (string) $ruleSet;

            if (! class_exists($class)) {
                $out[$class] = 'class not found';

                continue;
            }

            try {
                $reflection = new ReflectionClass($class);
                $methods    = [];

                foreach ($reflection->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
                    if ($method->isConstructor() || $method->isStatic()) {
                        continue;
                    }

                    $methods[] = $method->getName();
                }

                sort($methods);
                $out[$class] = $methods;
            } catch (Throwable $e) {
                $out[$class] = 'could not reflect: '.$e->getMessage();
            }
        }

        return $out;
    }
}
