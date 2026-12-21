<?php
/**
 * CMI payment extension for OpenCart.
 *
 * @author  CMI
 * @license GPL-3.0-or-later
 */

namespace Cmi;

/**
 * Orders paid, or being paid, with version 1.x: it sent the order number as the OrderId and kept
 * no record of its own. A transaction is created for them when they are first needed.
 */
class Legacy
{
    /** @var Repository */
    private $repository;
    /** @var OrderGateway */
    private $orders;
    /** @var PaymentRequest */
    private $payments;
    /** @var Settings */
    private $settings;

    public function __construct(Repository $repository, OrderGateway $orders, PaymentRequest $payments, Settings $settings)
    {
        $this->repository = $repository;
        $this->orders = $orders;
        $this->payments = $payments;
        $this->settings = $settings;
    }

    /**
     * A 1.x payment still in progress when the extension was updated: the order is unplaced
     * (status 0) and paid with CMI. @return Transaction|null
     */
    public function forInFlightOrder(int $orderId)
    {
        $order = $this->orders->getOrder($orderId);
        if (!$order || $order['payment_code'] !== 'cmi' || (int) $order['order_status_id'] !== 0 || $this->repository->findByOrder($orderId)) {
            return null;
        }

        return $this->create($order, PaymentState::INITIATED);
    }

    /**
     * Any order paid with CMI that has no record yet (the merchant opens it, or clicks Check CMI).
     * @return Transaction|null
     */
    public function forOrder(array $order)
    {
        if ($order['payment_code'] !== 'cmi') {
            return null;
        }
        $existing = $this->repository->findByOrder((int) $order['order_id']);
        if ($existing) {
            return $existing;
        }
        $status = (int) $order['order_status_id'];
        $state = '';
        // Version 1.x moved declined payments to its "Pending Status" setting.
        $declinedStatus = (int) $this->settings->get('pending_status_id');
        if ($status === 0) {
            $state = PaymentState::INITIATED;
        } elseif ($declinedStatus > 0 && $status === $declinedStatus && $status !== $this->settings->capturedStatusId()) {
            $state = PaymentState::FAILED;
        } elseif ($status === $this->settings->capturedStatusId() || $this->orders->isPaidStatus($status)) {
            $state = PaymentState::CONFIRMED;
        }

        return $this->create($order, $state);
    }

    private function create(array $order, string $state): Transaction
    {
        $charge = $this->payments->charge($order);
        $transaction = new Transaction(array(
            'order_id' => (int) $order['order_id'],
            'store_id' => (int) $order['store_id'],
            'oid' => (string) (int) $order['order_id'],
            'attempt' => 0,
            'payment_state' => $state,
            'legacy' => 1,
            'sent_at' => (int) strtotime((string) $order['date_added']),
            'client_id' => $this->settings->clientId(),
            'order_currency' => strtoupper((string) $order['currency_code']),
            'amount_order' => round((float) $order['total'] * max(0.000001, (float) $order['currency_value']), 2),
        ));
        if (is_array($charge)) {
            // Version 1.x converted other currencies with its own rounding, at the rate of that day:
            // the amount is only known for MAD orders. Callbacks still accept 1% of difference.
            $transaction->set('amount_charged', $charge['amount_charged']);
            $transaction->set('rate', $charge['rate']);
            if ($charge['order_currency'] !== PaymentRequest::MAD && $state !== PaymentState::INITIATED) {
                $transaction->set('amount_charged', 0);
            }
        }
        $this->repository->save($transaction);
        $this->repository->log($transaction, Repository::LOG_INFO, 'log_legacy_created', array('%oid%' => $transaction->oid()));

        return $transaction;
    }
}
