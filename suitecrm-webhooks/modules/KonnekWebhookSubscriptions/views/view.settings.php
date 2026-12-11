<?php

declare(strict_types=1);

if (!defined('sugarEntry') || !sugarEntry) {
    die('Not A Valid Entry Point');
}

require_once 'custom/include/konnek_webhooks/KonnekWebhooksSettings.php';
require_once 'custom/include/konnek_webhooks/KonnekWebhooksUpdate.php';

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
            . '<button type="submit" id="save_settings">' . $this->label('LBL_SAVE') . '</button></form>'
            . $this->updates();
    }

    /** The installed version, a button that asks GitHub for the latest release, and its answer once asked. */
    private function updates(): string
    {
        return '<h3 id="updates_title">' . $this->label('LBL_UPDATES_TITLE') . '</h3>'
            . '<p id="installed_version">' . $this->e(sprintf($this->plain('LBL_INSTALLED_VERSION'), KonnekWebhooksUpdate::installedVersion())) . '</p>'
            . '<form method="post" action="index.php"><input type="hidden" name="module" value="' . self::MODULE . '">'
            . '<button type="submit" id="check_update" name="action" value="check_update">'
            . $this->label('LBL_CHECK_FOR_UPDATES') . '</button></form>' . $this->updateResult();
    }

    /** The answer of a check for updates, or how an update went. */
    private function updateResult(): string
    {
        $latest = $this->view_object_map['konnek_latest'] ?? null;
        if ($latest === null) {
            return $this->updateOutcome();
        }
        if (!is_array($latest)) {
            return '<p id="update_result">' . $this->label('LBL_UPDATE_CHECK_FAILED') . '</p>';
        }
        /** @var array{version: string, notes: string} $latest */
        if (!KonnekWebhooksUpdate::isNewer($latest['version'])) {
            return '<p id="update_result">' . $this->label('LBL_UP_TO_DATE') . '</p>';
        }

        return '<p id="update_result">' . $this->e(sprintf($this->plain('LBL_UPDATE_AVAILABLE'), $latest['version']))
            . ' <a id="update_notes" href="' . $this->e($latest['notes']) . '" target="_blank" rel="noopener">'
            . $this->label('LBL_WHAT_IS_NEW') . '</a></p>' . $this->updateButton($latest['version']);
    }

    /** Installs this version; a major one only once the administrator confirmed the warning. */
    private function updateButton(string $version): string
    {
        $ask = KonnekWebhooksUpdate::isMajor($version)
            ? ' onclick="return confirm(' . $this->e((string) json_encode(sprintf($this->plain('LBL_UPDATE_MAJOR_ASK'), $version))) . ')"'
            : '';

        return '<form method="post" action="index.php"><input type="hidden" name="module" value="' . self::MODULE . '">'
            . '<input type="hidden" name="action" value="update"><input type="hidden" name="version" value="' . $this->e($version) . '">'
            . '<button id="update" type="submit"' . $ask . '>' . $this->e(sprintf($this->plain('LBL_UPDATE_TO'), $version))
            . '</button></form>';
    }

    /** What the update the administrator clicked came to, as the controller handed it over after installing. */
    private function updateOutcome(): string
    {
        $messages = [
            'updated' => 'LBL_UPDATED',
            'check_failed' => 'LBL_UPDATE_CHECK_FAILED',
            'changed' => 'LBL_UPDATE_CHANGED',
            'up_to_date' => 'LBL_UP_TO_DATE',
            'download_failed' => 'LBL_UPDATE_DOWNLOAD_FAILED',
            'checksum' => 'LBL_UPDATE_CHECKSUM_MISMATCH',
        ];
        $outcome = $_REQUEST['update'] ?? '';
        if (!is_string($outcome) || !isset($messages[$outcome])) {
            return '';
        }
        $clicked = $_REQUEST['version'] ?? '';
        $version = $outcome === 'updated' ? KonnekWebhooksUpdate::installedVersion() : (is_string($clicked) ? $clicked : '');

        return '<p id="update_result">' . $this->e(sprintf($this->plain($messages[$outcome]), $version)) . '</p>';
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
        return $this->e($this->plain($label));
    }

    private function plain(string $label): string
    {
        return translate($label, self::MODULE);
    }

    private function e(mixed $text): string
    {
        return htmlspecialchars(is_scalar($text) ? (string) $text : '', ENT_QUOTES, 'UTF-8');
    }
}
