<?php
/**
 * CMI payment extension for OpenCart.
 *
 * @author  CMI
 * @license GPL-3.0-or-later
 */

namespace Cmi;

/**
 * Merchant operations on a CMI payment (Complete Kit): Confirm, Void, Refund and Check CMI,
 * and bringing an order in line with CMI's records.
 *
 * Every operation first checks, read-only, that the CMI transaction behind the OrderId is
 * this order's own payment, and that CMI's current state allows it.
 *
 * Texts are language keys with their values ("%transid%"...): the payment history stores them
 * and shows them in the reader's language; order history comments are written in the language
 * of the request, through the translator given.
 */
class Manager
{
    /** @var Settings */
    private $settings;
    /** @var Repository */
    private $repository;
    /** @var OrderGateway */
    private $orders;
    /** @var ApiClient */
    private $api;
    /** @var callable fn(string $key, array $params): string */
    private $translate;

    public function __construct(Settings $settings, Repository $repository, OrderGateway $orders, ApiClient $api, callable $translate)
    {
        $this->settings = $settings;
        $this->repository = $repository;
        $this->orders = $orders;
        $this->api = $api;
        $this->translate = $translate;
    }

    // ── Merchant actions ─────────────────────────────────────────────────────

    /** Capture a pre-authorization (PostAuth). */
    public function confirm(Transaction $transaction): ActionResult
    {
        if ($transaction->state() === PaymentState::CONFIRMED) {
            return ActionResult::ok('msg_already_confirmed', array(), 'already_confirmed');
        }
        if (!PaymentState::canConfirm($transaction->state())) {
            return ActionResult::error('msg_not_preauthorized', array(), 'not_preauthorized');
        }

        return $this->locked($transaction, function (Transaction $transaction) {
            if (!PaymentState::canConfirm($transaction->state())) {
                return ActionResult::error('msg_not_preauthorized', array(), 'not_preauthorized');
            }
            $guard = $this->guard($transaction, 'confirm');
            if ($guard !== null) {
                return $guard;
            }
            $answer = $this->call('PostAuth', $transaction);
            if ($answer instanceof ActionResult) {
                return $answer;
            }
            if ((isset($answer['Response']) ? $answer['Response'] : '') !== 'Approved') {
                return $this->rejected($transaction, $answer, 'msg_confirm_refused');
            }
            $transaction->addOwnIds($answer);
            $transaction->set('trans_stat', 'C');
            $this->setPaymentState($transaction, PaymentState::CONFIRMED, $answer);
            $params = array('%transid%' => $this->na(isset($answer['TransId']) ? $answer['TransId'] : ''));
            $this->markPaid($transaction, 'log_confirmed', $params);
            $this->repository->log($transaction, Repository::LOG_INFO, 'log_confirmed', $params);

            return ActionResult::ok('log_confirmed', $params);
        });
    }

    /** Cancel a pre-authorization (Void). */
    public function void(Transaction $transaction): ActionResult
    {
        if (in_array($transaction->state(), array(PaymentState::VOIDED, PaymentState::CLIENT_CANCELLED), true)) {
            return ActionResult::ok('msg_already_cancelled', array(), 'already_cancelled');
        }
        if (!PaymentState::canConfirm($transaction->state())) {
            return ActionResult::error('msg_void_not_preauthorized', array(), 'not_preauthorized');
        }

        return $this->locked($transaction, function (Transaction $transaction) {
            if (!PaymentState::canConfirm($transaction->state())) {
                return ActionResult::error('msg_void_not_preauthorized', array(), 'not_preauthorized');
            }
            $guard = $this->guard($transaction, 'void');
            if ($guard !== null) {
                return $guard;
            }
            $answer = $this->call('Void', $transaction);
            if ($answer instanceof ActionResult) {
                return $answer;
            }
            if ((isset($answer['Response']) ? $answer['Response'] : '') !== 'Approved') {
                return $this->rejected($transaction, $answer, 'msg_void_refused');
            }
            $transaction->addOwnIds($answer);
            $transaction->set('trans_stat', 'V');
            $this->setPaymentState($transaction, PaymentState::VOIDED, $answer);
            $params = array('%transid%' => $this->na(isset($answer['TransId']) ? $answer['TransId'] : ''));
            $this->setStatus($transaction, $this->settings->voidedStatusId(), 'log_voided', $params);
            $this->repository->log($transaction, Repository::LOG_INFO, 'log_voided', $params);

            return ActionResult::ok('log_voided', $params);
        });
    }

