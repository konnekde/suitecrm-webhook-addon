<?php
if (!defined('sugarEntry') || !sugarEntry) {
    die('Not A Valid Entry Point');
}

require_once 'custom/include/konnek_webhooks/KonnekWebhooksDeliveries.php';
require_once 'custom/include/konnek_webhooks/KonnekWebhooksPurge.php';
require_once 'custom/include/konnek_webhooks/KonnekWebhooksReasons.php';

/** The deliveries as a table the administrator reads; SuiteCRM's own list view could not carry their actions. */
class KonnekWebhookDeliveriesViewList extends SugarView
{
    private const MODULE = 'KonnekWebhookDeliveries';

    private const COLUMNS = array(
        'LBL_TIME',
        'LBL_SUBSCRIPTION_ID',
        'LBL_MODULE_NAME_FIELD',
        'LBL_EVENT',
        'LBL_RECORD_ID',
        'LBL_STATUS',
        'LBL_REASON_CODE',
    );

    public function display()
    {
        KonnekWebhooksPurge::run();
        $status = in_array($_REQUEST['status'] ?? '', array('failed', 'sent'), true) ? $_REQUEST['status'] : '';
        $sending = empty($_REQUEST['sending']) ? '' : '<p id="sending_again">' . $this->label('LBL_SENDING_AGAIN') . '</p>';
        $page = max(0, (int) ($_REQUEST['page'] ?? 0));
        $rows = KonnekWebhooksDeliveries::listed($status, $page);
        echo '<h2 id="deliveries_title">' . $this->label('LBL_MODULE_TITLE') . '</h2>' . $sending;
        if (!$rows && $status === '') {
            echo '<p id="nothing_sent">' . $this->label('LBL_NOTHING_SENT_YET') . '</p>';

            return;
        }
        echo $this->filters($status)
            . '<form method="post" action="index.php"><input type="hidden" name="module" value="' . self::MODULE . '">'
            . $this->bulkButtons() . $this->table(array_slice($rows, 0, KonnekWebhooksDeliveries::PAGE_SIZE))
            . '</form>' . $this->pager($status, $page, count($rows) > KonnekWebhooksDeliveries::PAGE_SIZE);
    }

    /** Links to the previous and the next page, which keep the status the list is filtered by. */
    private function pager($status, $page, $hasNext)
    {
        $html = '<p id="pager">';
        if ($page > 0) {
            $html .= $this->pagerLink('previous', $status, $page - 1, 'LBL_PREVIOUS');
        }
        if ($hasNext) {
            $html .= $this->pagerLink('next', $status, $page + 1, 'LBL_NEXT');
        }

        return $html . '</p>';
    }

    private function pagerLink($direction, $status, $page, $label)
    {
        return '<a data-pager id="pager_' . $direction . '" href="index.php?module=' . self::MODULE . '&amp;action=index'
            . ($status === '' ? '' : '&amp;status=' . $status) . '&amp;page=' . $page . '">'
            . $this->label($label) . '</a> ';
    }

    /** Links that show every delivery, only the failed ones, or only the sent ones. */
    private function filters($current)
    {
        $html = '<p id="filters">';
        foreach (array('' => 'LBL_FILTER_ALL', 'failed' => 'LBL_STATUS_FAILED', 'sent' => 'LBL_STATUS_SENT') as $status => $label) {
            $html .= '<a data-filter id="filter_' . ($status === '' ? 'all' : $status) . '" href="index.php?module='
                . self::MODULE . '&amp;action=index' . ($status === '' ? '' : '&amp;status=' . $status) . '">'
                . $this->label($label) . '</a> ';
        }

        return $html . '</p>';
    }

