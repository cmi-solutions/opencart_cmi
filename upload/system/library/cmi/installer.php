<?php
/**
 * CMI payment extension for OpenCart.
 *
 * @author  CMI
 * @license GPL-3.0-or-later
 */

namespace Cmi;

/**
 * Creates and updates what the extension stores: its tables, its settings, the "Pre-authorized
 * (CMI)" order status and the OpenCart events it listens to.
 *
 * Runs on install, and again whenever the stored version differs from this code's: a shop that
 * updated from 1.x by uploading the new files (the extension stays installed) is brought up to
 * date at the first request that uses the extension.
 */
class Installer
{
    const EVENT_CODE = 'cmi_payment';

    /** Events of OpenCart 3: trigger => action. */
    const EVENTS = array(
        'admin/view/sale/order_list/after' => 'extension/payment/cmi/eventOrderList',
    );

    /** @var object OpenCart DB */
    private $db;
    /** @var string */
    private $prefix;
    /** @var array<string, string> */
    private $events;

    /** @param array<string, string>|null $events trigger => action (OpenCart 3's by default) */
    public function __construct($db, string $prefix, $events = null)
    {
        $this->db = $db;
        $this->prefix = $prefix;
        $this->events = is_array($events) ? $events : self::EVENTS;
    }

    /**
     * Bring the extension up to date if needed.
     *
     * @param object $config OpenCart's Config: the values written are also set on it
     *
     * @return bool whether anything was done
     */
    public function ensure($config): bool
    {
        if ((string) $config->get('payment_cmi_version') === Settings::VERSION && $this->tablesExist()) {
            return false;
        }
        // Only an installed extension is brought up to date (an uninstalled one is left alone).
        $installed = $this->db->query("SELECT `extension_id` FROM `" . $this->prefix . "extension` WHERE `type` = 'payment' AND `code` = 'cmi' LIMIT 1");
        if (!$installed->num_rows) {
            return false;
        }
        $this->install($config);

        return true;
    }

    public function install($config)
    {
        $this->createTables();
        $values = $this->defaults($config);
        $values['version'] = Settings::VERSION;
        foreach ($values as $name => $value) {
            $this->setSetting('payment_cmi_' . $name, $value);
            $config->set('payment_cmi_' . $name, $value);
        }
        $this->registerEvents();
        $this->removeLegacyFiles();
    }

    /** Templates of version 1.x that version 2 no longer uses (OpenCart's installer only adds files). */
    public function removeLegacyFiles()
    {
        $files = array();
        if (defined('DIR_CATALOG')) {
            // Admin side.
            $files[] = DIR_CATALOG . 'view/theme/default/template/extension/payment/cmitpl.twig';
            if (defined('DIR_TEMPLATE')) {
                $files[] = DIR_TEMPLATE . 'extension/payment/cmitpl.twig';
            }
        } elseif (defined('DIR_TEMPLATE')) {
            $files[] = DIR_TEMPLATE . 'default/template/extension/payment/cmitpl.twig';
        }
        foreach ($files as $file) {
            if (is_file($file) && is_writable($file)) {
                @unlink($file);
            }
        }
    }

    /**
     * Remove the events; with $deleteData also the tables, the order status (when no order uses
     * it) and the extension's other stored values. Without it the payment history is kept.
     */
    public function uninstall(bool $deleteData, int $preauthStatusId)
    {
        $this->db->query("DELETE FROM `" . $this->prefix . "event` WHERE `code` = '" . $this->db->escape(self::EVENT_CODE) . "'");
        if (!$deleteData) {
            return;
        }
        $this->db->query("DROP TABLE IF EXISTS `" . $this->prefix . "cmi_transaction_log`");
        $this->db->query("DROP TABLE IF EXISTS `" . $this->prefix . "cmi_transaction`");
        if ($preauthStatusId <= 0) {
            $preauthStatusId = $this->existingPreauthorizedStatus();
        }
        if ($preauthStatusId > 0) {
            $used = $this->db->query("SELECT COUNT(*) AS `total` FROM `" . $this->prefix . "order` WHERE `order_status_id` = '" . (int) $preauthStatusId . "'");
            if ((int) $used->row['total'] === 0) {
                $this->db->query("DELETE FROM `" . $this->prefix . "order_status` WHERE `order_status_id` = '" . (int) $preauthStatusId . "'");
            }
        }
        $this->db->query("DELETE FROM `" . $this->prefix . "setting` WHERE `code` = '" . $this->db->escape(Settings::DATA_CODE) . "'");
    }

    public function tablesExist(): bool
    {
        $query = $this->db->query("SHOW TABLES LIKE '" . $this->db->escape($this->prefix . 'cmi_transaction') . "'");

        return (int) $query->num_rows > 0;
    }