    /**
     * Refund a captured payment (Credit), fully or partly.
     *
     * @param float|null $amount amount in MAD (null: the whole remaining balance)
     */
    public function refund(Transaction $transaction, $amount, string $reason = ''): ActionResult
    {
        if (!PaymentState::canRefund($transaction->state())) {
            return ActionResult::error('msg_refund_not_captured', array(), 'not_captured');
        }
        if (!$transaction->hasKnownAmount()) {
            return ActionResult::error('msg_refund_amount_unknown', array(), 'amount_unknown');
        }
        $balance = $transaction->balance();
        $refund = $amount !== null ? (float) $amount : $balance['remaining'];
        if ($refund <= 0) {
            return ActionResult::error('msg_refund_invalid', array(), 'invalid_amount');
        }
        if ($refund > $balance['remaining'] + 0.001) {
            return ActionResult::error('msg_refund_exceeded', array(
                '%amount%' => Protocol::formatAmount($refund),
                '%remaining%' => Protocol::formatAmount($balance['remaining']),
                '%currency%' => (string) $transaction->get('currency_iso'),
            ), 'amount_exceeded');
        }

        return $this->locked($transaction, function (Transaction $transaction) use ($refund, $reason) {
            if (!PaymentState::canRefund($transaction->state())) {
                return ActionResult::error('msg_refund_not_captured', array(), 'not_captured');
            }
            $balance = $transaction->balance();
            if ($refund > $balance['remaining'] + 0.001) {
                return ActionResult::error('msg_refund_exceeded', array(
                    '%amount%' => Protocol::formatAmount($refund),
                    '%remaining%' => Protocol::formatAmount($balance['remaining']),
                    '%currency%' => (string) $transaction->get('currency_iso'),
                ), 'amount_exceeded');
            }
            $guard = $this->guard($transaction, 'refund');
            if ($guard !== null) {
                return $guard;
            }
            // A refund made in the CMI back office is not recorded here yet: the balance would be wrong.
            $cmiRefunded = $this->refundedOnCmi($transaction);
            if ($cmiRefunded !== null && $cmiRefunded > $balance['refunded'] + 0.009) {
                return ActionResult::error('msg_refund_out_of_sync', array(
                    '%cmi%' => Protocol::formatAmount($cmiRefunded),
                    '%recorded%' => Protocol::formatAmount($balance['refunded']),
                    '%currency%' => (string) $transaction->get('currency_iso'),
                ), 'out_of_sync');
            }
            $rate = (float) $transaction->get('rate');
            $remainingOrder = max(0.0, (float) $transaction->get('amount_order') - Amounts::fromCharged($balance['refunded'], $rate));
            $split = Amounts::splitRefund($refund, $balance['remaining'], $remainingOrder, $rate);

            $answer = $this->call('Credit', $transaction, Protocol::formatAmount($split['charged']));
            if ($answer instanceof ActionResult) {
                return $answer;
            }
            if ((isset($answer['Response']) ? $answer['Response'] : '') !== 'Approved') {
                return $this->rejected($transaction, $answer, 'msg_refund_refused');
            }
            $transaction->addOwnIds($answer);
            $transaction->set('refunded', round((float) $transaction->get('refunded') + $split['charged'], 2));
            $after = $transaction->balance();
            $full = $split['full'] || $after['remaining'] <= 0.001;
            $this->setPaymentState($transaction, $full ? PaymentState::REFUNDED : PaymentState::CONFIRMED, $answer);
            $params = array(
                '%amount%' => Protocol::formatAmount($split['charged']),
                '%currency%' => (string) $transaction->get('currency_iso'),
                '%order_amount%' => $transaction->isConverted() ? sprintf(' (%s %s)', Protocol::formatAmount($split['order']), $transaction->get('order_currency')) : '',
                '%transid%' => $this->na(isset($answer['TransId']) ? $answer['TransId'] : ''),
                '%refunded%' => Protocol::formatAmount($after['refunded']),
                '%total%' => Protocol::formatAmount($after['total']),
                '%reason%' => $reason !== '' ? ' ' . $this->t('log_refund_reason', array('%reason%' => $reason)) : '',
            );
            if ($full) {
                $this->setStatus($transaction, $this->settings->refundedStatusId(), 'log_refunded', $params);
            } else {
                $this->comment($transaction, 'log_refunded', $params);
            }
            $this->repository->log($transaction, Repository::LOG_INFO, 'log_refunded', $params);

            return ActionResult::ok('log_refunded', $params);
        });
    }

