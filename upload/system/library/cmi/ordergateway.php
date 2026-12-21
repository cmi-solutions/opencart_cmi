<?php
/**
 * CMI payment extension for OpenCart.
 *
 * @author  CMI
 * @license GPL-3.0-or-later
 */

namespace Cmi;

/**
 * Reads and moves OpenCart orders. The storefront changes statuses with OpenCart's own order
 * history (stock, coupons, e-mails); the admin asks the storefront to do it.
 */
interface OrderGateway
{
    /** The order (OpenCart's order row: order_id, order_status_id, total, currency_code...), or null. */
    public function getOrder(int $orderId);

    /**
     * Add a status to the order's history (status 0 is never set).
     *
     * @return bool whether the status was changed with OpenCart's full order logic
     */
    public function addHistory(int $orderId, int $orderStatusId, string $comment, bool $notify = false): bool;

    /** Whether the status counts as paid for the shop (a "processing" or "complete" status, or the captured status). */
    public function isPaidStatus(int $orderStatusId): bool;
}
