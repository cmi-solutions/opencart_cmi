<?php
/**
 * CMI payment extension for OpenCart.
 *
 * @author  CMI
 * @license GPL-3.0-or-later
 */

namespace Cmi;

/**
 * Reads and writes CMI transactions and their history, through OpenCart's database object.
 * Every value reaching SQL is cast or escaped here.
 */
class Repository
{
    const LOG_INFO = 'info';
    const LOG_WARNING = 'warning';
    const LOG_ERROR = 'error';

    /** How long an operation may hold a transaction before the lock is considered stale. */
    const LOCK_SECONDS = 120;

    /** @var object OpenCart DB */
    private $db;
    /** @var string */
    private $prefix;

    /** @param object $db OpenCart's DB (query, escape, countAffected, getLastId) */
    public function __construct($db, string $prefix)
    {
        $this->db = $db;
        $this->prefix = $prefix;
    }

    public function table(): string
    {
        return $this->prefix . 'cmi_transaction';
    }

    public function logTable(): string
    {
        return $this->prefix . 'cmi_transaction_log';
    }

    /** @return Transaction|null */
    public function findByOid(string $oid)
    {
        return $this->one("SELECT * FROM `" . $this->table() . "` WHERE `oid` = '" . $this->db->escape($oid) . "' LIMIT 1");
    }

    /** The order's latest attempt. @return Transaction|null */
    public function findByOrder(int $orderId)
    {
        return $this->one("SELECT * FROM `" . $this->table() . "` WHERE `order_id` = '" . (int) $orderId . "' ORDER BY `attempt` DESC, `cmi_transaction_id` DESC LIMIT 1");
    }

    /** @return Transaction|null */
    public function find(int $id)
    {
        return $this->one("SELECT * FROM `" . $this->table() . "` WHERE `cmi_transaction_id` = '" . (int) $id . "' LIMIT 1");
    }

    /** @return Transaction[] every attempt of an order, oldest first */
    public function attemptsOf(int $orderId): array
    {
        $query = $this->db->query("SELECT * FROM `" . $this->table() . "` WHERE `order_id` = '" . (int) $orderId . "' ORDER BY `attempt` ASC, `cmi_transaction_id` ASC");
        $list = array();
        foreach ($query->rows as $row) {
            $list[] = new Transaction($row);
        }

        return $list;
    }

