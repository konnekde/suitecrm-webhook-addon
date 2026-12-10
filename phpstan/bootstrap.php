<?php

declare(strict_types=1);

// SuiteCRM's include path is its root, where the Module Loader copies include/ to custom/include/konnek_webhooks.
// check.sh links that place into target/suitecrm-root, so that PHPStan finds the files the add-on require_once's.
set_include_path(implode(PATH_SEPARATOR, [
    get_include_path(),
    dirname(__DIR__) . '/target/suitecrm-root',
    dirname(__DIR__) . '/target/suitecrm-legacy',
]));
