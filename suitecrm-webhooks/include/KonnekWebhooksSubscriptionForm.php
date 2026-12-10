<?php
if (!defined('sugarEntry') || !sugarEntry) {
    die('Not A Valid Entry Point');
}

final class KonnekWebhooksSubscriptionForm
{
    private const MODULE = 'KonnekWebhookSubscriptions';

    /** The messages in the language of the administrator's session, for the server and for the form's script. */
    public static function messages()
    {
        return array(
            'required' => translate('LBL_REQUIRED', self::MODULE),
            'noEvent' => translate('LBL_NO_EVENT', self::MODULE),
            'badAddress' => translate('LBL_BAD_ADDRESS', self::MODULE),
        );
    }

    /** What the form refuses, by field: the same rules the browser checks before it sends the form. */
    public static function errors($subscription)
    {
        $messages = self::messages();
        $errors = array();
        foreach (array('name', 'module_name', 'key_value', 'signing_secret') as $field) {
            if (trim((string) $subscription->$field) === '') {
                $errors[$field] = $messages['required'];
            }
        }
        if (trim((string) $subscription->events) === '') {
            $errors['events'] = $messages['noEvent'];
        }
        $address = trim((string) $subscription->address);
        if ($address === '') {
            $errors['address'] = $messages['required'];
        } elseif (!preg_match('~^https?://~i', $address)) {
            $errors['address'] = $messages['badAddress'];
        }

        return $errors;
    }
}