    /** Check CMI: read the payment's state at CMI and bring the order in line. */
    public function check(Transaction $transaction): ActionResult
    {
        return $this->locked($transaction, function (Transaction $transaction) {
            $result = $this->sync($transaction);

            return new ActionResult(!in_array($result['status'], array('ERROR', 'FOREIGN'), true), $result['key'], $result['params'], $result['status']);
        });
    }

    /**
     * Days since the pre-authorization, according to CMI, when the merchant should inform the
     * customer before confirming (0 otherwise). Advisory only.
     */
    public function preauthWarningDays(Transaction $transaction): int
    {
        $preauthAt = (int) $transaction->get('preauth_at');
        if ($this->settings->isApiEnabled()) {
            try {
                $status = $this->api->request('ORDERSTATUS', $transaction);
                if ($status['TRANS_STAT'] === 'A') {
                    $authTime = TransactionGuard::parseCmiDatetime((string) $status['AUTH_DTTM']);
                    $preauthAt = $authTime ? $authTime : $preauthAt;
                }
            } catch (ApiException $e) {
                // Advisory only: confirm() runs its own checks.
            }
        }

        return PaymentState::preauthWarningDays($preauthAt, time());
    }

    // ── Shared with the callback handler and the automatic checks ─────────────

    /** Move the order to the "captured" status chosen in the settings, unless already paid. */
    public function markPaid(Transaction $transaction, string $key, array $params)
    {
        $order = $this->orders->getOrder($transaction->orderId());
        if (!$order) {
            return;
        }
        $current = (int) $order['order_status_id'];
        $captured = $this->settings->capturedStatusId();
        if ($captured > 0 && $current !== $captured && ($current === 0 || $current === $this->settings->preauthorizedStatusId() || !$this->orders->isPaidStatus($current))) {
            $this->orders->addHistory($transaction->orderId(), $captured, $this->t($key, $params), false);
        }
    }

    /** @throws ApiException */
    public function queryStatus(Transaction $transaction): array
    {
        return $this->api->request('ORDERSTATUS', $transaction);
    }

