<?php
/**
 * CMI payment extension for OpenCart.
 *
 * @author  CMI
 * @license GPL-3.0-or-later
 */

namespace Cmi;

/**
 * Prepares a payment: the amount CMI charges (always MAD), the transaction record, and the
 * signed form that sends the customer to CMI's payment page.
 */
class PaymentRequest
{
    const ERROR_RATE = 'rate';
    const ERROR_AMOUNT = 'amount';
    const ERROR_NAME = 'name';
    const ERROR_CONFIGURATION = 'configuration';

    const MAD = 'MAD';
    const MAD_NUMERIC = '504';

    /** @var Settings */
    private $settings;
    /** @var Repository */
    private $repository;
    /** @var callable fn(string $code): ?float, OpenCart's value of a currency (relative to the default currency) */
    private $currencyValue;

    public function __construct(Settings $settings, Repository $repository, callable $currencyValue)
    {
        $this->settings = $settings;
        $this->repository = $repository;
        $this->currencyValue = $currencyValue;
    }

    /**
     * What CMI will charge for an order.
     *
     * @param array $order OpenCart order row (total in the default currency, currency_code, currency_value)
     *
     * @return array|string the charge (client_id, currency_iso, currency_num, amount_charged, order_currency,
     *                      amount_order, rate), or an ERROR_* code when it cannot be paid with CMI
     */
    public function charge(array $order)
    {
        if (!$this->settings->isPaymentConfigured()) {
            return self::ERROR_CONFIGURATION;
        }
        $code = strtoupper(trim((string) $order['currency_code']));
        $orderValue = (float) $order['currency_value'];
        if ($orderValue <= 0) {
            $orderValue = 1.0;
        }
        // The order total in the order's currency, as OpenCart shows it to the customer.
        $amountOrder = round((float) $order['total'] * $orderValue, 2);
        $rate = $this->rate($code, $orderValue);
        if ($rate <= 0) {
            return self::ERROR_RATE;
        }
        $charged = Amounts::toCharged($amountOrder, $rate);
        // CMI accepts any amount above zero, once rounded to the cent as posted.
        if ($charged <= 0) {
            return self::ERROR_AMOUNT;
        }

        return array(
            'client_id' => $this->settings->clientId(),
            'currency_iso' => self::MAD,
            'currency_num' => self::MAD_NUMERIC,
            'amount_charged' => $charged,
            'order_currency' => $code,
            'amount_order' => $amountOrder,
            'rate' => $rate,
        );
    }

    /**
     * MAD per 1 unit of the order currency: 1 for MAD; else the manual rate set in the CMI
     * settings, else OpenCart's own rates (MAD must exist as a currency). 0 when none is usable:
     * an unconverted amount would be charged as MAD.
     */
    public function rate(string $code, float $orderValue): float
    {
        if ($code === self::MAD) {
            return 1.0;
        }
        $manual = $this->settings->manualRates();
        if (isset($manual[$code])) {
            return Amounts::rateFromManual($manual[$code]);
        }
        $madValue = call_user_func($this->currencyValue, self::MAD);
        if ($madValue === null || (float) $madValue <= 0) {
            return 0.0;
        }

        return Amounts::rateBetween($orderValue, (float) $madValue, false);
    }

    /** CMI receives names in Latin letters only: one typed only in Arabic would arrive empty. */
    public function hasValidName(array $order): bool
    {
        return Protocol::hasLatinName($order['payment_firstname'] . ' ' . $order['payment_lastname']);
    }