    /**
     * The latest attempt of each of these orders.
     *
     * @param int[] $orderIds
     *
     * @return array<int, Transaction>
     */
    public function latestForOrders(array $orderIds): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $orderIds))));
        if (!$ids) {
            return array();
        }
        $query = $this->db->query("SELECT * FROM `" . $this->table() . "` WHERE `order_id` IN (" . implode(',', $ids) . ") ORDER BY `order_id`, `attempt` ASC, `cmi_transaction_id` ASC");
        $list = array();
        foreach ($query->rows as $row) {
            $list[(int) $row['order_id']] = new Transaction($row);
        }

        return $list;
    }

    /**
     * Transactions whose automatic check is due.
     *
     * @return Transaction[]
     */
    public function findDueChecks(int $now, int $limit): array
    {
        $query = $this->db->query("SELECT * FROM `" . $this->table() . "` WHERE `next_check_at` > 0 AND `next_check_at` <= '" . (int) $now . "' ORDER BY `next_check_at` ASC LIMIT " . max(1, (int) $limit));
        $list = array();
        foreach ($query->rows as $row) {
            $list[] = new Transaction($row);
        }

        return $list;
    }

    public function nextAttemptNumber(int $orderId): int
    {
        $query = $this->db->query("SELECT MAX(`attempt`) AS `last`, COUNT(*) AS `total` FROM `" . $this->table() . "` WHERE `order_id` = '" . (int) $orderId . "'");

        return (int) $query->row['total'] > 0 ? (int) $query->row['last'] + 1 : 0;
    }

    public function save(Transaction $transaction)
    {
        $data = $transaction->toArray();
        unset($data['cmi_transaction_id'], $data['date_added'], $data['date_modified']);
        // lock_until is written only by the atomic lock queries.
        unset($data['lock_until']);
        $set = array();
        foreach ($data as $field => $value) {
            if (in_array($field, Transaction::INT_FIELDS, true)) {
                $set[] = "`" . $field . "` = '" . (int) $value . "'";
            } elseif (in_array($field, Transaction::FLOAT_FIELDS, true)) {
                $set[] = "`" . $field . "` = '" . $this->number((float) $value, $field === 'rate' ? 10 : 4) . "'";
            } else {
                $set[] = "`" . $field . "` = '" . $this->db->escape((string) $value) . "'";
            }
        }
        $set[] = "`date_modified` = NOW()";
        if ($transaction->id() > 0) {
            $this->db->query("UPDATE `" . $this->table() . "` SET " . implode(', ', $set) . " WHERE `cmi_transaction_id` = '" . $transaction->id() . "'");
        } else {
            $set[] = "`date_added` = NOW()";
            $this->db->query("INSERT INTO `" . $this->table() . "` SET " . implode(', ', $set));
            $transaction->set('cmi_transaction_id', (int) $this->db->getLastId());
        }
    }

    /**
     * Hold a transaction for one operation. Atomic: only one request can hold it at a time,
     * so a callback, a browser return and a merchant action never act on it together.
     */
    public function acquireLock(Transaction $transaction): bool
    {
        $now = time();
        $this->db->query("UPDATE `" . $this->table() . "` SET `lock_until` = '" . ($now + self::LOCK_SECONDS) . "' WHERE `cmi_transaction_id` = '" . $transaction->id() . "' AND `lock_until` < '" . $now . "'");
        if ((int) $this->db->countAffected() !== 1) {
            return false;
        }
        $transaction->set('lock_until', $now + self::LOCK_SECONDS);

        return true;
    }

    /** Wait (up to $seconds) for a transaction held by another request. */
    public function acquireLockWaiting(Transaction $transaction, int $seconds): bool
    {
        $deadline = microtime(true) + $seconds;
        do {
            if ($this->acquireLock($transaction)) {
                return true;
            }
            usleep(250000);
        } while (microtime(true) < $deadline);

        return false;
    }

    public function releaseLock(Transaction $transaction)
    {
        $this->db->query("UPDATE `" . $this->table() . "` SET `lock_until` = '0' WHERE `cmi_transaction_id` = '" . $transaction->id() . "'");
        $transaction->set('lock_until', 0);
    }

    /** Reload a transaction's values written by another request. */
    public function refresh(Transaction $transaction): Transaction
    {
        $fresh = $this->find($transaction->id());

        return $fresh !== null ? $fresh : $transaction;
    }

    /**
     * Record an event in the payment's history. The text is stored as a language key and its
     * values, and shown in the reader's language.
     *
     * @param array<string, scalar> $params
     */
    public function log(Transaction $transaction, string $level, string $key, array $params = array())
    {
        $this->db->query("INSERT INTO `" . $this->logTable() . "` SET `cmi_transaction_id` = '" . $transaction->id() . "', `order_id` = '" . $transaction->orderId() . "', `level` = '" . $this->db->escape($level) . "', `message` = '" . $this->db->escape(substr($key, 0, 128)) . "', `params` = '" . $this->db->escape(substr((string) json_encode($params), 0, 4000)) . "', `date_added` = NOW()");
    }

    /** @return array<int, array{level: string, message: string, params: array, date_added: string, oid: string}> */
    public function logsOfOrder(int $orderId, int $limit = 100): array
    {
        $query = $this->db->query("SELECT l.`level`, l.`message`, l.`params`, l.`date_added`, t.`oid` FROM `" . $this->logTable() . "` l LEFT JOIN `" . $this->table() . "` t ON (t.`cmi_transaction_id` = l.`cmi_transaction_id`) WHERE l.`order_id` = '" . (int) $orderId . "' ORDER BY l.`cmi_transaction_log_id` DESC LIMIT " . max(1, (int) $limit));
        $logs = array();
        foreach ($query->rows as $row) {
            $params = json_decode((string) $row['params'], true);
            $row['params'] = is_array($params) ? $params : array();
            $logs[] = $row;
        }

        return $logs;
    }

    /** @return Transaction|null */
    private function one(string $sql)
    {
        $query = $this->db->query($sql);

        return !empty($query->row) ? new Transaction($query->row) : null;
    }

    private function number(float $value, int $decimals): string
    {
        return number_format($value, $decimals, '.', '');
    }
}
