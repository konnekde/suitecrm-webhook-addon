<?php

declare(strict_types=1);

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

    private const COLUMNS = [
        'LBL_TIME',
        'LBL_SUBSCRIPTION_ID',
        'LBL_MODULE_NAME_FIELD',
        'LBL_EVENT',
        'LBL_RECORD_ID',
        'LBL_STATUS',
        'LBL_REASON_CODE',
    ];

    public function display(): void
    {
        KonnekWebhooksPurge::run();
        $statuses = [];
        foreach (['waiting', 'sent', 'failed'] as $status) {
            $statuses[$status] = $this->plain('LBL_STATUS_' . strtoupper($status));
        }
        $filter = [
            'status' => [$this->chosen('status', $statuses), $statuses],
            'event' => [$this->chosen('event', $this->events()), $this->events()],
        ];
        $sending = (bool) ($_REQUEST['sending'] ?? false) ? '<p id="sending_again">' . $this->label('LBL_SENDING_AGAIN') . '</p>' : '';
        $requestedPage = $_REQUEST['page'] ?? 0;
        $page = is_string($requestedPage) || is_int($requestedPage) ? max(0, (int) $requestedPage) : 0;
        $rows = KonnekWebhooksDeliveries::listed($filter['status'][0], $filter['event'][0], $page);
        echo '<h2 id="deliveries_title">' . $this->label('LBL_MODULE_TITLE') . '</h2>' . $sending;
        if ($rows === [] && $filter['status'][0] . $filter['event'][0] === '') {
            echo '<p id="nothing_sent">' . $this->label('LBL_NOTHING_SENT_YET') . '</p>';

            return;
        }
        echo $this->filters($filter)
            . '<form method="post" action="index.php"><input type="hidden" name="module" value="' . self::MODULE . '">'
            . $this->bulkButtons() . $this->table(array_slice($rows, 0, KonnekWebhooksDeliveries::PAGE_SIZE))
            . '</form>' . $this->pager($this->query($filter), $page, count($rows) > KonnekWebhooksDeliveries::PAGE_SIZE);
    }

    /**
     * The value of the request's parameter when it is one of these, or '' for every one.
     *
     * @param array<string, string> $allowed
     */
    private function chosen(string $name, array $allowed): string
    {
        $requested = $_REQUEST[$name] ?? '';

        return is_string($requested) && isset($allowed[$requested]) ? $requested : '';
    }

    /**
     * The chosen filter as it follows the list's address, such as "&amp;status=failed&amp;event=created".
     *
     * @param array<string, array{string, array<string, string>}> $filter
     */
    private function query(array $filter): string
    {
        $query = '';
        foreach ($filter as $name => [$value]) {
            $query .= $value === '' ? '' : '&amp;' . $name . '=' . $value;
        }

        return $query;
    }

    /** Links to the previous and the next page, which keep the filter of the list. */
    private function pager(string $query, int $page, bool $hasNext): string
    {
        $html = '<p id="pager">';
        if ($page > 0) {
            $html .= $this->pagerLink('previous', $query, $page - 1, 'LBL_PREVIOUS');
        }
        if ($hasNext) {
            $html .= $this->pagerLink('next', $query, $page + 1, 'LBL_NEXT');
        }

        return $html . '</p>';
    }

    private function pagerLink(string $direction, string $query, int $page, string $label): string
    {
        return '<a data-pager id="pager_' . $direction . '" href="index.php?module=' . self::MODULE . '&amp;action=index'
            . $query . '&amp;page=' . $page . '">' . $this->label($label) . '</a> ';
    }

    /**
     * A choice of status and of event that narrows the list down, and a link back to every delivery.
     *
     * @param array<string, array{string, array<string, string>}> $filter
     */
    private function filters(array $filter): string
    {
        $html = '<form id="filters" method="get" action="index.php"><p>'
            . '<input type="hidden" name="module" value="' . self::MODULE . '"><input type="hidden" name="action" value="index">';
        foreach ($filter as $name => [$value, $options]) {
            $html .= '<label>' . $this->label('LBL_' . strtoupper($name)) . ' <select id="filter_' . $name . '" name="' . $name . '">'
                . '<option value=""' . ($value === '' ? ' selected' : '') . '>' . $this->label('LBL_FILTER_ALL') . '</option>';
            foreach ($options as $option => $text) {
                $html .= '<option value="' . $this->e($option) . '"' . ($value === $option ? ' selected' : '') . '>'
                    . $this->e($text) . '</option>';
            }
            $html .= '</select></label> ';
        }

        return $html . '<button type="submit" data-button id="filter_apply">' . $this->label('LBL_FILTER') . '</button> '
            . '<a data-filter id="filter_all" href="index.php?module=' . self::MODULE . '&amp;action=index">'
            . $this->label('LBL_SHOW_ALL') . '</a></p></form>';
    }

    /** Send the ticked deliveries again, or all failed ones after asking how many that is. */
    private function bulkButtons(): string
    {
        $ask = sprintf($this->plain('LBL_SEND_ALL_FAILED_AGAIN_ASK'), KonnekWebhooksDeliveries::failedCount());

        return '<p><button type="submit" data-button id="send_selected_again" name="action" value="resend_selected">'
            . $this->label('LBL_SEND_SELECTED_AGAIN') . '</button> '
            . '<button type="submit" data-button id="send_all_failed_again" name="action" value="resend_all_failed"'
            . ' onclick="return confirm(' . $this->e((string) json_encode($ask)) . ')">'
            . $this->label('LBL_SEND_ALL_FAILED_AGAIN') . '</button></p>';
    }

    /** @param list<array<string, string|null>> $rows */
    private function table(array $rows): string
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

    /** @param array<string, string|null> $row */
    private function row(array $row): string
    {
        /** @var TimeDate $timedate */
        $timedate = $GLOBALS['timedate'];

        return '<tr data-delivery="' . $this->e($row['id']) . '" data-record="' . $this->e($row['record_id']) . '">'
            . '<td><input type="checkbox" name="selected[]" value="' . $this->e($row['id']) . '" data-field="select"></td>'
            . '<td data-field="time">' . $this->e($timedate->to_display_date_time((string) $row['date_entered'])) . '</td>'
            . '<td data-field="subscription">' . $this->e($row['subscription_name']) . '</td>'
            . '<td data-field="module">' . $this->e($row['module_name']) . '</td>'
            . '<td data-field="event">' . $this->e($this->event((string) $row['event'])) . '</td>'
            . '<td data-field="record">' . $this->record($row) . '</td>'
            . '<td data-field="status">' . $this->label('LBL_STATUS_' . strtoupper((string) $row['status'])) . '</td>'
            . '<td data-field="reason">' . $this->e($this->reason($row)) . '</td>'
            . '<td>' . ($this->resendable($row) ? $this->sendAgain($row) : '') . '</td></tr>';
    }

    /**
     * Only a failed delivery of a subscription that still exists can be sent again.
     *
     * @param array<string, string|null> $row
     */
    private function resendable(array $row): bool
    {
        return $row['status'] === 'failed' && (bool) $row['subscription_exists'];
    }

    /** @param array<string, string|null> $row */
    private function sendAgain(array $row): string
    {
        $name = sprintf($this->plain('LBL_SEND_AGAIN_ROW'), (string) $row['record_name'], $this->event((string) $row['event']));

        return '<button type="submit" data-field="send_again" aria-label="' . $this->e($name)
            . '" formaction="index.php?module=KonnekWebhookDeliveries&amp;action=resend&amp;record='
            . $this->e($row['id']) . '">' . $this->label('LBL_SEND_AGAIN') . '</button>';
    }

    /**
     * The record's name, linked to the record unless it was deleted.
     *
     * @param array<string, string|null> $row
     */
    private function record(array $row): string
    {
        $name = $this->e($row['record_name']);
        if (!$this->exists((string) $row['module_name'], (string) $row['record_id'])) {
            return $name;
        }

        return '<a data-field="record_link" href="index.php?module=' . $this->e($row['module_name'])
            . '&amp;action=DetailView&amp;record=' . $this->e($row['record_id']) . '">' . $name . '</a>';
    }

    private function exists(string $module, string $id): bool
    {
        $bean = BeanFactory::newBean($module);
        if (!$bean instanceof SugarBean) {
            return false;
        }
        $db = DBManagerFactory::getInstance();

        return (string) $db->getOne(
            'SELECT id FROM ' . $bean->table_name . ' WHERE deleted = 0 AND id = ' . $db->quoted($id)
        ) !== '';
    }

    /** @param array<string, string|null> $row */
    private function reason(array $row): string
    {
        if ($row['status'] !== 'failed') {
            return '';
        }

        return KonnekWebhooksReasons::textOf(
            (bool) $row['subscription_exists'] ? (string) $row['reason_code'] : 'subscription_deleted',
            (int) $row['http_status']
        );
    }

    private function event(string $event): string
    {
        return $this->events()[$event] ?? $event;
    }

    /** @return array<string, string> the events by their names, in the user's language */
    private function events(): array
    {
        /** @var array<string, array<string, string>> $strings */
        $strings = $GLOBALS['app_list_strings'];

        return $strings['konnek_webhook_events_dom'];
    }

    private function plain(string $label): string
    {
        return translate($label, self::MODULE);
    }

    private function label(string $label): string
    {
        return $this->e($this->plain($label));
    }

    private function e(?string $text): string
    {
        return htmlspecialchars((string) $text, ENT_QUOTES, 'UTF-8');
    }
}