    /**
     * Record a new attempt to pay an order. The OrderId sent to CMI is the shop's prefix + the
     * order number, then "-1", "-2"... for the order's later attempts.
     */
    public function recordAttempt(array $order, array $charge): Transaction
    {
        $orderId = (int) $order['order_id'];
        $attempt = $this->repository->nextAttemptNumber($orderId);
        $base = (string) $orderId . ($attempt > 0 ? '-' . $attempt : '');
        $oid = TransactionGuard::applyOidPrefix($this->settings->oidPrefix(), $base);
        // A prefix changed back to an older one could give an OrderId already used.
        while ($this->repository->findByOid($oid) !== null) {
            ++$attempt;
            $oid = TransactionGuard::applyOidPrefix($this->settings->oidPrefix(), $orderId . '-' . $attempt);
        }
        $transaction = new Transaction(array(
            'order_id' => $orderId,
            'store_id' => (int) $order['store_id'],
            'oid' => $oid,
            'attempt' => $attempt,
            'payment_state' => PaymentState::INITIATED,
            // First time sent: CMI transactions older than this are not this order's.
            'sent_at' => time(),
        ));
        foreach ($charge as $field => $value) {
            $transaction->set($field, $value);
        }
        // The order may stay unpaid (callback lost, customer declined and left): the Complete Kit
        // checks CMI automatically.
        if ($this->settings->isApiEnabled()) {
            $transaction->set('check_kind', Transaction::CHECK_PENDING);
            $transaction->set('next_check_at', time() + (int) PaymentState::pendingCheckDelay(0));
        }
        $this->repository->save($transaction);

        return $transaction;
    }

    /**
     * The fields of the form posted to CMI's payment page, signed.
     *
     * @param array $order OpenCart order row
     * @param array $urls  ok (customer's return), callback, cancel (shopurl)
     *
     * @return array<string, string>
     */
    public function formFields(Transaction $transaction, array $order, string $languageCode, array $urls): array
    {
        $street = trim($order['payment_address_1'] . ' ' . $order['payment_address_2']);
        $fields = array(
            'clientid' => (string) $transaction->get('client_id'),
            // Always 3-D Secure, as CMI requires.
            'storetype' => '3d_pay_hosting',
            'hashAlgorithm' => 'ver3',
            'TranType' => 'PreAuth',
            'rnd' => bin2hex(random_bytes(10)),
            'lang' => $this->settings->paymentLanguage($languageCode),
            'currency' => (string) $transaction->get('currency_num'),
            'amount' => Protocol::formatAmount((float) $transaction->get('amount_charged')),
            'oid' => $transaction->oid(),
            'okUrl' => $urls['ok'],
            'failUrl' => $urls['ok'],
            'shopurl' => $urls['cancel'],
            // CMI calls the shop after each payment. The answer decides the capture: ACTION=POSTAUTH
            // in automatic confirmation, APPROVED in manual confirmation (stays pre-authorized).
            'callbackUrl' => $urls['callback'],
            'CallbackResponse' => 'true',
            'AutoRedirect' => $this->settings->isAutoRedirect() ? 'true' : 'false',
            'refreshtime' => '5',
            'email' => Protocol::cleanEmail((string) $order['email']),
            'BillToName' => Protocol::withoutAccents($order['payment_firstname'] . ' ' . $order['payment_lastname']),
            'BillToCompany' => Protocol::withoutAccents((string) $order['payment_company']),
            'BillToStreet1' => Protocol::withoutAccents($street),
            'BillToCity' => Protocol::withoutAccents((string) $order['payment_city']),
            'BillToStateProv' => Protocol::withoutAccents((string) $order['payment_zone']),
            'BillToCountry' => strtoupper(preg_replace('/[^A-Za-z]/', '', (string) $order['payment_iso_code_2'])),
            'BillToPostalCode' => Protocol::withoutAccents((string) $order['payment_postcode']),
            'tel' => Protocol::cleanPhone(html_entity_decode((string) $order['telephone'], ENT_QUOTES, 'UTF-8')),
            'encoding' => 'UTF-8',
        );
        if ($transaction->isConverted()) {
            // Shown on CMI's page next to the MAD amount.
            $fields['amountCur'] = Protocol::formatAmount((float) $transaction->get('amount_order'));
            $fields['symbolCur'] = (string) $transaction->get('order_currency');
        }
        $fields['hash'] = Protocol::requestHash($fields, $this->settings->storeKey());

        return $fields;
    }
}
