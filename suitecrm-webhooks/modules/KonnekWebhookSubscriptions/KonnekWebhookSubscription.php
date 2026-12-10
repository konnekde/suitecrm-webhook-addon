<?php

declare(strict_types=1);

if (!defined('sugarEntry') || !sugarEntry) {
    die('Not A Valid Entry Point');
}

require_once 'custom/include/konnek_webhooks/KonnekWebhooksSubscriptionForm.php';

/**
 * The fields are the ones vardefs.php declares; SuiteCRM fills them into the bean by name, so a new bean holds null.
 *
 * @property string|null $module_name
 * @property string|null $events
 * @property string|null $address
 * @property string|null $key_value
 * @property string|null $signing_secret
 * @property string|null $active
 */
#[\AllowDynamicProperties]
class KonnekWebhookSubscription extends Basic
{
    /** @var bool */
    public $new_schema = true;
    public $module_dir = 'KonnekWebhookSubscriptions';
    public $object_name = 'KonnekWebhookSubscription';
    public $table_name = 'konnek_webhook_subscriptions';
    public $importable = false;
    /** @var bool */
    public $disable_row_level_security = true;

    /**
     * Only an administrator reads, lists, saves or deletes a subscription: it holds the key and the signing secret.
     * SuiteCRM asks this for each of them, in its GraphQL and in its older screens; a role cannot widen it.
     *
     * @param string $view
     * @param bool|string $is_owner
     * @param bool|string $in_group
     *
     * @return bool
     */
    public function ACLAccess($view, $is_owner = 'not_set', $in_group = 'not_set')
    {
        /** @var User|null $user */
        $user = $GLOBALS['current_user'];

        return is_admin($user) && parent::ACLAccess($view, $is_owner, $in_group);
    }

    /**
     * An entered key or signing secret that is empty leaves the stored one as it is, as the edit form promises.
     *
     * @return void
     */
    public function keepStoredSecretsWhenEmpty()
    {
        foreach (['key_value', 'signing_secret'] as $field) {
            if (trim((string) $this->$field) === '' && is_array($this->fetched_row)) {
                $this->$field = $this->decrypt_after_retrieve($this->fetched_row[$field] ?? '');
            }
        }
    }

    /**
     * Refuses what the edit form refuses, whichever way the save came; hooks the new module and, when the
     * subscription moved, unhooks the old one.
     *
     * @param bool $check_notify
     */
    public function save($check_notify = false)
    {
        $this->keepStoredSecretsWhenEmpty();
        $errors = KonnekWebhooksSubscriptionForm::errors($this);
        if ($errors !== []) {
            throw new InvalidArgumentException('subscription refused: ' . json_encode($errors, JSON_THROW_ON_ERROR));
        }

        return $this->saveAndHook($check_notify);
    }

    /**
     * Stores the keys konnek handed out in a renewal. A renewal changes the key and the signing secret and nothing
     * else, so it saves a subscription that was stored before the form's rules applied to every save, as it is.
     */
    public function saveRenewedKeys(string $key, string $signingSecret): void
    {
        $this->key_value = $key;
        $this->signing_secret = $signingSecret;
        $this->saveAndHook(false);
    }

    /** @return string */
    private function saveAndHook(bool $checkNotify)
    {
        $moduleBefore = is_array($this->fetched_row) ? $this->fetched_row['module_name'] ?? '' : '';
        $result = parent::save($checkNotify);
        $this->syncHooks([$this->module_name, $moduleBefore]);

        return $result;
    }

    /**
     * @param string $id
     *
     * @return void
     */
    public function mark_deleted($id)
    {
        $db = DBManagerFactory::getInstance();
        $module = $db->getOne(
            'SELECT module_name FROM konnek_webhook_subscriptions WHERE id = ' . $db->quoted($id)
        );
        parent::mark_deleted($id);
        $this->syncHooks([$module]);
    }

    /** @param mixed $interface */
    public function bean_implements($interface)
    {
        return $interface === 'ACL';
    }

    /** @param list<string|false|null> $moduleNames */
    private function syncHooks(array $moduleNames): void
    {
        require_once 'custom/include/konnek_webhooks/KonnekWebhooksHookRegistry.php';
        KonnekWebhooksHookRegistry::sync(array_values(array_filter(
            $moduleNames,
            static fn(string|false|null $module): bool => is_string($module) && $module !== ''
        )));
    }
}