    /**
     * Bring the order in line with CMI's state of the payment (the caller holds the lock).
     *
     * @param array|null $known ORDERSTATUS answer already fetched
     *
     * @return array{status: string, key: string, params: array}
     *                                                           status: VOIDED, REFUNDED, PARTIALLY_REFUNDED, PRE_AUTHORIZED, APPROVED, DECLINED,
     *                                                           PENDING_BANK, FIRST_COMMIT, REVERSAL, NOT_FOUND, FOREIGN, UNKNOWN or ERROR
     */
    public function sync(Transaction $transaction, $known = null): array
    {
        if (!$this->settings->isApiEnabled()) {
            return $this->result('ERROR', 'msg_api_not_configured');
        }
        try {
            $status = $known !== null ? $known : $this->api->request('ORDERSTATUS', $transaction);
        } catch (ApiException $e) {
            return $this->result('ERROR', 'msg_check_failed', array('%error%' => $e->getMessage()));
        }

        $verified = $this->verify($transaction, $status);
        if ($verified instanceof ActionResult) {
            if ($verified->code === 'not_found') {
                $this->repository->log($transaction, Repository::LOG_INFO, 'log_check_not_found');

                return $this->result('NOT_FOUND', 'msg_check_not_found');
            }

            return $this->result($verified->code === 'verification_failed' ? 'ERROR' : 'FOREIGN', $verified->key, $verified->params);
        }
        $history = $verified;

        $transStat = (string) $status['TRANS_STAT'];
        $chargeType = (string) $status['CHARGE_TYPE_CD'];
        $procCode = trim((string) $status['ProcReturnCode']);
        $transId = $this->na((string) $status['TransId']);
        $authCode = $this->na((string) $status['AuthCode']);
        $transaction->set('trans_stat', substr($transStat, 0, 8));

        // Voided on CMI.
        if ($transStat === 'V') {
            $this->setPaymentState($transaction, PaymentState::VOIDED, $status);
            $params = array('%transid%' => $transId);
            $this->setStatusIfNotAwaiting($transaction, $this->settings->voidedStatusId(), 'log_check_voided', $params);

            return $this->synced($transaction, 'VOIDED', 'log_check_voided', $params);
        }

        // Refunded (the last transaction is a Credit).
        if ($chargeType === 'C' && PaymentState::isCapturedTransStat($transStat)) {
            if (!$history) {
                $history = $this->history($transaction);
            }
            $totals = TransactionGuard::historyTotals($history);
            $this->recordBackOfficeRefunds($transaction, $totals);
            $partial = $totals['captured'] > 0
                ? $totals['refunded'] < $totals['captured']
                : $transaction->balance()['remaining'] > 0.001;
            if ($partial) {
                $this->setPaymentState($transaction, PaymentState::CONFIRMED, $status);
                $balance = $transaction->balance();
                $this->markPaid($transaction, 'log_check_captured', array('%label%' => $this->t('text_captured'), '%authcode%' => $authCode, '%transid%' => $transId));

                return $this->synced($transaction, 'PARTIALLY_REFUNDED', 'log_check_partly_refunded', array(
                    '%refunded%' => Protocol::formatAmount($balance['refunded']),
                    '%total%' => Protocol::formatAmount($balance['total']),
                    '%currency%' => (string) $transaction->get('currency_iso'),
                ));
            }
            $this->setPaymentState($transaction, PaymentState::REFUNDED, $status);
            $params = array('%transid%' => $transId);
            $this->setStatusIfNotAwaiting($transaction, $this->settings->refundedStatusId(), 'log_check_refunded', $params);

            return $this->synced($transaction, 'REFUNDED', 'log_check_refunded', $params);
        }

        // Pre-authorized, waiting for confirmation.
        if ($transStat === 'A') {
            $wasPaid = $transaction->state() === PaymentState::CONFIRMED;
            $this->setPaymentState($transaction, PaymentState::PRE_CONFIRMATION_REQUIRED, $status);
            $authTime = TransactionGuard::parseCmiDatetime((string) $status['AUTH_DTTM']);
            if ($authTime) {
                $transaction->set('preauth_at', $authTime);
                $this->repository->save($transaction);
            }
            $params = array('%authcode%' => $authCode, '%transid%' => $transId);
            $order = $this->orders->getOrder($transaction->orderId());
            $current = $order ? (int) $order['order_status_id'] : -1;
            if ($current === 0 || $wasPaid || $current === $this->settings->capturedStatusId()) {
                $this->setStatus($transaction, $this->settings->preauthorizedStatusId(), 'log_check_preauthorized', $params);
            }

            return $this->synced($transaction, 'PRE_AUTHORIZED', 'log_check_preauthorized', $params);
        }

        // Captured or settled.
        if (PaymentState::isCapturedTransStat($transStat)) {
            $this->setPaymentState($transaction, PaymentState::CONFIRMED, $status);
            if (!$history) {
                $history = $this->history($transaction);
            }
            $this->recordBackOfficeRefunds($transaction, TransactionGuard::historyTotals($history));
            $params = array('%label%' => $transStat === 'S' ? $this->t('text_settled') : $this->t('text_captured'), '%authcode%' => $authCode, '%transid%' => $transId);
            $this->markPaid($transaction, 'log_check_captured', $params);

            return $this->synced($transaction, 'APPROVED', 'log_check_captured', $params);
        }

        // The query worked but CMI did not report the state: change nothing.
        if ($transStat === '' && ($procCode === '00' || strtolower((string) $status['Response']) === 'approved')) {
            return $this->synced($transaction, 'UNKNOWN', 'log_check_unknown_state');
        }

        // Declined.
        if ($transStat === 'D' || ($procCode !== '' && $procCode !== '00')) {
            if (PaymentState::isAwaitingPayment($transaction->state())) {
                $this->setPaymentState($transaction, PaymentState::FAILED, $status);
            }

            return $this->synced($transaction, 'DECLINED', 'log_check_declined', array(
                '%code%' => $procCode,
                '%error%' => (string) $status['ErrMsg'] !== '' ? (string) $status['ErrMsg'] : $this->t('text_declined'),
            ));
        }

        $transient = array(
            'PN' => array('PENDING_BANK', 'log_check_pending_bank'),
            'NW' => array('FIRST_COMMIT', 'log_check_in_progress'),
            'R' => array('REVERSAL', 'log_check_reversal'),
        );
        if (isset($transient[$transStat])) {
            return $this->synced($transaction, $transient[$transStat][0], $transient[$transStat][1]);
        }

        return $this->synced($transaction, 'UNKNOWN', 'log_check_unexpected', array('%answer%' => (string) $status['Response']));
    }

    // ── Ownership and state guard ────────────────────────────────────────────

