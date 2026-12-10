<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

chdir(dirname(__DIR__, 3));
define('sugarEntry', true);
require_once 'include/entryPoint.php';

/** @var User $systemUser */
$systemUser = BeanFactory::newBean('Users');
$systemUser->getSystemUser();
$GLOBALS['current_user'] = $systemUser;

require_once 'custom/include/konnek_webhooks/KonnekWebhooksPurge.php';
require_once 'custom/include/konnek_webhooks/KonnekWebhooksSender.php';

KonnekWebhooksPurge::run();
/** @var list<string> $argv */
global $argv;
foreach (array_slice($argv, 1) as $deliveryId) {
    (new KonnekWebhooksSender())->send($deliveryId);
}