    public function createTables()
    {
        $this->db->query("CREATE TABLE IF NOT EXISTS `" . $this->prefix . "cmi_transaction` (
            `cmi_transaction_id` INT(11) NOT NULL AUTO_INCREMENT,
            `order_id` INT(11) NOT NULL,
            `store_id` INT(11) NOT NULL DEFAULT '0',
            `oid` VARCHAR(64) NOT NULL,
            `attempt` INT(11) NOT NULL DEFAULT '0',
            `payment_state` VARCHAR(32) NOT NULL DEFAULT '',
            `client_id` VARCHAR(64) NOT NULL DEFAULT '',
            `currency_iso` CHAR(3) NOT NULL DEFAULT 'MAD',
            `currency_num` CHAR(3) NOT NULL DEFAULT '504',
            `amount_charged` DECIMAL(15,4) NOT NULL DEFAULT '0.0000',
            `order_currency` CHAR(3) NOT NULL DEFAULT '',
            `amount_order` DECIMAL(15,4) NOT NULL DEFAULT '0.0000',
            `rate` DECIMAL(24,10) NOT NULL DEFAULT '1.0000000000',
            `refunded` DECIMAL(15,4) NOT NULL DEFAULT '0.0000',
            `own_ids` TEXT NOT NULL,
            `last_response` TEXT NOT NULL,
            `trans_stat` VARCHAR(8) NOT NULL DEFAULT '',
            `legacy` TINYINT(1) NOT NULL DEFAULT '0',
            `sent_at` INT(11) NOT NULL DEFAULT '0',
            `preauth_at` INT(11) NOT NULL DEFAULT '0',
            `pending_checks` INT(11) NOT NULL DEFAULT '0',
            `next_check_at` INT(11) NOT NULL DEFAULT '0',
            `check_kind` VARCHAR(16) NOT NULL DEFAULT '',
            `lock_until` INT(11) NOT NULL DEFAULT '0',
            `date_added` DATETIME NOT NULL,
            `date_modified` DATETIME NOT NULL,
            PRIMARY KEY (`cmi_transaction_id`),
            UNIQUE KEY `oid` (`oid`),
            KEY `order_id` (`order_id`),
            KEY `next_check_at` (`next_check_at`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");

        $this->db->query("CREATE TABLE IF NOT EXISTS `" . $this->prefix . "cmi_transaction_log` (
            `cmi_transaction_log_id` INT(11) NOT NULL AUTO_INCREMENT,
            `cmi_transaction_id` INT(11) NOT NULL,
            `order_id` INT(11) NOT NULL DEFAULT '0',
            `level` VARCHAR(16) NOT NULL DEFAULT 'info',
            `message` VARCHAR(128) NOT NULL,
            `params` TEXT NOT NULL,
            `date_added` DATETIME NOT NULL,
            PRIMARY KEY (`cmi_transaction_log_id`),
            KEY `cmi_transaction_id` (`cmi_transaction_id`),
            KEY `order_id` (`order_id`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");
    }

    public function registerEvents()
    {
        $this->db->query("DELETE FROM `" . $this->prefix . "event` WHERE `code` = '" . $this->db->escape(self::EVENT_CODE) . "'");
        // OpenCart 4 describes each event.
        $described = (bool) $this->db->query("SHOW COLUMNS FROM `" . $this->prefix . "event` LIKE 'description'")->num_rows;
        foreach ($this->events as $trigger => $action) {
            $this->db->query("INSERT INTO `" . $this->prefix . "event` SET `code` = '" . $this->db->escape(self::EVENT_CODE) . "', " . ($described ? "`description` = 'CMI payment extension.', " : '') . "`trigger` = '" . $this->db->escape($trigger) . "', `action` = '" . $this->db->escape($action) . "', `status` = '1', `sort_order` = '0'");
        }
    }

    /**
     * Values to write: settings a new install or a 1.x install does not have yet. Values the
     * merchant already set are never changed.
     *
     * @return array<string, mixed>
     */
    private function defaults($config): array
    {
        $current = static function (string $name) use ($config) {
            $value = $config->get('payment_cmi_' . $name);

            return is_scalar($value) ? trim((string) $value) : $value;
        };
        $values = array();
        if ($current('prefix') === null || $current('prefix') === '') {
            $values['prefix'] = TransactionGuard::generateOidPrefix();
        }
        foreach (array('internal_key', 'cron_key') as $secret) {
            if ($current($secret) === null || $current($secret) === '') {
                $values[$secret] = bin2hex(random_bytes(24));
            }
        }
        if ($current('kit') === null || $current('kit') === '') {
            // A 1.2 shop that entered API credentials gets the Complete Kit; new installs start Standard.
            $values['kit'] = ((string) $current('usernameapi') !== '' && (string) $current('passwordapi') !== '') ? Settings::KIT_COMPLETE : Settings::KIT_STANDARD;
        }
        if ($current('environment') === null || $current('environment') === '') {
            $fromUrl = Settings::environmentOfUrl((string) $current('gateway'));
            $values['environment'] = $fromUrl !== null ? $fromUrl : ((string) $current('gateway') !== '' ? Settings::ENV_PRODUCTION : Settings::ENV_TEST);
        }
        if ($current('modeconfirm') === null || $current('modeconfirm') === '') {
            $values['modeconfirm'] = '1';
        }
        if ($current('autoredirect') === null || $current('autoredirect') === '') {
            $values['autoredirect'] = '1';
        }
        if ($current('language') === null || $current('language') === '') {
            $values['language'] = 'auto';
        }
        if ((int) $current('order_status_id') <= 0) {
            $values['order_status_id'] = $this->statusExists(2) ? 2 : $this->firstStatusId();
        }
        if ((int) $current('preauth_status_id') <= 0 || !$this->statusExists((int) $current('preauth_status_id'))) {
            $values['preauth_status_id'] = $this->createPreauthorizedStatus();
        }
        if ((int) $current('void_status_id') <= 0) {
            $values['void_status_id'] = $this->statusExists(16) ? 16 : ($this->statusExists(7) ? 7 : 0);
        }
        if ((int) $current('refund_status_id') <= 0) {
            $values['refund_status_id'] = $this->statusExists(11) ? 11 : 0;
        }

        return $values;
    }

    private function statusExists(int $id): bool
    {
        if ($id <= 0) {
            return false;
        }
        $query = $this->db->query("SELECT `order_status_id` FROM `" . $this->prefix . "order_status` WHERE `order_status_id` = '" . (int) $id . "' LIMIT 1");

        return (int) $query->num_rows > 0;
    }

    private function firstStatusId(): int
    {
        $query = $this->db->query("SELECT MIN(`order_status_id`) AS `id` FROM `" . $this->prefix . "order_status`");

        return (int) $query->row['id'];
    }

    /** Names of the extension's "pre-authorized" order status. */
    const PREAUTH_STATUS_NAMES = array(
        'fr' => 'Pré-autorisé (CMI)',
        'ar' => 'ترخيص مسبق (CMI)',
        'en' => 'Pre-authorized (CMI)',
    );

    /**
     * The order status of a pre-authorized payment, in every language of the shop. A reinstall
     * finds the one it created before (OpenCart deletes the settings on uninstall, not the status).
     */
    private function createPreauthorizedStatus(): int
    {
        $names = self::PREAUTH_STATUS_NAMES;
        $existing = $this->existingPreauthorizedStatus();
        if ($existing > 0) {
            return $existing;
        }
        $languages = $this->db->query("SELECT `language_id`, `code` FROM `" . $this->prefix . "language` ORDER BY `language_id`");
        $statusId = 0;
        foreach ($languages->rows as $language) {
            $short = strtolower(substr((string) $language['code'], 0, 2));
            $name = isset($names[$short]) ? $names[$short] : $names['en'];
            if ($statusId === 0) {
                $this->db->query("INSERT INTO `" . $this->prefix . "order_status` SET `language_id` = '" . (int) $language['language_id'] . "', `name` = '" . $this->db->escape($name) . "'");
                $statusId = (int) $this->db->getLastId();
            } else {
                $this->db->query("INSERT INTO `" . $this->prefix . "order_status` SET `order_status_id` = '" . $statusId . "', `language_id` = '" . (int) $language['language_id'] . "', `name` = '" . $this->db->escape($name) . "'");
            }
        }

        return $statusId;
    }

    private function existingPreauthorizedStatus(): int
    {
        $quoted = array();
        foreach (self::PREAUTH_STATUS_NAMES as $name) {
            $quoted[] = "'" . $this->db->escape($name) . "'";
        }
        $query = $this->db->query("SELECT MIN(`order_status_id`) AS `id` FROM `" . $this->prefix . "order_status` WHERE `name` IN (" . implode(',', $quoted) . ")");

        return (int) $query->row['id'];
    }

    /** @param mixed $value */
    private function setSetting(string $key, $value)
    {
        $serialized = is_array($value);
        $this->db->query("DELETE FROM `" . $this->prefix . "setting` WHERE `store_id` = '0' AND `code` = 'payment_cmi' AND `key` = '" . $this->db->escape($key) . "'");
        $this->db->query("INSERT INTO `" . $this->prefix . "setting` SET `store_id` = '0', `code` = 'payment_cmi', `key` = '" . $this->db->escape($key) . "', `value` = '" . $this->db->escape($serialized ? (string) json_encode($value) : (string) $value) . "', `serialized` = '" . ($serialized ? 1 : 0) . "'");
    }
}
