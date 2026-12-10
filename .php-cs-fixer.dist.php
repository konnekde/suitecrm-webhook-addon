<?php

declare(strict_types=1);

// Owns the layout of every PHP file; PHPStan and PHPMD own what the code does. PER Coding Style 3.0 is the newest set
// this php-cs-fixer offers. SuiteCRM 8.10 runs PHP 8.2 to 8.4 (https://docs.suitecrm.com/8.x/admin/compatibility-matrix/),
// so the migration set stops at 8.2: nothing newer may be written into the add-on.
// declare(strict_types=1) is not here but in .php-cs-fixer.strict-types.php, which skips the files SuiteCRM merges.
return (new PhpCsFixer\Config())
    ->setRiskyAllowed(true)
    ->setCacheFile(__DIR__ . '/target/.php-cs-fixer.cache')
    ->setRules([
        '@PER-CS3x0' => true,
        '@PHP8x2Migration' => true,
        'no_unused_imports' => true,
        'ordered_imports' => ['sort_algorithm' => 'alpha'],
        'no_useless_else' => true,
        'no_superfluous_elseif' => true,
        'single_quote' => true,
    ])
    ->setFinder(
        (new PhpCsFixer\Finder())
            ->in([__DIR__ . '/suitecrm-webhooks', __DIR__ . '/tests'])
            ->name('*.php')
    );
