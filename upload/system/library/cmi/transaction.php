<?php
/**
 * CMI payment extension for OpenCart.
 *
 * @author  CMI
 * @license GPL-3.0-or-later
 */

namespace Cmi;

/**
 * One attempt to pay an order with CMI: the OrderId sent to CMI and everything recorded about it.
 *
 * An order sent to CMI again (the customer came back and confirmed again) gets a new attempt with
 * a new OrderId ("OC7F3A-125", then "OC7F3A-125-1"...); the latest attempt is the order's payment.
 */
class Transaction
{
    /** Columns and their default values. */
    const FIELDS = array(
        'cmi_transaction_id' => 0,
        'order_id' => 0,
        'store_id' => 0,
        'oid' => '',
        'attempt' => 0,
        'payment_state' => '',
        'client_id' => '',
        'currency_iso' => 'MAD',
        'currency_num' => '504',
        'amount_charged' => 0.0,
        'order_currency' => '',
        'amount_order' => 0.0,
        'rate' => 1.0,
        'refunded' => 0.0,
        'own_ids' => '[]',
        'last_response' => '{}',
        'trans_stat' => '',
        'legacy' => 0,
        'sent_at' => 0,
        'preauth_at' => 0,
        'pending_checks' => 0,
        'next_check_at' => 0,
        'check_kind' => '',
        'lock_until' => 0,
        'date_added' => '',
        'date_modified' => '',
    );

    const INT_FIELDS = array('cmi_transaction_id', 'order_id', 'store_id', 'attempt', 'legacy', 'sent_at', 'preauth_at', 'pending_checks', 'next_check_at', 'lock_until');
    const FLOAT_FIELDS = array('amount_charged', 'amount_order', 'rate', 'refunded');

    /** Automatic check of an order left awaiting payment. */
    const CHECK_PENDING = 'pending';
    /** Check that CMI captured a payment its callback was answered ACTION=POSTAUTH. */
    const CHECK_CAPTURE = 'capture';

    /** @var array<string, mixed> */
    private $data;

    public function __construct(array $row = array())
    {
        $this->data = self::FIELDS;
        foreach ($row as $field => $value) {
            if (array_key_exists($field, self::FIELDS)) {
                $this->set($field, $value);
            }
        }
    }

    /** @param mixed $value */
    public function set(string $field, $value)
    {
        if (!array_key_exists($field, self::FIELDS)) {
            throw new \InvalidArgumentException('Unknown CMI transaction field ' . $field);
        }
        if (in_array($field, self::INT_FIELDS, true)) {
            $value = (int) $value;
        } elseif (in_array($field, self::FLOAT_FIELDS, true)) {
            $value = (float) $value;
        } else {
            $value = (string) $value;
        }
        $this->data[$field] = $value;
    }

    /** @return mixed */
    public function get(string $field)
    {
        return $this->data[$field];
    }

    public function toArray(): array
    {
        return $this->data;
    }

    public function id(): int
    {
        return (int) $this->data['cmi_transaction_id'];
    }

    public function orderId(): int
    {
        return (int) $this->data['order_id'];
    }

    public function oid(): string
    {
        return (string) $this->data['oid'];
    }

    public function state(): string
    {
        return (string) $this->data['payment_state'];
    }

    public function isLegacy(): bool
    {
        return (bool) $this->data['legacy'];
    }

    /** @return string[] */
    public function getOwnIds(): array
    {
        $ids = json_decode((string) $this->data['own_ids'], true);

        return is_array($ids) ? array_values(array_filter(array_map('strval', $ids))) : array();
    }

    /** Remember the TransId / HostRefNum of an answer that belongs to this payment. */
    public function addOwnIds(array $answer): bool
    {
        $known = $this->getOwnIds();
        $ids = array_values(array_unique(array_filter(array_merge($known, array(
            trim((string) (isset($answer['TransId']) ? $answer['TransId'] : '')),
            trim((string) (isset($answer['HostRefNum']) ? $answer['HostRefNum'] : '')),
        )))));
        if (array_diff($ids, $known)) {
            $this->data['own_ids'] = (string) json_encode($ids);

            return true;
        }

        return false;
    }

    /** @return array<string, string> */
    public function getLastResponse(): array
    {
        $data = json_decode((string) $this->data['last_response'], true);

        return is_array($data) ? $data : array();
    }

    /** Keep the useful fields of a CMI answer (never card data beyond the masked number). */
    public function setLastResponse(array $answer)
    {
        $keep = array('Response', 'ProcReturnCode', 'ErrMsg', 'TransId', 'HostRefNum', 'AuthCode', 'mdStatus', 'TRANS_STAT', 'CHARGE_TYPE_CD', 'CAPTURE_AMT', 'MaskedPan', 'EXTRA_CARDBRAND');
        // The card is only reported by the payment callback: keep it across later API answers.
        $data = array_intersect_key($this->getLastResponse(), array('MaskedPan' => true, 'EXTRA_CARDBRAND' => true));
        foreach ($keep as $field) {
            if (isset($answer[$field]) && is_scalar($answer[$field]) && trim((string) $answer[$field]) !== '') {
                $data[$field] = substr(strip_tags(trim((string) $answer[$field])), 0, 255);
            }
        }
        $this->data['last_response'] = (string) json_encode($data);
    }

    /** Whether the amount CMI charged is known (it is not for some orders paid before 2.0.0). */
    public function hasKnownAmount(): bool
    {
        return (float) $this->data['amount_charged'] > 0 && (float) $this->data['rate'] > 0;
    }

    /** @return array{total: float, refunded: float, remaining: float} */
    public function balance(): array
    {
        return Amounts::balance((float) $this->data['amount_charged'], (float) $this->data['refunded']);
    }

    /** Values the ownership guard compares with CMI's records. */
    public function ownershipData(): array
    {
        return array(
            'ids' => $this->getOwnIds(),
            'amount_minor' => $this->hasKnownAmount() ? TransactionGuard::toMinorUnits((float) $this->data['amount_charged']) : null,
            'sent_at' => (int) $this->data['sent_at'] > 0 ? (int) $this->data['sent_at'] : null,
        );
    }

    public function isConverted(): bool
    {
        return strtoupper((string) $this->data['order_currency']) !== strtoupper((string) $this->data['currency_iso']);
    }
}