    /**
     * Read-only check that the CMI transaction behind the OrderId exists and is this order's
     * own payment, run before any PostAuth, Void, Credit and before any status sync.
     *
     * @return string[]|ActionResult the ORDERHISTORY lines read (possibly none), or why not
     */
    private function verify(Transaction $transaction, array $status)
    {
        if (TransactionGuard::isNotFound($status)) {
            return ActionResult::error('msg_oid_not_found', array('%oid%' => $transaction->oid()), 'not_found');
        }
        $ours = $transaction->ownershipData();
        // ORDERSTATUS only shows the last transaction (e.g. the PostAuth or a refund): our
        // identifiers may only appear in the full history.
        $history = array();
        $verdict = TransactionGuard::ownership($status, $history, $ours);
        if ($verdict === TransactionGuard::FOREIGN) {
            try {
                $answer = $this->api->request('ORDERHISTORY', $transaction);
                $history = $answer['HISTORY'];
            } catch (ApiException $e) {
                return ActionResult::error('msg_verification_failed', array('%error%' => $e->getMessage()), 'verification_failed');
            }
            $verdict = TransactionGuard::ownership($status, $history, $ours);
        }
        if ($verdict !== TransactionGuard::OWNED) {
            $key = $verdict === TransactionGuard::UNVERIFIED ? 'msg_oid_unverified' : 'msg_oid_foreign';
            $params = array('%oid%' => $transaction->oid());
            $this->repository->log($transaction, Repository::LOG_WARNING, $key, $params);

            return ActionResult::error($key, $params, $verdict === TransactionGuard::UNVERIFIED ? 'unverified' : 'foreign');
        }
        if ($transaction->addOwnIds($status)) {
            $this->repository->save($transaction);
        }

        return $history;
    }

    /**
     * Verify ownership and CMI's state before an action; null when it may be sent.
     * When CMI's state differs (e.g. confirmed in the CMI back office), the order is brought in
     * line first, then the refusal is explained.
     *
     * @return ActionResult|null
     */
    private function guard(Transaction $transaction, string $action)
    {
        try {
            $status = $this->api->request('ORDERSTATUS', $transaction);
        } catch (ApiException $e) {
            return ActionResult::error('msg_verification_failed', array('%error%' => $e->getMessage()), 'verification_failed');
        }
        $verified = $this->verify($transaction, $status);
        if ($verified instanceof ActionResult) {
            return $verified;
        }
        $reason = TransactionGuard::actionBlockReason($action, (string) $status['TRANS_STAT'], (string) $status['CHARGE_TYPE_CD']);
        if ($reason === '') {
            return null;
        }
        $keys = array(
            'not_preauthorized' => 'msg_guard_not_preauthorized',
            'already_captured' => 'msg_guard_already_captured',
            'not_captured' => 'msg_guard_not_captured',
            'voided' => 'msg_guard_voided',
            'unknown_state' => 'msg_guard_unknown_state',
        );
        $params = array();
        if ($reason !== 'unknown_state') {
            $before = $this->snapshot($transaction);
            $this->sync($transaction, $status);
            $params['%updated%'] = $before !== $this->snapshot($transaction) ? ' ' . $this->t('msg_order_updated_to_match') : '';
        } else {
            $params['%updated%'] = '';
        }

        return ActionResult::error(isset($keys[$reason]) ? $keys[$reason] : 'msg_guard_unknown_state', $params, $reason);
    }

    // ── Helpers ──────────────────────────────────────────────────────────────

    private function snapshot(Transaction $transaction): array
    {
        $order = $this->orders->getOrder($transaction->orderId());

        return array($transaction->state(), $order ? (int) $order['order_status_id'] : -1);
    }

    /** @return string[] ORDERHISTORY lines, or none when CMI's history can't be read */
    private function history(Transaction $transaction): array
    {
        try {
            $answer = $this->api->request('ORDERHISTORY', $transaction);

            return $answer['HISTORY'];
        } catch (ApiException $e) {
            return array();
        }
    }

    /** Total refunded on CMI (MAD), or null when CMI's history can't be read. @return float|null */
    private function refundedOnCmi(Transaction $transaction)
    {
        $totals = TransactionGuard::historyTotals($this->history($transaction));

        return $totals['captured'] > 0 ? round($totals['refunded'] / 100, 2) : null;
    }

