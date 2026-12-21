<?php
/**
 * CMI payment extension for OpenCart.
 *
 * @author  CMI
 * @license GPL-3.0-or-later
 */

namespace Cmi;

/**
 * Processes the payment result CMI sends: server to server (callbackUrl) and through the
 * customer's browser (okUrl / failUrl). Both are signed with the store key, so both update the
 * payment: CMI's server callback normally arrives first, and the customer's return records the
 * result when it did not reach the shop (a shop CMI cannot call, a network failure).
 *
 * CMI only captures a payment when its callback is answered ACTION=POSTAUTH. An approval that
 * comes only through the customer's return is therefore still a pre-authorization at CMI: it is
 * recorded as pre-authorized, for the merchant to confirm. The extension never captures by itself.
 */
class CallbackHandler
{
    /** Answers CMI understands. */
    const ANSWER_POSTAUTH = 'ACTION=POSTAUTH';
    const ANSWER_APPROVED = 'APPROVED';
    const ANSWER_FAILURE = 'FAILURE';

    /** Seconds the customer's return waits for CMI's callback before recording the result itself. */
    const RETURN_WAIT_SECONDS = 6;

    /** @var Settings */
    private $settings;
    /** @var Repository */
    private $repository;
    /** @var OrderGateway */
    private $orders;
    /** @var Legacy */
    private $legacy;
    /** @var callable */
    private $translate;
    /** @var callable|null */
    private $logger;

    public function __construct(Settings $settings, Repository $repository, OrderGateway $orders, Legacy $legacy, callable $translate, $logger = null)
    {
        $this->settings = $settings;
        $this->repository = $repository;
        $this->orders = $orders;
        $this->legacy = $legacy;
        $this->translate = $translate;
        $this->logger = $logger;
    }

    /**
     * @param array<string, mixed> $fields   the raw POST fields CMI sent ($_POST, not OpenCart's escaped copy)
     * @param bool                 $isServer server callback (true) or browser return (false)
     *
     * @return array{transaction: Transaction|null, order_id: int, answer: string, valid: bool, approved: bool}
     */
    public function handle(array $fields, bool $isServer): array
    {
        $fields = array_filter($fields, 'is_scalar');
        $refused = array('transaction' => null, 'order_id' => 0, 'answer' => self::ANSWER_FAILURE, 'valid' => false, 'approved' => false);
        $source = $isServer ? 'callback' : 'browser return';
        // Only the values the signature covers are used (HTML-decoded): a value rewritten with
        // entities keeps its signature, so its raw form must never select or change anything.
        $signed = Protocol::signedValues($fields);
        $oid = (string) (isset($signed['oid']) ? $signed['oid'] : (isset($signed['ReturnOid']) ? $signed['ReturnOid'] : ''));
        if (!Protocol::isWellFormedOid($oid)) {
            $this->log(sprintf('CMI %s rejected: malformed OrderId.', $source));

            return $refused;
        }
        if (!Protocol::isValidCallback($fields, $this->settings->storeKey())) {
            $this->log(sprintf('CMI %s rejected: invalid signature (OrderId %s).', $source, $oid));

            return $refused;
        }
        $approved = Protocol::isApproved($signed);

        $transaction = $this->repository->findByOid($oid);
        if (!$transaction) {
            // A payment started with version 1.x just before the update (OrderId = order number).
            $transaction = ctype_digit($oid) ? $this->legacy->forInFlightOrder((int) $oid) : null;
            if (!$transaction) {
                $this->log(sprintf('CMI %s for an unknown OrderId: %s', $source, $oid));

                return $refused;
            }
        }
        $result = array('transaction' => $transaction, 'order_id' => $transaction->orderId(), 'answer' => self::ANSWER_APPROVED, 'valid' => true, 'approved' => $approved);

        if (!$isServer) {
            // CMI's callback normally arrives just before the customer: give it a moment, so the
            // order is updated (and the customer e-mailed) once, from the callback.
            $deadline = microtime(true) + self::RETURN_WAIT_SECONDS;
            while ($transaction->state() === PaymentState::INITIATED && microtime(true) < $deadline) {
                usleep(500000);
                $transaction = $this->repository->refresh($transaction);
            }
        }

        // A repeated callback, the customer's return or a merchant action may be running: process
        // them one at a time.
        $locked = $this->repository->acquireLockWaiting($transaction, 15);
        if (!$locked) {
            $this->log(sprintf('CMI %s processed while the payment was held by another request: OrderId %s', $source, $oid));
        }
        try {
            $transaction = $this->repository->refresh($transaction);
            $result['answer'] = $isServer ? $this->process($transaction, $signed) : $this->processReturn($transaction, $signed);
            $result['transaction'] = $this->repository->refresh($transaction);
        } finally {
            if ($locked) {
                $this->repository->releaseLock($transaction);
            }
        }

        return $result;
    }

