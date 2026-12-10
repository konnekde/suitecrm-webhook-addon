<?php

declare(strict_types=1);

// declare(strict_types=1) in every file that is only ever loaded as a whole: the classes, controllers, views, scripts
// and the tests. Not in what SuiteCRM reads as data or glues into one file with others (vardefs, metadata, language
// strings, the Module Loader's manifest and administration entry): a declare in the middle of a glued file is a fatal
// error, so this config skips them. The layout rules are the other config's.
$config = require __DIR__ . '/.php-cs-fixer.dist.php';

return $config
    ->setCacheFile(__DIR__ . '/target/.php-cs-fixer.strict-types.cache')
    ->setRules(['declare_strict_types' => true])
    ->setFinder(
        (new PhpCsFixer\Finder())
            ->in([__DIR__ . '/suitecrm-webhooks', __DIR__ . '/tests'])
            ->name('*.php')
            ->notPath(['#^(manifest\.php|administration/)#', '#(^|/)(language|metadata)/#', '#(^|/)vardefs\.php$#'])
    );
