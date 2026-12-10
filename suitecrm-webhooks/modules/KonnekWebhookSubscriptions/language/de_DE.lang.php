<?php

if (!defined('sugarEntry') || !sugarEntry) {
    die('Not A Valid Entry Point');
}

$mod_strings = [
    'LBL_NAME' => 'Name',
    'LBL_MODULE_NAME_FIELD' => 'Modul',
    'LBL_EVENTS' => 'Ereignisse',
    'LBL_EVENTS_HINT' => 'Geändert wird bei jedem Speichern des Datensatzes durch SuiteCRM gesendet.',
    'LBL_EVENTS_LINK_HINT' => 'Wenn Sie beide verknüpften Module abonnieren, sendet eine Verknüpfung zwei Nachrichten.',
    'LBL_ADDRESS' => 'konnek-Adresse',
    'LBL_KEY_VALUE' => 'Schlüssel',
    'LBL_SIGNING_SECRET' => 'Signatur-Geheimnis',
    'LBL_ACTIVE' => 'Aktiv',
    'LBL_MODULE_NAME' => 'Webhook-Abonnements',
    'LBL_MODULE_TITLE' => 'Webhook-Abonnements',
    'LBL_SETTINGS_TITLE' => 'Webhook-Einstellungen',
    'LBL_TIMEOUT_SECONDS' => 'Höchstens so lange auf konnek warten (Sekunden)',
    'LBL_TIMEOUT_SECONDS_HINT' => 'Antwortet konnek später, wird die Nachricht als Fehlgeschlagen markiert; Sie können sie erneut senden.',
    'LBL_KEEP_FAILED_DAYS' => 'Fehlgeschlagene Zustellungen aufbewahren für (Tage)',
    'LBL_KEEP_FAILED_DAYS_HINT' => 'Ältere fehlgeschlagene Nachrichten werden gelöscht und können nicht mehr erneut gesendet werden.',
    'LBL_CREATE' => 'Erstellen',
    'LBL_SEND_TEST' => 'Testnachricht senden',
    'LBL_TEST_ACCEPTED' => 'konnek hat die Testnachricht angenommen.',
    'LBL_SAVE' => 'Speichern',
    'LBL_SETTING_RANGE' => 'Geben Sie eine ganze Zahl von %d bis %d ein.',
    'LBL_NO_SUBSCRIPTIONS' => 'Noch keine Abonnements. Legen Sie eines mit der Adresse, dem Schlüssel und dem Signatur-Geheimnis an, die konnek Ihnen angezeigt hat.',
    'LBL_KEEP_STORED_HINT' => 'Leer lassen, um den gespeicherten Wert zu behalten.',
    'LBL_REQUIRED' => 'Pflichtfeld.',
    'LBL_NO_EVENT' => 'Wählen Sie mindestens ein Ereignis aus.',
    'LBL_BAD_ADDRESS' => 'Geben Sie die Adresse ein, die konnek Ihnen angezeigt hat; sie beginnt mit http:// oder https://.',
];
