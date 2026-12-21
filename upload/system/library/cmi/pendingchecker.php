<?php
/**
 * CMI payment extension for OpenCart.
 *
 * @author  CMI
 * @license GPL-3.0-or-later
 */

namespace Cmi;

/**
 * Automatic checks (Complete Kit), read-only towards CMI: they only ever send status queries,
 * never confirm, void or refund.
 *
 * - Orders left unpaid: the CMI callback failed or never came, or the customer was declined and
 *   left (CMI then sends nothing). Checked about 15 minutes, 1 h 15 and 7 h 15 after the
 *   customer was sent to CMI.
 * - Payments whose callback was answered ACTION=POSTAUTH: checked 5 minutes later that CMI
 *   captured them. If CMI still shows a pre-authorization, the order goes back to
 *   "Pre-authorized" for the merchant to confirm or void.
 */
class PendingChecker
{
    /** @var Settings */
    private $settings;
    /** @var Repository */
    private $repository;
    /** @var Manager */
    private $manager;
    /** @var OrderGateway */
    private $orders;
    /** @var callable */
    private $translate;

    public function __construct(Settings $settings, Repository $repository, Manager $manager, OrderGateway $orders, callable $translate)
    {
        $this->settings = $settings;
        $this->repository = $repository;
        $this->manager = $manager;
        $this->orders = $orders;
        $this->translate = $translate;
    }

    /**
     * Run the checks that are due, within a time budget.
     *
     * @return int number of payments checked
     */
    public function runDue(int $limit = 20, int $seconds = 20): int
    {
        if (!$this->settings->isApiEnabled()) {
            return 0;
        }
        $deadline = microtime(true) + $seconds;
        $checked = 0;
        foreach ($this->repository->findDueChecks(time(), $limit) as $transaction) {
            if (microtime(true) > $deadline) {
                break;
            }
            if ($this->check($transaction)) {
                ++$checked;
            }
        }

        return $checked;
    }

    public function check(Transaction $transaction): bool
    {
        if (!$this->repository->acquireLock($transaction)) {
            return false;
        }
        try {
            $transaction = $this->repository->refresh($transaction);
            if ((int) $transaction->get('next_check_at') <= 0) {
                return false;
            }

            return $transaction->get('check_kind') === Transaction::CHECK_CAPTURE
                ? $this->checkCapture($transaction)
                : $this->checkPending($transaction);
        } finally {
            $this->repository->releaseLock($transaction);
        }
    }

    private function checkPending(Transaction $transaction): bool
    {
        $order = $this->orders->getOrder($transaction->orderId());
        if (!PaymentState::isAwaitingPayment($transaction->state()) || !$order || (int) $order['order_status_id'] !== 0) {
            $this->stop($transaction);

            return false;
        }
        $checksDone = (int) $transaction->get('pending_checks') + 1;
        $lastCheck = PaymentState::pendingCheckDelay($checksDone) === null;
        try {
            $status = $this->manager->queryStatus($transaction);
            if (!TransactionGuard::isNotFound($status) && PaymentState::pendingCheckApplies((string) $status['TRANS_STAT'], $lastCheck, (string) $status['ProcReturnCode'])) {
                $result = $this->manager->sync($transaction, $status);
                $transaction = $this->repository->refresh($transaction);
                // Another website's payment will not become this order's: stop checking.
                if ($result['status'] === 'FOREIGN' || !PaymentState::isAwaitingPayment($transaction->state())) {
                    $this->stop($transaction);

                    return true;
                }
            }
        } catch (ApiException $e) {
            $this->repository->log($transaction, Repository::LOG_WARNING, 'log_auto_unreachable', array('%error%' => $e->getMessage()));
        }
        $this->schedule($transaction, $checksDone);

        return true;
    }

    private function checkCapture(Transaction $transaction): bool
    {
        if ($transaction->state() !== PaymentState::CONFIRMED) {
            $this->stop($transaction);

            return false;
        }
        $checksDone = (int) $transaction->get('pending_checks') + 1;
        try {
            $status = $this->manager->queryStatus($transaction);
            $transStat = strtoupper(trim((string) $status['TRANS_STAT']));
            if (PaymentState::isCapturedTransStat($transStat) || $transStat === 'V') {
                // Captured as expected (or voided in the CMI back office meanwhile).
                $result = $this->manager->sync($transaction, $status);
                if (in_array($result['status'], array('APPROVED', 'PARTIALLY_REFUNDED', 'REFUNDED', 'VOIDED'), true)) {
                    $this->stop($this->repository->refresh($transaction));

                    return true;
                }
            } elseif ($transStat === 'A') {
                // CMI did not capture: the order goes back to "Pre-authorized", for the merchant.
                $result = $this->manager->sync($transaction, $status);
                if ($result['status'] === 'PRE_AUTHORIZED') {
                    $transaction = $this->repository->refresh($transaction);
                    $this->repository->log($transaction, Repository::LOG_WARNING, 'log_capture_failed', array('%oid%' => $transaction->oid()));
                    $order = $this->orders->getOrder($transaction->orderId());
                    if ($order && (int) $order['order_status_id'] > 0) {
                        $this->orders->addHistory($transaction->orderId(), (int) $order['order_status_id'], (string) call_user_func($this->translate, 'log_capture_failed', array('%oid%' => $transaction->oid())), false);
                    }
                    $this->stop($transaction);

                    return true;
                }
            }
        } catch (ApiException $e) {
            $this->repository->log($transaction, Repository::LOG_WARNING, 'log_auto_unreachable', array('%error%' => $e->getMessage()));
        }
        $transaction = $this->repository->refresh($transaction);
        if ($transaction->state() !== PaymentState::CONFIRMED) {
            $this->stop($transaction);

            return true;
        }
        $this->schedule($transaction, $checksDone);

        return true;
    }

    private function schedule(Transaction $transaction, int $checksDone)
    {
        $delay = PaymentState::pendingCheckDelay($checksDone);
        $transaction->set('pending_checks', $checksDone);
        $transaction->set('next_check_at', $delay !== null ? time() + $delay : 0);
        if ($delay === null) {
            $transaction->set('check_kind', '');
        }
        $this->repository->save($transaction);
    }

    private function stop(Transaction $transaction)
    {
        $transaction->set('next_check_at', 0);
        $transaction->set('check_kind', '');
        $this->repository->save($transaction);
    }
}