    private function process(Transaction $transaction, array $fields): string
    {
        $approved = Protocol::isApproved($fields);
        $current = $transaction->state();
        $code = (string) (isset($fields['ProcReturnCode']) ? $fields['ProcReturnCode'] : '');
        $transId = $this->na(isset($fields['TransId']) ? $fields['TransId'] : '');
        $automatic = $this->settings->confirmationMode() === Settings::MODE_AUTOMATIC;

        if ($current === PaymentState::CONFIRMED) {
            // Already recorded as captured, possibly from another copy of CMI's result. CMI only
            // captures when CMI itself receives ACTION=POSTAUTH: repeat it until CMI is known to have captured.
            return $approved && $automatic && !PaymentState::isCapturedTransStat((string) $transaction->get('trans_stat'))
                ? self::ANSWER_POSTAUTH
                : self::ANSWER_APPROVED;
        }
        if (!PaymentState::acceptsCallback($current, $approved)) {
            // Late or repeated message (e.g. an earlier declined attempt): never downgrade the payment.
            $this->repository->log($transaction, Repository::LOG_INFO, 'log_callback_ignored', array(
                '%result%' => $this->t($approved ? 'text_an_approval' : 'text_a_failure'),
                '%code%' => $code,
                '%state%' => $this->t('state_' . ($current !== '' ? $current : 'none')),
            ));

            return self::ANSWER_APPROVED;
        }

        if (!$approved) {
            $this->decline($transaction, $fields, 'log_callback_declined');

            return self::ANSWER_APPROVED;
        }

        // Signed by CMI, so this should never happen: don't let CMI capture it.
        if ($this->refuseAmount($transaction, $fields)) {
            return self::ANSWER_FAILURE;
        }
        $transaction->addOwnIds($fields);

        if ($this->keptPreauthorized($transaction, $fields)) {
            return self::ANSWER_APPROVED;
        }

        $params = array('%transid%' => $transId);
        // Automatic confirmation: CMI captures the payment itself on the answer ACTION=POSTAUTH.
        if ($automatic) {
            $this->setState($transaction, PaymentState::CONFIRMED, $fields);
            if ($this->settings->isApiEnabled()) {
                // Complete Kit: check in a few minutes, read-only, that CMI really captured it (the
                // answer may not have reached CMI).
                $transaction->set('trans_stat', '');
                $transaction->set('pending_checks', 0);
                $transaction->set('check_kind', Transaction::CHECK_CAPTURE);
                $transaction->set('next_check_at', time() + PaymentState::CAPTURE_CHECK_DELAY);
                $this->repository->save($transaction);
            }
            $this->repository->log($transaction, Repository::LOG_INFO, 'log_callback_captured', $params);
            $this->setStatus($transaction, $this->settings->capturedStatusId(), 'log_callback_captured', $params);

            return self::ANSWER_POSTAUTH;
        }

        // Manual confirmation: the payment stays pre-authorized until the merchant confirms it.
        $transaction->set('preauth_at', time());
        $this->setState($transaction, PaymentState::PRE_CONFIRMATION_REQUIRED, $fields);
        $key = $this->settings->isApiEnabled() ? 'log_callback_preauthorized' : 'log_callback_preauthorized_standard';
        $this->repository->log($transaction, Repository::LOG_INFO, $key, $params);
        $this->setStatus($transaction, $this->settings->preauthorizedStatusId(), $key, $params);

        return self::ANSWER_APPROVED;
    }

    /**
     * The customer's return (okUrl / failUrl): records the result when CMI's callback has not
     * done it. Never changes a payment already recorded.
     */
    private function processReturn(Transaction $transaction, array $fields): string
    {
        $approved = Protocol::isApproved($fields);
        $current = $transaction->state();
        if (!PaymentState::isAwaitingPayment($current) || (!$approved && $current === PaymentState::FAILED)) {
            return self::ANSWER_APPROVED;
        }
        if (!$approved) {
            $this->decline($transaction, $fields, 'log_return_declined');

            return self::ANSWER_APPROVED;
        }
        if ($this->refuseAmount($transaction, $fields)) {
            return self::ANSWER_FAILURE;
        }
        $transaction->addOwnIds($fields);
        if ($this->keptPreauthorized($transaction, $fields)) {
            return self::ANSWER_APPROVED;
        }

        $params = array('%transid%' => $this->na(isset($fields['TransId']) ? $fields['TransId'] : ''));
        if ($this->settings->confirmationMode() === Settings::MODE_AUTOMATIC) {
            $key = $this->settings->isApiEnabled() ? 'log_return_not_captured' : 'log_return_not_captured_standard';
            $level = Repository::LOG_WARNING;
        } else {
            $key = $this->settings->isApiEnabled() ? 'log_callback_preauthorized' : 'log_callback_preauthorized_standard';
            $level = Repository::LOG_INFO;
        }
        $transaction->set('preauth_at', time());
        $this->setState($transaction, PaymentState::PRE_CONFIRMATION_REQUIRED, $fields);
        $this->repository->log($transaction, $level, $key, $params);
        $this->setStatus($transaction, $this->settings->preauthorizedStatusId(), $key, $params);

        return self::ANSWER_APPROVED;
    }

