<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

// Usage: php export_subscriptions.php [file]. Without a file the document goes to the standard output.
/** @var list<string> $argv */
global $argv;
$target = $argv[1] ?? null;
if ($target !== null && !str_starts_with($target, '/')) {
    $target = getcwd() . '/' . $target;
}

chdir(dirname(__DIR__, 3));
define('sugarEntry', true);
require_once 'include/entryPoint.php';

/** @var User $systemUser */
$systemUser = BeanFactory::newBean('Users');
$systemUser->getSystemUser();
$GLOBALS['current_user'] = $systemUser;

require_once __DIR__ . '/KonnekWebhooksSubscriptionBackup.php';

$document = KonnekWebhooksSubscriptionBackup::export();
$json = json_encode($document, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR) . "\n";
if ($target === null) {
    fwrite(STDERR, "The output holds live keys and signing secrets: keep it like a password.\n");
    fwrite(STDOUT, $json);
    exit(0);
}
// Created and set to 0600 before a secret is written into it, so that nobody else can read the secrets.
umask((int) octdec('177'));
if (!touch($target) || !chmod($target, (int) octdec('600')) || file_put_contents($target, $json) === false) {
    fwrite(STDERR, 'Cannot write ' . $target . "\n");
    exit(1);
}
fwrite(STDERR, $target . " holds live keys and signing secrets: keep it like a password and delete it after use.\n");
fwrite(STDOUT, 'Exported ' . count($document['subscriptions']) . ' subscription(s) to ' . $target . "\n");
