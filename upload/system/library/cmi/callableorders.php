<?php
/**
 * CMI payment extension for OpenCart.
 *
 * @author  CMI
 * @license GPL-3.0-or-later
 */

namespace Cmi;

/**
 * OrderGateway built from functions: the storefront passes OpenCart's checkout/order model, the
 * admin its own way of changing a status.
 */
class CallableOrders implements OrderGateway
{
    /** @var callable fn(int): ?array */
    private $get;
    /** @var callable fn(int, int, string, bool): bool */
    private $add;
    /** @var int[] */
    private $paidStatuses;

    /** @param int[] $paidStatuses OpenCart's processing and complete statuses, and the captured status */
    public function __construct(callable $get, callable $add, array $paidStatuses)
    {
        $this->get = $get;
        $this->add = $add;
        $this->paidStatuses = array_values(array_unique(array_filter(array_map('intval', $paidStatuses))));
    }

    public function getOrder(int $orderId)
    {
        $order = call_user_func($this->get, $orderId);

        return is_array($order) && !empty($order) ? $order : null;
    }

    public function addHistory(int $orderId, int $orderStatusId, string $comment, bool $notify = false): bool
    {
        if ($orderStatusId <= 0) {
            return false;
        }

        return (bool) call_user_func($this->add, $orderId, $orderStatusId, $comment, $notify);
    }

    public function isPaidStatus(int $orderStatusId): bool
    {
        return $orderStatusId > 0 && in_array($orderStatusId, $this->paidStatuses, true);
    }

    /**
     * The statuses that mean "paid" for the shop.
     *
     * @param object $config OpenCart Config
     *
     * @return int[]
     */
    public static function paidStatuses($config, Settings $settings): array
    {
        $statuses = array_merge((array) $config->get('config_processing_status'), (array) $config->get('config_complete_status'));
        $statuses[] = $settings->capturedStatusId();
        // A pre-authorization is not a payment, even when the merchant counts its status as "processing".
        $statuses = array_diff(array_map('intval', $statuses), array($settings->preauthorizedStatusId()));

        return array_values($statuses);
    }
}
