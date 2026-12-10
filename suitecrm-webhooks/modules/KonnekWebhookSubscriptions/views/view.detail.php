<?php
if (!defined('sugarEntry') || !sugarEntry) {
    die('Not A Valid Entry Point');
}

class KonnekWebhookSubscriptionsViewDetail extends ViewDetail
{
    private const MODULE = 'KonnekWebhookSubscriptions';

    /** Above the subscription: what its test message came to, and an administrator's button to send one. */
    public function display()
    {
        if (isset($this->view_object_map['konnek_test_result'])) {
            echo '<p id="test_result">' . $this->e($this->view_object_map['konnek_test_result']) . '</p>';
        }
        if (is_admin($GLOBALS['current_user'])) {
            echo '<form method="post" action="index.php">'
                . '<input type="hidden" name="module" value="' . self::MODULE . '">'
                . '<input type="hidden" name="action" value="send_test">'
                . '<input type="hidden" name="record" value="' . $this->e($this->bean->id) . '">'
                . '<button type="submit" id="send_test">' . $this->e(translate('LBL_SEND_TEST', self::MODULE))
                . '</button></form>';
        }
        parent::display();
    }

    /** SuiteCRM names the record in the title for its DetailView action only; the test message page needs it too. */
    protected function _getModuleTitleParams($browserTitle = false)
    {
        $params = parent::_getModuleTitleParams($browserTitle);
        if ($this->action !== 'DetailView') {
            $params[] = $this->bean->get_summary_text();
        }

        return $params;
    }

    private function e($text)
    {
        return htmlspecialchars((string) $text, ENT_QUOTES, 'UTF-8');
    }
}
