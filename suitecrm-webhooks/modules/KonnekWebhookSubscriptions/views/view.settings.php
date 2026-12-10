<?php

declare(strict_types=1);

if (!defined('sugarEntry') || !sugarEntry) {
    die('Not A Valid Entry Point');
}

require_once 'custom/include/konnek_webhooks/KonnekWebhooksSettings.php';

/** The add-on's two settings: how long to wait for konnek, and how long to keep a failed delivery. */
class KonnekWebhookSubscriptionsViewSettings extends SugarView
{
    private const MODULE = 'KonnekWebhookSubscriptions';

    /** The form shows what is saved, or what was entered when a save was refused, with a message under each. */
    public function display(): void
    {
        /** @var array<string, string> $errors */
        $errors = $this->view_object_map['konnek_errors'] ?? [];
        $values = $errors !== [] ? $_POST : [
            'timeout_seconds' => KonnekWebhooksSettings::timeoutSeconds(),
            'keep_failed_days' => KonnekWebhooksSettings::keepFailedDays(),
        ];
        echo '<h2 id="settings_title">' . $this->label('LBL_SETTINGS_TITLE') . '</h2>'
            . '<form method="post" action="index.php">'
            . '<input type="hidden" name="module" value="' . self::MODULE . '">'
            . '<input type="hidden" name="action" value="save_settings">'
            . $this->field('timeout_seconds', 'LBL_TIMEOUT_SECONDS', 'LBL_TIMEOUT_SECONDS_HINT', $values, $errors)
            . $this->field('keep_failed_days', 'LBL_KEEP_FAILED_DAYS', 'LBL_KEEP_FAILED_DAYS_HINT', $values, $errors)
            . '<button type="submit" id="save_settings">' . $this->label('LBL_SAVE') . '</button></form>';
    }

    /**
     * @param array<array-key, mixed> $values
     * @param array<string, string> $errors
     */
    private function field(string $name, string $label, string $hint, array $values, array $errors): string
    {
        return '<p><label id="' . $name . '_label" for="' . $name . '">' . $this->label($label) . '</label> '
            . '<input type="text" id="' . $name . '" name="' . $name . '" value="' . $this->e($values[$name] ?? '') . '">'
            . '<span id="' . $name . '_error">' . $this->e($errors[$name] ?? '') . '</span><br>'
            . '<span id="' . $name . '_hint">' . $this->label($hint) . '</span></p>';
    }

    private function label(string $label): string
    {
        return $this->e(translate($label, self::MODULE));
    }

    private function e(mixed $text): string
    {
        return htmlspecialchars(is_scalar($text) ? (string) $text : '', ENT_QUOTES, 'UTF-8');
    }
}
