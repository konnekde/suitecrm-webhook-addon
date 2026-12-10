<?php

declare(strict_types=1);

if (!defined('sugarEntry') || !sugarEntry) {
    die('Not A Valid Entry Point');
}

final class KonnekWebhooksSubscriptionForm
{
    private const MODULE = 'KonnekWebhookSubscriptions';

    /**
     * The messages in the language of the administrator's session, for the server and for the form's script.
     *
     * @return array{required: string, noEvent: string, badAddress: string}
     */
    public static function messages(): array
    {
        return [
            'required' => translate('LBL_REQUIRED', self::MODULE),
            'noEvent' => translate('LBL_NO_EVENT', self::MODULE),
            'badAddress' => translate('LBL_BAD_ADDRESS', self::MODULE),
        ];
    }

    /**
     * What the form refuses, by field: the same rules the browser checks before it sends the form.
     *
     * @return array<string, string>
     */
    public static function errors(KonnekWebhookSubscription $subscription): array
    {
        $messages = self::messages();
        $errors = [];
        $required = [
            'name' => $subscription->name,
            'module_name' => $subscription->module_name,
            'key_value' => $subscription->key_value,
            'signing_secret' => $subscription->signing_secret,
        ];
        foreach ($required as $field => $value) {
            if (trim((string) $value) === '') {
                $errors[$field] = $messages['required'];
            }
        }
        if (trim((string) $subscription->events) === '') {
            $errors['events'] = $messages['noEvent'];
        }
        $address = trim((string) $subscription->address);
        if ($address === '') {
            $errors['address'] = $messages['required'];
        } elseif (preg_match('~^https?://~i', $address) !== 1) {
            $errors['address'] = $messages['badAddress'];
        }

        return $errors;
    }
}