    /** Record refunds made directly in the CMI back office, so the balance here matches CMI. */
    private function recordBackOfficeRefunds(Transaction $transaction, array $totals)
    {
        if ($totals['captured'] <= 0 || !$transaction->hasKnownAmount()) {
            return;
        }
        $cmiRefunded = round(min($totals['refunded'] / 100, (float) $transaction->get('amount_charged')), 2);
        $missing = round($cmiRefunded - (float) $transaction->get('refunded'), 2);
        if ($missing <= 0.009) {
            return;
        }
        $transaction->set('refunded', $cmiRefunded);
        $this->repository->save($transaction);
        $params = array('%amount%' => Protocol::formatAmount($missing), '%currency%' => (string) $transaction->get('currency_iso'));
        $this->repository->log($transaction, Repository::LOG_INFO, 'log_check_backoffice_refund', $params);
        $this->comment($transaction, 'log_check_backoffice_refund', $params);
    }

    /** @return array<string, mixed>|ActionResult */
    private function call(string $type, Transaction $transaction, $total = null)
    {
        try {
            return $this->api->request($type, $transaction, $total);
        } catch (ApiException $e) {
            $params = array('%error%' => $e->getMessage());
            $this->repository->log($transaction, Repository::LOG_ERROR, 'msg_api_unreachable', $params);

            return ActionResult::error('msg_api_unreachable', $params, 'api_error');
        }
    }

    private function rejected(Transaction $transaction, array $answer, string $key): ActionResult
    {
        $error = trim((string) (isset($answer['ErrMsg']) ? $answer['ErrMsg'] : ''));
        $params = array('%error%' => $error !== '' ? ' ' . $error : '');
        $this->repository->log($transaction, Repository::LOG_ERROR, $key, $params);

        return ActionResult::error($key, $params, 'rejected');
    }

    private function setPaymentState(Transaction $transaction, string $state, array $answer)
    {
        $transaction->set('payment_state', $state);
        $transaction->setLastResponse($answer);
        if ($state !== PaymentState::INITIATED) {
            $transaction->set('next_check_at', 0);
            $transaction->set('check_kind', '');
        }
        $this->repository->save($transaction);
    }

    /** Move the order to a status (0 and the current status are left alone). */
    private function setStatus(Transaction $transaction, int $statusId, string $key, array $params)
    {
        if ($statusId <= 0) {
            return;
        }
        $order = $this->orders->getOrder($transaction->orderId());
        if ($order && (int) $order['order_status_id'] !== $statusId) {
            $this->orders->addHistory($transaction->orderId(), $statusId, $this->t($key, $params), false);
        }
    }

    /** Same, unless the order was never placed (still status 0: nothing to cancel or refund). */
    private function setStatusIfNotAwaiting(Transaction $transaction, int $statusId, string $key, array $params)
    {
        $order = $this->orders->getOrder($transaction->orderId());
        if ($order && (int) $order['order_status_id'] !== 0) {
            $this->setStatus($transaction, $statusId, $key, $params);
        }
    }

    /** A comment in the order history, keeping its status. */
    private function comment(Transaction $transaction, string $key, array $params)
    {
        $order = $this->orders->getOrder($transaction->orderId());
        if ($order && (int) $order['order_status_id'] > 0) {
            $this->orders->addHistory($transaction->orderId(), (int) $order['order_status_id'], $this->t($key, $params), false);
        }
    }

    /** @return array{status: string, key: string, params: array} */
    private function synced(Transaction $transaction, string $status, string $key, array $params = array()): array
    {
        $this->repository->save($transaction);
        $this->repository->log($transaction, Repository::LOG_INFO, $key, $params);

        return $this->result($status, $key, $params);
    }

    private function result(string $status, string $key, array $params = array()): array
    {
        return array('status' => $status, 'key' => $key, 'params' => $params);
    }

    private function locked(Transaction $transaction, callable $operation): ActionResult
    {
        if (!$this->settings->isApiEnabled()) {
            return ActionResult::error('msg_api_not_configured', array(), 'not_configured');
        }
        if (!$this->repository->acquireLock($transaction)) {
            return ActionResult::error('msg_in_progress', array(), 'in_progress');
        }
        try {
            $fresh = $this->repository->refresh($transaction);

            return $operation($fresh);
        } finally {
            $this->repository->releaseLock($transaction);
        }
    }

    private function na(string $value): string
    {
        $value = trim($value);

        return $value !== '' ? $value : $this->t('text_na');
    }

    private function t(string $key, array $params = array()): string
    {
        return (string) call_user_func($this->translate, $key, $params);
    }
}
