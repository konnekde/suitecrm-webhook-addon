<?php

declare(strict_types=1);

if (!defined('sugarEntry') || !sugarEntry) {
    die('Not A Valid Entry Point');
}

final class KonnekWebhooksPayload
{
    /**
     * The message konnek takes: what happened, to which record, and every field SuiteCRM may hand out, empty or not.
     * Text values carry the text as typed, not as the bean holds it HTML-encoded.
     *
     * @param array<string, mixed> $arguments
     *
     * @return array<string, mixed>
     */
    public static function of(SugarBean $bean, string $event, string $subscriptionName, array $arguments): array
    {
        $record = [];
        $values = get_object_vars($bean);
        foreach ($bean->field_defs as $name => $definition) {
            if (self::isSent($definition)) {
                $value = $values[$name] ?? '';
                $record[$name] = is_string($value) ? self::asStored($value) : $value;
            }
        }

        $message = [
            'event' => $event,
            'module' => $bean->module_dir,
            'record_id' => $bean->id,
            'occurred_at' => gmdate('Y-m-d\TH:i:s\Z'),
            'subscription' => $subscriptionName,
            'record' => $record,
        ];
        if (in_array($event, ['linked', 'unlinked'], true)) {
            $message['related_module'] = $arguments['related_module'];
            $message['related_id'] = $arguments['related_id'];
            $message['relationship'] = $arguments['relationship'];
        }

        return $message;
    }

    /**
     * The message that checks the connection: no record, so no record id and an empty record.
     *
     * @return array<string, mixed>
     */
    public static function test(KonnekWebhookSubscription $subscription): array
    {
        return [
            'event' => 'test',
            'module' => $subscription->module_name,
            'record_id' => null,
            'occurred_at' => gmdate('Y-m-d\TH:i:s\Z'),
            'subscription' => $subscription->name,
            'record' => new stdClass(),
        ];
    }

    /**
     * A bean holds its text HTML-encoded, and konnek takes it as typed: SuiteCRM's own write decodes every value
     * twice (DBManager::insertParams, then DBManager::quote), and a doubly encoded "&" needs both.
     */
    private static function asStored(string $text): string
    {
        return from_html(from_html($text));
    }

    /** @param array<string, mixed> $definition */
    private static function isSent(array $definition): bool
    {
        $type = $definition['type'] ?? '';
        $source = $definition['source'] ?? '';

        return $source !== 'non-db'
            && !in_array($type, ['password', 'encrypt'], true)
            && !(bool) ($definition['sensitive'] ?? false);
    }
}