    private function decline(Transaction $transaction, array $fields, string $key)
    {
        $code = (string) (isset($fields['ProcReturnCode']) ? $fields['ProcReturnCode'] : '');
        $error = trim((string) (isset($fields['ErrMsg']) ? $fields['ErrMsg'] : ''));
        $this->setState($transaction, PaymentState::FAILED, $fields);
        // The order stays unplaced (OpenCart's "missing order"): the customer can pay again.
        $this->repository->log($transaction, Repository::LOG_WARNING, $key, array(
            '%error%' => $error !== '' ? substr($error, 0, 200) : $this->t('text_declined'),
            '%code%' => $code !== '' ? $code : '-',
        ));
    }

    /** Whether an approval does not match the payment sent (logged). Signed by CMI, so it should never happen. */
    private function refuseAmount(Transaction $transaction, array $fields): bool
    {
        $currency = trim((string) (isset($fields['currency']) ? $fields['currency'] : ''));
        if ($currency !== (string) $transaction->get('currency_num')) {
            $this->repository->log($transaction, Repository::LOG_ERROR, 'log_callback_wrong_currency', array(
                '%currency%' => $currency !== '' ? substr($currency, 0, 8) : '?',
                '%sent%' => (string) $transaction->get('currency_num'),
            ));

            return true;
        }
        $amount = Protocol::parseAmount(isset($fields['amount']) ? $fields['amount'] : '0');
        if (!Protocol::amountMatches($amount, (float) $transaction->get('amount_charged'), $transaction->isLegacy())) {
            $this->repository->log($transaction, Repository::LOG_ERROR, 'log_callback_wrong_amount', array(
                '%amount%' => Protocol::formatAmount($amount),
                '%sent%' => Protocol::formatAmount((float) $transaction->get('amount_charged')),
            ));

            return true;
        }

        return false;
    }

    /**
     * An approval that must not be captured: the order was cancelled meanwhile, or another attempt
     * already paid it. It is recorded as pre-authorized, never captured, so the merchant can void it.
     */
    private function keptPreauthorized(Transaction $transaction, array $fields): bool
    {
        $order = $this->orders->getOrder($transaction->orderId());
        $status = $order ? (int) $order['order_status_id'] : 0;
        $key = '';
        foreach ($this->repository->attemptsOf($transaction->orderId()) as $other) {
            if ($other->id() !== $transaction->id() && in_array($other->state(), array(PaymentState::CONFIRMED, PaymentState::PRE_CONFIRMATION_REQUIRED, PaymentState::REFUNDED), true)) {
                $key = 'log_callback_double_payment';
                $params = array('%transid%' => $this->na(isset($fields['TransId']) ? $fields['TransId'] : ''), '%other%' => $other->oid());
            }
        }
        if ($key === '' && $status > 0 && $status !== $this->settings->preauthorizedStatusId() && !$this->orders->isPaidStatus($status)) {
            $key = 'log_callback_after_cancel';
            $params = array('%transid%' => $this->na(isset($fields['TransId']) ? $fields['TransId'] : ''));
        }
        if ($key === '') {
            return false;
        }
        $transaction->set('preauth_at', time());
        $this->setState($transaction, PaymentState::PRE_CONFIRMATION_REQUIRED, $fields);
        $this->repository->log($transaction, Repository::LOG_WARNING, $key, $params);
        if ($status > 0) {
            $this->orders->addHistory($transaction->orderId(), $status, $this->t($key, $params), false);
        }
        $this->log('CMI: payment approved for order ' . $transaction->orderId() . ' that is cancelled or already paid (OrderId ' . $transaction->oid() . ').');

        return true;
    }

    private function setState(Transaction $transaction, string $state, array $fields)
    {
        $transaction->set('payment_state', $state);
        $transaction->setLastResponse($fields);
        $transaction->set('next_check_at', 0);
        $transaction->set('check_kind', '');
        $this->repository->save($transaction);
    }

    private function setStatus(Transaction $transaction, int $statusId, string $key, array $params)
    {
        $order = $this->orders->getOrder($transaction->orderId());
        if ($statusId > 0 && $order && (int) $order['order_status_id'] !== $statusId) {
            $this->orders->addHistory($transaction->orderId(), $statusId, $this->t($key, $params), false);
        }
    }

    private function na($value): string
    {
        $value = trim((string) $value);

        return $value !== '' ? substr($value, 0, 64) : $this->t('text_na');
    }

    private function t(string $key, array $params = array()): string
    {
        return (string) call_user_func($this->translate, $key, $params);
    }

    private function log(string $message)
    {
        if (is_callable($this->logger)) {
            call_user_func($this->logger, $message);
        }
    }
}
