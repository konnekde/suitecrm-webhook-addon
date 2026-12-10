<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

// Usage: php import_subscriptions.php <file>|-   A dash reads the document from the standard input.
/** @var list<string> $argv */
global $argv;
$source = $argv[1] ?? '';
if ($source === '') {
    fwrite(STDERR, "Usage: php import_subscriptions.php <file>|-  (- reads the standard input)\n");
    exit(1);
}
if ($source === '-') {
    $source = 'php://stdin';
} elseif (!str_starts_with($source, '/')) {
    $source = getcwd() . '/' . $source;
}
if ($source !== 'php://stdin' && !is_readable($source)) {
    fwrite(STDERR, 'Cannot read ' . $source . "\n");
    exit(1);
}

chdir(dirname(__DIR__, 3));
define('sugarEntry', true);
require_once 'include/entryPoint.php';

/** @var User $systemUser */
$systemUser = BeanFactory::newBean('Users');
$systemUser->getSystemUser();
$GLOBALS['current_user'] = $systemUser;

require_once __DIR__ . '/KonnekWebhooksSubscriptionBackup.php';

try {
    $result = KonnekWebhooksSubscriptionBackup::import(
        json_decode((string) file_get_contents($source), true, 512, JSON_THROW_ON_ERROR)
    );
} catch (JsonException $e) {
    fwrite(STDERR, 'the file is not JSON: ' . $e->getMessage() . "\n");
    exit(1);
} catch (InvalidArgumentException $e) {
    fwrite(STDERR, $e->getMessage() . "\n");
    exit(1);
}
fwrite(STDOUT, 'created ' . $result['created'] . ', skipped ' . $result['skipped'] . "\n");
