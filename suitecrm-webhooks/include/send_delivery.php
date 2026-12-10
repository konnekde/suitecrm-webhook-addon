<?php
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

chdir(dirname(__DIR__, 3));
define('sugarEntry', true);
require_once 'include/entryPoint.php';

$GLOBALS['current_user'] = BeanFactory::newBean('Users');
$GLOBALS['current_user']->getSystemUser();

require_once 'custom/include/konnek_webhooks/KonnekWebhooksPurge.php';
require_once 'custom/include/konnek_webhooks/KonnekWebhooksSender.php';

KonnekWebhooksPurge::run();
foreach (array_slice($argv, 1) as $deliveryId) {
    (new KonnekWebhooksSender())->send($deliveryId);
}
