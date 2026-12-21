<?php
/**
 * CMI payment extension for OpenCart.
 *
 * @author  CMI
 * @license GPL-3.0-or-later
 */
class ModelExtensionPaymentCmi extends Model
{
    /** Whether the last status change had to be made without OpenCart's storefront logic. */
    public $lastDirect = false;

    public function getOrder(int $orderId)
    {
        $query = $this->db->query("SELECT * FROM `" . DB_PREFIX . "order` WHERE `order_id` = '" . (int) $orderId . "' LIMIT 1");

        return $query->num_rows ? $query->row : null;
    }

    /**
     * Change an order's status from the admin. The storefront makes the change with OpenCart's
     * own order history (stock, coupons, e-mails), as OpenCart's PayPal extension does; if the
     * shop cannot reach its storefront, the status and comment are written directly.
     */
    public function addHistory(int $orderId, int $statusId, string $comment, bool $notify, \Cmi\Settings $settings): bool
    {
        $time = time();
        $notifyFlag = $notify ? 1 : 0;
        $signature = $settings->sign('history|' . $orderId . '|' . $statusId . '|' . $notifyFlag . '|' . $time . '|' . hash('sha256', $comment));
        $catalog = defined('HTTPS_CATALOG') && HTTPS_CATALOG ? HTTPS_CATALOG : HTTP_CATALOG;
        $body = '';
        $status = 0;
        if (function_exists('curl_init') && $signature !== '') {
            $curl = curl_init($catalog . 'index.php?route=extension/payment/cmi/history');
            curl_setopt_array($curl, array(
                CURLOPT_POST => true,
                CURLOPT_POSTFIELDS => http_build_query(array(
                    'order_id' => $orderId,
                    'order_status_id' => $statusId,
                    'comment' => $comment,
                    'notify' => $notifyFlag,
                    'time' => $time,
                    'signature' => $signature,
                )),
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT => 30,
                CURLOPT_CONNECTTIMEOUT => 10,
                CURLOPT_FOLLOWLOCATION => false,
            ));
            $body = (string) curl_exec($curl);
            $status = (int) curl_getinfo($curl, CURLINFO_HTTP_CODE);
            if (PHP_VERSION_ID < 80000) {
                curl_close($curl);
            }
        }
        if ($status === 200 && trim($body) === 'OK') {
            return true;
        }

        (new \Log('cmi.log'))->write(sprintf('CMI: the storefront could not be reached to update order %d (HTTP %d); the status was written directly, without OpenCart\'s stock update.', $orderId, $status));
        $this->db->query("UPDATE `" . DB_PREFIX . "order` SET `order_status_id` = '" . (int) $statusId . "', `date_modified` = NOW() WHERE `order_id` = '" . (int) $orderId . "'");
        $this->db->query("INSERT INTO `" . DB_PREFIX . "order_history` SET `order_id` = '" . (int) $orderId . "', `order_status_id` = '" . (int) $statusId . "', `notify` = '0', `comment` = '" . $this->db->escape(htmlspecialchars($comment, ENT_COMPAT, 'UTF-8')) . "', `date_added` = NOW()");
        $this->lastDirect = true;

        return false;
    }

    /** @return int[] the orders among these paid with CMI */
    public function cmiOrderIds(array $orderIds): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $orderIds))));
        if (!$ids) {
            return array();
        }
        $query = $this->db->query("SELECT `order_id` FROM `" . DB_PREFIX . "order` WHERE `order_id` IN (" . implode(',', $ids) . ") AND `payment_code` = 'cmi'");

        return array_map('intval', array_column($query->rows, 'order_id'));
    }

    /** The shop's currencies other than MAD, with OpenCart's rate to MAD when it has one. */
    public function currencies(): array
    {
        $query = $this->db->query("SELECT `code`, `title`, `value`, `status` FROM `" . DB_PREFIX . "currency` ORDER BY `title`");
        $mad = null;
        foreach ($query->rows as $row) {
            if (strtoupper($row['code']) === 'MAD') {
                $mad = (float) $row['value'];
            }
        }
        $list = array();
        foreach ($query->rows as $row) {
            if (strtoupper($row['code']) === 'MAD') {
                continue;
            }
            $rate = $mad ? \Cmi\Amounts::rateBetween((float) $row['value'], $mad, false) : 0.0;
            $list[] = array(
                'code' => strtoupper($row['code']),
                'title' => $row['title'],
                'status' => (int) $row['status'],
                // How much of the currency 1 MAD is worth, by OpenCart's rates.
                'opencart' => $rate > 0 ? round(1 / $rate, 6) : 0,
            );
        }

        return $list;
    }

    public function getDeleteDataSetting(): bool
    {
        $query = $this->db->query("SELECT `value` FROM `" . DB_PREFIX . "setting` WHERE `store_id` = '0' AND `code` = '" . $this->db->escape(\Cmi\Settings::DATA_CODE) . "' AND `key` = '" . $this->db->escape(\Cmi\Settings::DELETE_DATA_KEY) . "' LIMIT 1");

        return $query->num_rows && (string) $query->row['value'] === '1';
    }

    public function setDeleteDataSetting(bool $delete)
    {
        $this->db->query("DELETE FROM `" . DB_PREFIX . "setting` WHERE `store_id` = '0' AND `code` = '" . $this->db->escape(\Cmi\Settings::DATA_CODE) . "' AND `key` = '" . $this->db->escape(\Cmi\Settings::DELETE_DATA_KEY) . "'");
        $this->db->query("INSERT INTO `" . DB_PREFIX . "setting` SET `store_id` = '0', `code` = '" . $this->db->escape(\Cmi\Settings::DATA_CODE) . "', `key` = '" . $this->db->escape(\Cmi\Settings::DELETE_DATA_KEY) . "', `value` = '" . ($delete ? '1' : '0') . "', `serialized` = '0'");
    }
}