    /** Send the ticked deliveries again, or all failed ones after asking how many that is. */
    private function bulkButtons()
    {
        $ask = sprintf($this->plain('LBL_SEND_ALL_FAILED_AGAIN_ASK'), KonnekWebhooksDeliveries::failedCount());

        return '<p><button type="submit" data-button id="send_selected_again" name="action" value="resend_selected">'
            . $this->label('LBL_SEND_SELECTED_AGAIN') . '</button> '
            . '<button type="submit" data-button id="send_all_failed_again" name="action" value="resend_all_failed"'
            . ' onclick="return confirm(' . $this->e(json_encode($ask)) . ')">'
            . $this->label('LBL_SEND_ALL_FAILED_AGAIN') . '</button></p>';
    }

    private function table(array $rows)
    {
        $html = '<table id="deliveries" class="list view"><thead><tr><th></th>';
        foreach (self::COLUMNS as $label) {
            $html .= '<th data-column>' . $this->label($label) . '</th>';
        }
        $html .= '<th></th></tr></thead><tbody>';
        foreach ($rows as $row) {
            $html .= $this->row($row);
        }

        return $html . '</tbody></table>';
    }

    private function row(array $row)
    {
        return '<tr data-delivery="' . $this->e($row['id']) . '" data-record="' . $this->e($row['record_id']) . '">'
            . '<td><input type="checkbox" name="selected[]" value="' . $this->e($row['id']) . '" data-field="select"></td>'
            . '<td data-field="time">' . $this->e($GLOBALS['timedate']->to_display_date_time($row['date_entered'])) . '</td>'
            . '<td data-field="subscription">' . $this->e($row['subscription_name']) . '</td>'
            . '<td data-field="module">' . $this->e($row['module_name']) . '</td>'
            . '<td data-field="event">' . $this->e($this->event($row['event'])) . '</td>'
            . '<td data-field="record">' . $this->record($row) . '</td>'
            . '<td data-field="status">' . $this->label('LBL_STATUS_' . strtoupper($row['status'])) . '</td>'
            . '<td data-field="reason">' . $this->e($this->reason($row)) . '</td>'
            . '<td>' . ($this->resendable($row) ? $this->sendAgain($row) : '') . '</td></tr>';
    }

    /** Only a failed delivery of a subscription that still exists can be sent again. */
    private function resendable(array $row)
    {
        return $row['status'] === 'failed' && $row['subscription_exists'];
    }

    private function sendAgain(array $row)
    {
        $name = sprintf($this->plain('LBL_SEND_AGAIN_ROW'), $row['record_name'], $this->event($row['event']));

        return '<button type="submit" data-field="send_again" aria-label="' . $this->e($name)
            . '" formaction="index.php?module=KonnekWebhookDeliveries&amp;action=resend&amp;record='
            . $this->e($row['id']) . '">' . $this->label('LBL_SEND_AGAIN') . '</button>';
    }

    /** The record's name, linked to the record unless it was deleted. */
    private function record(array $row)
    {
        $name = $this->e($row['record_name']);
        $bean = BeanFactory::newBean($row['module_name']);
        $db = DBManagerFactory::getInstance();
        if (!$bean || !$db->getOne(
            'SELECT id FROM ' . $bean->table_name . ' WHERE deleted = 0 AND id = ' . $db->quoted($row['record_id'])
        )) {
            return $name;
        }

        return '<a data-field="record_link" href="index.php?module=' . $this->e($row['module_name'])
            . '&amp;action=DetailView&amp;record=' . $this->e($row['record_id']) . '">' . $name . '</a>';
    }

    private function reason(array $row)
    {
        if ($row['status'] !== 'failed') {
            return '';
        }

        return KonnekWebhooksReasons::textOf(
            $row['subscription_exists'] ? $row['reason_code'] : 'subscription_deleted',
            $row['http_status']
        );
    }

    private function event($event)
    {
        return $GLOBALS['app_list_strings']['konnek_webhook_events_dom'][$event] ?? $event;
    }

    private function plain($label)
    {
        return translate($label, self::MODULE);
    }

    private function label($label)
    {
        return $this->e($this->plain($label));
    }

    private function e($text)
    {
        return htmlspecialchars((string) $text, ENT_QUOTES, 'UTF-8');
    }
}
