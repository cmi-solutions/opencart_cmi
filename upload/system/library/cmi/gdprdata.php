<?php
/**
 * CMI payment extension for OpenCart.
 *
 * @author  CMI
 * @license GPL-3.0-or-later
 */

namespace Cmi;

/**
 * Personal data the extension keeps about a customer, for OpenCart's GDPR tools: the CMI
 * payments of their orders, with the card's last digits and brand.
 *
 * Deleting a customer removes the card data but keeps the payments (amounts, OrderId, states):
 * they belong to the shop's accounting, like the orders OpenCart keeps.
 */
class GdprData
{
    /** Card fields stored in a payment's last CMI answer. */
    const CARD_FIELDS = array('MaskedPan', 'EXTRA_CARDBRAND');

    /** @var object OpenCart's DB */
    private $db;

    /** @var string */
    private $prefix;

    public function __construct($db, string $prefix)
    {
        $this->db = $db;
        $this->prefix = $prefix;
    }

    /** @return array<int, array<string, string>> one row per CMI payment */
    public function export(int $customerId, string $email): array
    {
        $rows = array();
        foreach ($this->transactionsOf($customerId, $email) as $row) {
            $answer = json_decode((string) $row['last_response'], true);
            $answer = is_array($answer) ? $answer : array();
            $digits = substr((string) preg_replace('/\D/', '', isset($answer['MaskedPan']) ? (string) $answer['MaskedPan'] : ''), -4);
            $rows[] = array(
                'order_id' => (string) (int) $row['order_id'],
                'oid' => (string) $row['oid'],
                'state' => (string) $row['payment_state'],
                'amount' => number_format((float) $row['amount_charged'], 2, '.', '') . ' ' . (string) $row['currency_iso'],
                'amount_order' => number_format((float) $row['amount_order'], 2, '.', '') . ' ' . (string) $row['order_currency'],
                'refunded' => number_format((float) $row['refunded'], 2, '.', '') . ' ' . (string) $row['currency_iso'],
                'card' => $digits !== '' ? '**** ' . $digits : '',
                'brand' => isset($answer['EXTRA_CARDBRAND']) ? (string) $answer['EXTRA_CARDBRAND'] : '',
                'date' => (string) $row['date_added'],
            );
        }

        return $rows;
    }

    /** Removes the card data of the customer's payments; returns how many payments changed. */
    public function anonymize(int $customerId, string $email): int
    {
        $changed = 0;
        foreach ($this->transactionsOf($customerId, $email) as $row) {
            $answer = json_decode((string) $row['last_response'], true);
            if (!is_array($answer) || !array_intersect_key($answer, array_flip(self::CARD_FIELDS))) {
                continue;
            }
            $this->db->query("UPDATE `" . $this->prefix . "cmi_transaction` SET `last_response` = '" . $this->db->escape((string) json_encode(array_diff_key($answer, array_flip(self::CARD_FIELDS)))) . "' WHERE `cmi_transaction_id` = '" . (int) $row['cmi_transaction_id'] . "'");
            $changed++;
        }

        return $changed;
    }

    /**
     * Payments of the customer's orders: those of their account, and those placed as a guest
     * with their e-mail address.
     *
     * @return array<int, array<string, mixed>>
     */
    private function transactionsOf(int $customerId, string $email): array
    {
        $email = trim($email);
        $where = array();
        if ($customerId > 0) {
            $where[] = "o.`customer_id` = '" . $customerId . "'";
        }
        if ($email !== '') {
            $where[] = "LCASE(o.`email`) = '" . $this->db->escape(strtolower($email)) . "'";
        }
        if (!$where) {
            return array();
        }
        $tables = $this->db->query("SHOW TABLES LIKE '" . $this->db->escape($this->prefix . 'cmi_transaction') . "'");
        if (!$tables->num_rows) {
            return array();
        }
        $query = $this->db->query("SELECT t.* FROM `" . $this->prefix . "cmi_transaction` t INNER JOIN `" . $this->prefix . "order` o ON (o.`order_id` = t.`order_id`) WHERE " . implode(' OR ', $where) . " ORDER BY t.`cmi_transaction_id` ASC");

        return $query->rows;
    }
}
