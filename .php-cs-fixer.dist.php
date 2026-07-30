<?php

declare(strict_types=1);

$finder = PhpCsFixer\Finder::create()
    ->in([__DIR__.'/src', __DIR__.'/tests'])
    ->name('*.php')
    // Declares classes conditionally and in the Config namespace on purpose.
    ->notName('FakeConfigClasses.php')
    ->notName('FakeCodeIgniter.php');

return (new PhpCsFixer\Config())
    ->setRiskyAllowed(true)
    ->setFinder($finder)
    ->setRules([
        '@PSR12'                     => true,
        'declare_strict_types'       => true,
        'array_syntax'               => ['syntax' => 'short'],
        'binary_operator_spaces'     => ['default' => 'single_space', 'operators' => ['=' => 'align_single_space_minimal', '=>' => 'align_single_space_minimal']],
        'no_unused_imports'          => true,
        'ordered_imports'            => ['sort_algorithm' => 'alpha'],
        'single_quote'               => true,
        'trailing_comma_in_multiline' => ['elements' => ['arrays', 'arguments']],
        'concat_space'               => ['spacing' => 'none'],
        'not_operator_with_successor_space' => true,
        'phpdoc_align'               => false,
        'php_unit_method_casing'     => false,
    ]);
