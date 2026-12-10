<?php

declare(strict_types=1);

if (!defined('sugarEntry') || !sugarEntry) {
    die('Not A Valid Entry Point');
}

class KonnekWebhookSubscriptionsViewList extends ViewList
{
    /**
     * SuiteCRM 8 shows the add-on's screens without the module menu that holds Create, so the list offers it itself;
     * with no subscription yet it also says what to do, in place of SuiteCRM's own empty-list text.
     */
    public function display(): void
    {
        echo '<a id="create_subscription" href="index.php?module=KonnekWebhookSubscriptions&amp;action=EditView'
            . '&amp;return_module=KonnekWebhookSubscriptions&amp;return_action=DetailView">'
            . htmlspecialchars(translate('LBL_CREATE', 'KonnekWebhookSubscriptions'), ENT_QUOTES, 'UTF-8')
            . '</a>';
        $db = DBManagerFactory::getInstance();
        if ((int) $db->getOne('SELECT COUNT(*) FROM konnek_webhook_subscriptions WHERE deleted = 0') === 0) {
            echo '<p id="no_subscriptions">'
                . htmlspecialchars(translate('LBL_NO_SUBSCRIPTIONS', 'KonnekWebhookSubscriptions'), ENT_QUOTES, 'UTF-8')
                . '</p>';

            return;
        }
        parent::display();
    }
}
