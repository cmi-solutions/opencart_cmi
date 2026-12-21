<?php

/**
 * Unit tests of the extension's OpenCart-independent rules (system/library/cmi).
 *
 * Run with: php tests/run-tests.php
 * They load the extension's own classes (not copies), so a change to a rule fails here.
 */

spl_autoload_register(static function (string $class) {
    if (strpos($class, 'Cmi\\') === 0) {
        $file = __DIR__ . '/../upload/system/library/cmi/' . strtolower(substr($class, 4)) . '.php';
        if (is_file($file)) {
            require $file;
        }
    }
});

use Cmi\Amounts;
use Cmi\ApiException;
use Cmi\ApiResponseParser;
use Cmi\PaymentRequest;
use Cmi\PaymentState;
use Cmi\Protocol;
use Cmi\Repository;
use Cmi\Settings;
use Cmi\Transaction;
use Cmi\TransactionGuard;

$passed = 0;
$failures = array();

function check(string $label, bool $condition)
{
    global $passed, $failures;
    if ($condition) {
        ++$passed;
    } else {
        $failures[] = $label;
    }
}

function same(string $label, $expected, $actual)
{
    global $passed, $failures;
    if ($expected === $actual) {
        ++$passed;
    } else {
        $failures[] = $label . ': expected ' . var_export($expected, true) . ', got ' . var_export($actual, true);
    }
}

// ── 1. Signatures ──────────────────────────────────────────────────────────────
// Known answers computed with CMI's PHP examples (2.SendData.php for the request, callback.php
// for the callback): natural order, "|" and "\" escaped, HTML entities decoded.
$key = 'Key|With\\Pipe';
$request = [
    'clientid' => '600000000', 'amount' => '1250.00', 'oid' => 'WC69DF-31', 'okUrl' => 'https://shop.ma/?wc-api=WC_Gateway_cmi_return',
    'BillToName' => 'Said El Idrissi', 'BillToStreet1' => ' 15 rue | Ibn &amp;amp; Battouta ', 'currency' => '504', 'rnd' => 'abc123',
    'id10' => 'x', 'id2' => 'y', 'encoding' => 'UTF-8', 'hash' => 'old', 'description' => 'C:\\path',
];
$callback = $request + ['Response' => 'Approved', 'ProcReturnCode' => '00', 'ErrMsg' => "Line\n", 'HASH' => 'zzz', 'EXTRA.TRXDATE' => '20261105 10:00:00', 'Note' => 'l&#039;ordre &eacute;t&eacute;'];
same('request signature matches CMI example', 'IdDy9ygtwjbfMtXFRYhhk8vjxG8Ifek+PZCf/42CvFq4y2n8hdJj7J9JEFkZk5YiO1Sc3xNxdU98j8CHe0j+Ag==', Protocol::requestHash($request, $key));
same('callback signature matches CMI example', 'M+xLM+4LHpELGHl7FMclfOibjhOf3vK4WRGa4VOkK1UqEhi/eqPlIVm9Nt2mQd65IGBsgAK4WP2mse2u44+iyA==', Protocol::callbackHash($callback, $key));

$signed = ['oid' => 'PS1A2B-XKBKNABJK', 'amount' => '150.00', 'ProcReturnCode' => '00', 'Response' => 'Approved'];
$signed['HASH'] = Protocol::callbackHash($signed, 'secret');
check('a correctly signed callback is accepted', Protocol::isValidCallback($signed, 'secret'));
check('a callback signed with another key is refused', !Protocol::isValidCallback($signed, 'other'));
$tampered = $signed;
$tampered['amount'] = '1.00';
check('a tampered amount is refused', !Protocol::isValidCallback($tampered, 'secret'));
$noHash = $signed;
unset($noHash['HASH']);
check('a callback without HASH is refused', !Protocol::isValidCallback($noHash, 'secret'));
check('an empty store key never validates', !Protocol::isValidCallback($signed, ''));
$lowerHash = $signed;
$lowerHash['hash'] = $lowerHash['HASH'];
unset($lowerHash['HASH']);
check('the hash field name is case-insensitive', Protocol::isValidCallback($lowerHash, 'secret'));
same('hash and encoding are left out of the digest', Protocol::requestHash(['a' => '1'], 'k'), Protocol::requestHash(['a' => '1', 'HASH' => 'x', 'encoding' => 'UTF-8'], 'k'));

// ── 2. Values sent to CMI ──────────────────────────────────────────────────────
same('accents removed from a name', 'Jose Martin', Protocol::withoutAccents('José Martín'));
same('ligatures and slashed letters kept as Latin letters', 'AEsir Olaf', Protocol::withoutAccents('Æsir Ølaf'));
same('a name in Arabic has no Latin letter left', '', Protocol::withoutAccents('محمد العلوي'));
check('Arabic-only name is detected', !Protocol::hasLatinName('محمد العلوي'));
check('Latin name is accepted', Protocol::hasLatinName('Mohamed Alami'));
check('mixed name is accepted', Protocol::hasLatinName('محمد Alami'));
same('international phone keeps its +', '+212 600000000', Protocol::cleanPhone(' +212 600-000-000 '));
same('local phone', '0600000000', Protocol::cleanPhone('06.00.00.00.00'));
same('amount format', '1080.50', Protocol::formatAmount(1080.5));
same('amount format rounds', '0.10', Protocol::formatAmount(0.1 + 0.2 - 0.2));

// ── 3. XML requests ───────────────────────────────────────────────────────────
$evil = '1001</OrderId><Injected>x</Injected><OrderId>1001';
$xml = (string) Protocol::xmlRequest('PostAuth', 'admin', 'p&ss<1>', 'client"1"', $evil);
check('PostAuth escapes injected tags', strpos($xml, '&lt;Injected&gt;') !== false);
$parsed = simplexml_load_string($xml);
check('PostAuth is well-formed', $parsed !== false);
same('PostAuth type', 'PostAuth', (string) $parsed->Type);
check('full PostAuth has no Total', !isset($parsed->Total));
same('partial PostAuth Total', '50.00', (string) simplexml_load_string((string) Protocol::xmlRequest('PostAuth', 'a', 'b', 'c', '1', '50.00'))->Total);
$void = simplexml_load_string((string) Protocol::xmlRequest('Void', 'a', 'b', 'c', '1'));
check('Void has no Total or Currency', !isset($void->Total) && !isset($void->Currency));
$credit = simplexml_load_string((string) Protocol::xmlRequest('Credit', 'a', 'b', 'c', '1', '150.00', '978'));
same('Credit currency', '978', (string) $credit->Currency);
same('Credit total', '150.00', (string) $credit->Total);
same('ORDERSTATUS query', 'QUERY', (string) simplexml_load_string((string) Protocol::xmlRequest('ORDERSTATUS', 'a', 'b', 'c', '1'))->Extra->ORDERSTATUS);
same('ORDERHISTORY query', 'QUERY', (string) simplexml_load_string((string) Protocol::xmlRequest('ORDERHISTORY', 'a', 'b', 'c', '1'))->Extra->ORDERHISTORY);
same('unknown request type', null, Protocol::xmlRequest('Sale', 'a', 'b', 'c', '1'));

// ── 4. API answers ────────────────────────────────────────────────────────────
$sample = '<CC5Response>
    <ErrMsg>Record(s) found for ORDER-16056Q4hJ17661</ErrMsg>
    <ProcReturnCode>00</ProcReturnCode>
    <Response>Approved</Response>
    <OrderId>ORDER-16056Q4hJ17661</OrderId>
    <TransId>16056Q6HA17676</TransId>
    <Extra>
        <AUTH_CODE>073085</AUTH_CODE>
        <HOST_REF_NUM>605616000032</HOST_REF_NUM>
        <AUTH_DTTM>2016-02-25 16:56:06.995</AUTH_DTTM>
        <TRANS_ID>16056Q6HA17676</TRANS_ID>
        <CHARGE_TYPE_CD>S</CHARGE_TYPE_CD>
        <TRANS_STAT>C</TRANS_STAT>
        <ORIG_TRANS_AMT>9196</ORIG_TRANS_AMT>
        <CAPTURE_AMT>9196</CAPTURE_AMT>
    </Extra>
</CC5Response>';
$status = ApiResponseParser::parse($sample);
same('parser: Response', 'Approved', $status['Response']);
same('parser: TRANS_STAT', 'C', $status['TRANS_STAT']);
same('parser: AuthCode from Extra', '073085', $status['AuthCode']);
same('parser: HostRefNum from Extra', '605616000032', $status['HostRefNum']);
same('parser: ORIG_TRANS_AMT', '9196', $status['ORIG_TRANS_AMT']);
$history = ApiResponseParser::parse('<CC5Response><Response>Approved</Response><ProcReturnCode>00</ProcReturnCode><Extra>'
    . '<TRX1>S C 10000 10000 2026-10-29 10:01:00.000 2026-10-29 10:05:00.000 730214004948 123456 00 17201OSAE17750</TRX1>'
    . '<TRX2>C C 3000 3000 2026-10-30 09:00:00.000 2026-10-30 09:00:00.000 730314004950 1 00 17201OUPB17934</TRX2>'
    . '</Extra></CC5Response>');
same('parser: history lines', 2, count($history['HISTORY']));
$inline = ApiResponseParser::parse('<CC5Response><Response>Approved</Response><ProcReturnCode>00</ProcReturnCode><Extra><ORDERSTATUS>ORD_ID:X TRANS_STAT:A CHARGE_TYPE_CD:S ORIG_TRANS_AMT:15000 AUTH_DTTM:2026-10-29 10:01:00.000 TRANS_ID:ABC123</ORDERSTATUS></Extra></CC5Response>');
same('parser: TRANS_STAT from ORDERSTATUS text', 'A', $inline['TRANS_STAT']);
same('parser: amount from ORDERSTATUS text', '15000', $inline['ORIG_TRANS_AMT']);
same('parser: TransId from ORDERSTATUS text', 'ABC123', $inline['TransId']);
$broken = ApiResponseParser::parse('garbage<Response>Declined</Response><ProcReturnCode>99</ProcReturnCode><ErrMsg>Order not found</ErrMsg>');
same('parser: tag fallback on broken XML', '99', $broken['ProcReturnCode']);
foreach (['' => 'empty_response', '<html><body>Login</body></html>' => 'html_response', '<x>nothing</x>' => 'invalid_response'] as $body => $reason) {
    try {
        ApiResponseParser::parse($body);
        $failures[] = 'parser should refuse: ' . $reason;
    } catch (ApiException $e) {
        same('parser refuses ' . $reason, $reason, $e->getReason());
    }
}
try {
    ApiResponseParser::parse('<!DOCTYPE r [<!ENTITY x SYSTEM "file:///etc/passwd">]><CC5Response><Response>&x;</Response><ProcReturnCode>00</ProcReturnCode></CC5Response>');
    $failures[] = 'parser should refuse a DOCTYPE (external entities)';
} catch (ApiException $e) {
    same('parser refuses a DOCTYPE (external entities)', 'invalid_response', $e->getReason());
}

// ── 5. Payment states ─────────────────────────────────────────────────────────
same('approved, automatic', PaymentState::CONFIRMED, PaymentState::fromCallback('00', 'automatic'));
same('approved, manual', PaymentState::PRE_CONFIRMATION_REQUIRED, PaymentState::fromCallback('00', 'manual'));
foreach (['05', '51', '99', '12', '01'] as $code) {
    same('declined ' . $code, PaymentState::FAILED, PaymentState::fromCallback($code, 'automatic'));
}
check('only a pre-authorization can be confirmed', PaymentState::canConfirm(PaymentState::PRE_CONFIRMATION_REQUIRED) && !PaymentState::canConfirm(PaymentState::CONFIRMED) && !PaymentState::canConfirm(PaymentState::INITIATED));
check('only a captured payment can be refunded', PaymentState::canRefund(PaymentState::CONFIRMED) && !PaymentState::canRefund(PaymentState::PRE_CONFIRMATION_REQUIRED) && !PaymentState::canRefund(PaymentState::REFUNDED));
check('a decline never overwrites a pre-authorization', !PaymentState::acceptsCallback(PaymentState::PRE_CONFIRMATION_REQUIRED, false));
check('a decline never overwrites a capture', !PaymentState::acceptsCallback(PaymentState::CONFIRMED, false));
check('a decline updates an initiated payment', PaymentState::acceptsCallback(PaymentState::INITIATED, false));
check('an approval after a decline is accepted (customer tried again)', PaymentState::acceptsCallback(PaymentState::FAILED, true));
check('an approval never reopens a voided payment', !PaymentState::acceptsCallback(PaymentState::VOIDED, true));
check('an approval never reopens a refunded payment', !PaymentState::acceptsCallback(PaymentState::REFUNDED, true));
check('awaiting payment', PaymentState::isAwaitingPayment(PaymentState::INITIATED) && PaymentState::isAwaitingPayment(PaymentState::FAILED) && !PaymentState::isAwaitingPayment(PaymentState::CONFIRMED));
same('pre-authorization of 4 days: no warning', 0, PaymentState::preauthWarningDays(1000, 1000 + 4 * 86400));
same('pre-authorization of 6 days: warning', 6, PaymentState::preauthWarningDays(1000, 1000 + 6 * 86400 + 60));
same('unknown pre-authorization date: no warning', 0, PaymentState::preauthWarningDays(0, 99999999));
same('first check after 15 minutes', 900, PaymentState::pendingCheckDelay(0));
same('no check after the third', null, PaymentState::pendingCheckDelay(3));
check('a pre-authorization found by a check applies', PaymentState::pendingCheckApplies('A'));
check('a decline applies only at the last check', !PaymentState::pendingCheckApplies('D') && PaymentState::pendingCheckApplies('D', true));
check('not found never applies', !PaymentState::pendingCheckApplies('', true));
check('customer cancel allowed without payment', PaymentState::customerCancelAllowed('NOT_FOUND') && PaymentState::customerCancelAllowed(''));
check('customer cancel refused with a payment', !PaymentState::customerCancelAllowed('PRE_AUTHORIZED') && !PaymentState::customerCancelAllowed('APPROVED') && !PaymentState::customerCancelAllowed('ERROR'));
check('captured TRANS_STAT', PaymentState::isCapturedTransStat('C') && PaymentState::isCapturedTransStat('s') && !PaymentState::isCapturedTransStat('A'));

// ── 6. Ownership guard ────────────────────────────────────────────────────────
$sentAt = TransactionGuard::parseCmiDatetime('2026-10-29 10:00:00');
$oursCallback = ['ids' => ['17201OMPE17205'], 'amount_minor' => 10000, 'sent_at' => $sentAt];
$oursPostAuth = ['ids' => ['17201OMPE17205', '17201OSAE17750'], 'amount_minor' => 10000, 'sent_at' => $sentAt];
$statusOurs = ['TransId' => '17201OMPE17205', 'TRANS_STAT' => 'A', 'CHARGE_TYPE_CD' => 'S', 'ORIG_TRANS_AMT' => '10000', 'AUTH_DTTM' => '2026-10-29 10:01:00.000'];
same('own pre-authorization recognised by its TransId', TransactionGuard::OWNED, TransactionGuard::ownership($statusOurs, [], $oursCallback));
$afterPostAuth = ['TransId' => '17201OSAE17750', 'TRANS_STAT' => 'C', 'CHARGE_TYPE_CD' => 'S', 'ORIG_TRANS_AMT' => '10000', 'AUTH_DTTM' => '2026-10-29 10:05:00.000'];
same('captured by CMI itself: amount and date match', TransactionGuard::OWNED, TransactionGuard::ownership($afterPostAuth, [], $oursCallback));
$afterRefund = ['TransId' => '17201OUPB17934', 'TRANS_STAT' => 'C', 'CHARGE_TYPE_CD' => 'C', 'ORIG_TRANS_AMT' => '3000'];
same('the Credit alone cannot be matched', TransactionGuard::FOREIGN, TransactionGuard::ownership($afterRefund, [], $oursPostAuth));
same('the history with our PostAuth proves ownership', TransactionGuard::OWNED, TransactionGuard::ownership($afterRefund, $history['HISTORY'], $oursPostAuth));
$foreign = ['TransId' => '16056Q6HA17676', 'HostRefNum' => '605616000032', 'TRANS_STAT' => 'C', 'CHARGE_TYPE_CD' => 'S', 'ORIG_TRANS_AMT' => '9196', 'AUTH_DTTM' => '2016-02-25 16:56:06.995'];
$foreignHistory = ['S C 9196 9196 2016-02-25 16:56:06.995 2016-02-25 16:56:06.995 605616000032 073085 00 16056Q6HA17676'];
same('another website\'s payment is refused', TransactionGuard::FOREIGN, TransactionGuard::ownership($foreign, $foreignHistory, $oursCallback));
same('another website\'s older payment with the same amount is refused', TransactionGuard::FOREIGN, TransactionGuard::ownership($foreign, $foreignHistory, ['ids' => [], 'amount_minor' => 9196, 'sent_at' => $sentAt]));
same('nothing to compare: unverified', TransactionGuard::UNVERIFIED, TransactionGuard::ownership($statusOurs, [], ['ids' => [], 'amount_minor' => null, 'sent_at' => null]));
same('older order without send time: the amount decides', TransactionGuard::OWNED, TransactionGuard::ownership($foreign, [], ['ids' => [], 'amount_minor' => 9196, 'sent_at' => null]));
$oneHourBefore = $statusOurs;
$oneHourBefore['TransId'] = 'OTHER';
$oneHourBefore['AUTH_DTTM'] = '2026-10-29 09:00:00.000';
same('one hour apart (time zone): still ours', TransactionGuard::OWNED, TransactionGuard::ownership($oneHourBefore, [], ['ids' => [], 'amount_minor' => 10000, 'sent_at' => $sentAt]));
$oneHourBefore['AUTH_DTTM'] = '2026-10-29 07:00:00.000';
same('three hours before sending: refused', TransactionGuard::FOREIGN, TransactionGuard::ownership($oneHourBefore, [], ['ids' => [], 'amount_minor' => 10000, 'sent_at' => $sentAt]));
check('unknown OrderId is not found', TransactionGuard::isNotFound(['Response' => 'Error', 'ProcReturnCode' => '', 'ErrMsg' => 'Order not found']));
check('answer without transaction data is not found', TransactionGuard::isNotFound(['Response' => 'Approved', 'ProcReturnCode' => '99', 'ErrMsg' => 'No record found']));
check('a real transaction is found', !TransactionGuard::isNotFound($foreign));
same('confirm allowed on a pre-authorization', '', TransactionGuard::actionBlockReason('confirm', 'A', 'S'));
same('confirm refused when captured', 'already_captured', TransactionGuard::actionBlockReason('confirm', 'C', 'S'));
same('void refused when settled', 'already_captured', TransactionGuard::actionBlockReason('void', 'S', 'S'));
same('refund allowed after a partial refund', '', TransactionGuard::actionBlockReason('refund', 'C', 'C'));
same('refund refused on a pre-authorization', 'not_captured', TransactionGuard::actionBlockReason('refund', 'A', 'S'));
same('missing TRANS_STAT blocks', 'unknown_state', TransactionGuard::actionBlockReason('refund', '', ''));
same('voided blocks', 'voided', TransactionGuard::actionBlockReason('confirm', 'V', 'S'));
$totals = TransactionGuard::historyTotals($history['HISTORY']);
same('history captured total', 10000, $totals['captured']);
same('history refunded total', 3000, $totals['refunded']);
same('a voided refund is not counted', 3000, TransactionGuard::historyTotals(array_merge($history['HISTORY'], ['C V 7000 7000 2026-10-31 09:00:00.000 2026-10-31 09:00:00.000 1 1 00 Z9']))['refunded']);
same('prefix cleaned', 'SHOP2-', TransactionGuard::sanitizeOidPrefix('SHOP 2-'));
same('prefix limited to 20', 20, strlen(TransactionGuard::sanitizeOidPrefix(str_repeat('A', 30))));
same('prefix applied', 'PS7F3A-XKBKNABJK', TransactionGuard::applyOidPrefix('PS7F3A-', 'XKBKNABJK'));
same('prefixed OrderId within 64', 64, strlen(TransactionGuard::applyOidPrefix('PS7F3A-', str_repeat('9', 80))));
check('generated prefix format', (bool) preg_match('/^OC[0-9A-F]{4}-$/', TransactionGuard::generateOidPrefix()));
check('store key with SKS refused', !TransactionGuard::isValidStoreKey('abcsks9') && TransactionGuard::isValidStoreKey('S-K-S'));
same('centimes', 108289, TransactionGuard::toMinorUnits(1082.89));

// ── 7. Amounts and currencies ─────────────────────────────────────────────────
same('100 EUR to MAD', 1080.0, Amounts::toCharged(100.0, 10.8));
same('MAD back to EUR', 100.0, Amounts::fromCharged(1080.0, 10.8));
same('zero rate never divides', 0.0, Amounts::fromCharged(100.0, 0.0));
same('rate from OpenCart rates (MAD default)', round(1 / 0.0926, 6), round(Amounts::rateBetween(0.0926, 1.0, false), 6));
same('rate from OpenCart rates (EUR default)', 10.8, Amounts::rateBetween(1.0, 10.8, false));
same('rate of exactly 1 between two currencies is refused', 0.0, Amounts::rateBetween(1.0, 1.0, false));
same('same currency', 1.0, Amounts::rateBetween(1.0, 1.0, true));
same('zero rate refused', 0.0, Amounts::rateBetween(0.0, 10.8, false));
$full = Amounts::splitRefund(1080.0, 1080.0, 100.0, 10.8);
check('full refund', $full['full'] && $full['charged'] === 1080.0 && $full['order'] === 100.0);
$partial = Amounts::splitRefund(540.0, 1080.0, 100.0, 10.8);
check('partial refund', !$partial['full'] && $partial['charged'] === 540.0 && $partial['order'] === 50.0);
$rate = 10.8291;
$total = Amounts::toCharged(99.99, $rate);
$first = Amounts::splitRefund(333.33, $total, 99.99, $rate);
$second = Amounts::splitRefund($total - $first['charged'], $total - $first['charged'], 99.99 - $first['order'], $rate);
same('two refunds add up exactly in the charged currency', $total, round($first['charged'] + $second['charged'], 2));
same('two refunds add up exactly in the order currency', 99.99, round($first['order'] + $second['order'], 2));
$balance = Amounts::balance(150.0, 40.0);
same('balance remaining', 110.0, $balance['remaining']);
same('refunded never exceeds total', 150.0, Amounts::balance(150.0, 200.0)['refunded']);
same('amount typed with comma', 10.5, Amounts::parse('10,50'));
same('negative amount refused', 0.0, Amounts::parse('-5'));
same('text refused', 0.0, Amounts::parse('abc'));

same('manual rate: 1 MAD = 0.0926 EUR', round(1 / 0.0926, 6), round(Amounts::rateFromManual(0.0926), 6));
same('manual rate of zero refused', 0.0, Amounts::rateFromManual(0.0));

// ── 8. OrderIds ───────────────────────────────────────────────────────────────
check('prefixed OrderId is well-formed', Protocol::isWellFormedOid('OC7F3A-125') && Protocol::isWellFormedOid('OC7F3A-125-2'));
check('OrderId with a space is refused', !Protocol::isWellFormedOid('OC7F3A 125'));
check('empty OrderId is refused', !Protocol::isWellFormedOid(''));
check('OrderId over 64 characters is refused', !Protocol::isWellFormedOid(str_repeat('A', 65)));
check('amount matches to the cent', Protocol::amountMatches(150.0, 150.0) && !Protocol::amountMatches(149.99, 150.0));
check('1.x orders allow a small difference', Protocol::amountMatches(149.5, 150.0, true) && !Protocol::amountMatches(140.0, 150.0, true));
same('HTML-escaped OpenCart value decoded, then punctuation dropped', 'Rue dIfrane Co', Protocol::withoutAccents('Rue d&#039;Ifrane &amp; Co'));

// ── 9. Settings ───────────────────────────────────────────────────────────────
$settings = new Settings(array(
    'payment_cmi_merchant_id' => '600000000', 'payment_cmi_secret' => 'TestKey123', 'payment_cmi_gateway' => '',
    'payment_cmi_environment' => 'test', 'payment_cmi_kit' => 'complete', 'payment_cmi_usernameapi' => 'api',
    'payment_cmi_passwordapi' => 'pw', 'payment_cmi_modeconfirm' => '1', 'payment_cmi_prefix' => 'OC7F3A-',
    'payment_cmi_rates' => array('EUR' => '0.0926', 'usd' => '0.1', 'BAD' => '-1'), 'payment_cmi_internal_key' => str_repeat('ab', 24),
));
same('default test gateway', 'https://testpayment.cmi.co.ma/fim/est3Dgate', $settings->gatewayUrl());
same('default test API', 'https://testpayment.cmi.co.ma/fim/api', $settings->apiUrl());
check('Complete Kit with credentials enables the API', $settings->isApiEnabled());
same('automatic confirmation', Settings::MODE_AUTOMATIC, $settings->confirmationMode());
same('manual rates cleaned', array('EUR' => 0.0926, 'USD' => 0.1), $settings->manualRates());
same('rates stored as JSON are read', array('EUR' => 0.09), (new Settings(array('payment_cmi_rates' => '{"EUR":"0.09"}')))->manualRates());
check('signature verified', $settings->verify('history|1', $settings->sign('history|1')));
check('wrong signature refused', !$settings->verify('history|2', $settings->sign('history|1')));
check('no key, no signature', !(new Settings(array()))->verify('x', (new Settings(array()))->sign('x')));
same('environment from a 1.x production URL', Settings::ENV_PRODUCTION, (new Settings(array('payment_cmi_gateway' => 'https://payment.cmi.co.ma/fim/est3Dgate')))->environment());
same('1.x manual mode', Settings::MODE_MANUAL, (new Settings(array('payment_cmi_modeconfirm' => '0')))->confirmationMode());
check('Standard Kit has no API', !(new Settings(array('payment_cmi_kit' => 'standard', 'payment_cmi_usernameapi' => 'a', 'payment_cmi_passwordapi' => 'b')))->isApiEnabled());
same('page language from the shop', 'fr', $settings->paymentLanguage('fr-fr'));
same('page language falls back to English', 'en', $settings->paymentLanguage('de-de'));

// ── 10. Charges and the payment form ──────────────────────────────────────────
$madValue = 10.8;
$payments = new PaymentRequest($settings, new Repository(null, 'oc_'), static function (string $code) use (&$madValue) {
    return $code === 'MAD' ? $madValue : null;
});
$order = array(
    'order_id' => 125, 'total' => '100.0000', 'currency_code' => 'MAD', 'currency_value' => '1.00000000', 'email' => 'said@example.ma',
    'payment_firstname' => 'Saïd', 'payment_lastname' => 'El Idrissi', 'payment_company' => '', 'payment_address_1' => '15 rue Ibn Battouta',
    'payment_address_2' => '', 'payment_city' => 'Casablanca', 'payment_zone' => 'Grand Casablanca', 'payment_iso_code_2' => 'MA',
    'payment_postcode' => '20000', 'telephone' => '+212 600-000-000',
);
$charge = $payments->charge($order);
check('MAD order charged as is', is_array($charge) && $charge['amount_charged'] === 100.0 && $charge['rate'] === 1.0 && $charge['currency_num'] === '504');
$eur = array('currency_code' => 'EUR', 'currency_value' => '1.00000000') + $order;
same('EUR order with a manual rate', 1079.91, $payments->charge($eur)['amount_charged']);
$gbp = array('currency_code' => 'GBP', 'currency_value' => '0.85') + $order;
same('GBP order with OpenCart rates (default currency MAD-less)', round(85.0 * (10.8 / 0.85), 2), $payments->charge($gbp)['amount_charged']);
$madValue = null;
same('no MAD currency and no manual rate: refused', PaymentRequest::ERROR_RATE, $payments->charge($gbp));
same('manual rate still works without MAD', 1079.91, $payments->charge($eur)['amount_charged']);
same('MAD works without the MAD currency row', 100.0, $payments->charge($order)['amount_charged']);
$tiny = array('total' => '0.004') + $order;
same('an amount of 0 after rounding is refused', PaymentRequest::ERROR_AMOUNT, $payments->charge($tiny));
same('one centime is accepted (no minimum)', 0.01, $payments->charge(array('total' => '0.01') + $order)['amount_charged']);
check('Arabic-only name refused', !$payments->hasValidName(array('payment_firstname' => 'محمد', 'payment_lastname' => 'العلوي')));
same('not configured', PaymentRequest::ERROR_CONFIGURATION, (new PaymentRequest(new Settings(array()), new Repository(null, 'oc_'), static function () {
    return 1.0;
}))->charge($order));

$transaction = new Transaction(array(
    'oid' => 'OC7F3A-125', 'client_id' => '600000000', 'currency_iso' => 'MAD', 'currency_num' => '504', 'amount_charged' => 1079.91,
    'order_currency' => 'EUR', 'amount_order' => 100.0, 'rate' => 10.7991,
));
$fields = $payments->formFields($transaction, $order, 'fr-fr', array('ok' => 'https://shop.ma/back', 'callback' => 'https://shop.ma/cb', 'cancel' => 'https://shop.ma/cancel'));
same('form amount', '1079.91', $fields['amount']);
same('form currency', '504', $fields['currency']);
same('always PreAuth', 'PreAuth', $fields['TranType']);
same('converted amount shown', '100.00', $fields['amountCur']);
same('converted currency shown', 'EUR', $fields['symbolCur']);
same('accents removed from the name', 'Said El Idrissi', $fields['BillToName']);
same('phone cleaned', '+212 600000000', $fields['tel']);
same('form language', 'fr', $fields['lang']);
check('form is signed with the store key', $fields['hash'] === Protocol::requestHash($fields, 'TestKey123'));
check('random value is not a timestamp', strlen($fields['rnd']) === 20 && ctype_xdigit($fields['rnd']));

// ── Settings page warnings ─────────────────────────────────────────────────────
$complete = array('payment_cmi_merchant_id' => '600000001', 'payment_cmi_secret' => 'key', 'payment_cmi_kit' => 'complete',
    'payment_cmi_usernameapi' => 'u', 'payment_cmi_passwordapi' => 'p');
same('complete settings over HTTPS: no warning', array(), (new Settings($complete))->setupWarnings('https://shop.ma/'));
same('storefront over http reported', array('warning_no_https' => array()), (new Settings($complete))->setupWarnings('http://shop.ma/'));
same('missing Client ID and store key reported', array('entry_merchant_id', 'entry_secret'), (new Settings(array('payment_cmi_kit' => 'standard')))->setupWarnings('https://shop.ma/')['warning_not_offered'] ?? null);
same('Complete Kit without API password reported', array('entry_passwordapi'), (new Settings(array('payment_cmi_passwordapi' => '') + $complete))->setupWarnings('https://shop.ma/')['warning_api_missing'] ?? null);
check('Standard Kit: no API warning', !isset((new Settings(array('payment_cmi_kit' => 'standard', 'payment_cmi_merchant_id' => '1', 'payment_cmi_secret' => 'k')))->setupWarnings('https://shop.ma/')['warning_api_missing']));

// ── Audit rules ───────────────────────────────────────────────────────────────
check('approval: 00 and Approved', Protocol::isApproved(array('ProcReturnCode' => '00', 'Response' => 'Approved')));
check('approval: 00 without Response', Protocol::isApproved(array('ProcReturnCode' => '00')));
check('no approval: 00 with Response Declined', !Protocol::isApproved(array('ProcReturnCode' => '00', 'Response' => 'Declined')));
check('no approval: 05', !Protocol::isApproved(array('ProcReturnCode' => '05', 'Response' => 'Approved')));
check('CMI address: payment.cmi.co.ma', Settings::isCmiAddress('https://payment.cmi.co.ma/fim/est3Dgate'));
check('CMI address: testpayment.cmi.co.ma', Settings::isCmiAddress('https://testpayment.cmi.co.ma/fim/api'));
check('not CMI: look-alike host', !Settings::isCmiAddress('https://payment.cmi.co.ma.evil.example/fim/api'));
check('not CMI: suffix without a dot', !Settings::isCmiAddress('https://evilcmi.co.ma/fim/api'));
check('not CMI: credentials in the address', !Settings::isCmiAddress('https://user@payment.cmi.co.ma/fim/api'));
check('not CMI: http', !Settings::isCmiAddress('http://payment.cmi.co.ma/fim/api'));
check('not CMI: other host', !Settings::isCmiAddress('https://cmi.test/fim/api'));

// ── GDPR data ─────────────────────────────────────────────────────────────────
/** A database answering the GDPR queries from rows in memory. */
class FakeGdprDb
{
    public $rows;
    public $queries = array();

    public function __construct(array $rows)
    {
        $this->rows = $rows;
    }

    public function escape($value)
    {
        return addslashes((string) $value);
    }

    public function query($sql)
    {
        $this->queries[] = $sql;
        if (strpos($sql, 'SHOW TABLES') === 0) {
            return (object) array('num_rows' => 1, 'rows' => array(), 'row' => array());
        }
        if (preg_match("/^UPDATE .* SET `last_response` = '(.*)' WHERE `cmi_transaction_id` = '(\d+)'/s", $sql, $m)) {
            foreach ($this->rows as &$row) {
                if ((int) $row['cmi_transaction_id'] === (int) $m[2]) {
                    $row['last_response'] = stripslashes($m[1]);
                }
            }

            return true;
        }

        return (object) array('num_rows' => count($this->rows), 'rows' => $this->rows, 'row' => $this->rows ? $this->rows[0] : array());
    }
}
$gdprDb = new FakeGdprDb(array(
    array('cmi_transaction_id' => 4, 'order_id' => 12, 'oid' => 'OC7F3A-12', 'payment_state' => 'confirmed', 'amount_charged' => '1060.0000', 'currency_iso' => 'MAD',
        'amount_order' => '106.0000', 'order_currency' => 'USD', 'refunded' => '0.0000', 'date_added' => '2026-12-21 10:00:00',
        'last_response' => '{"TransId":"T1","MaskedPan":"411111***1111","EXTRA_CARDBRAND":"VISA"}'),
));
$gdpr = new \Cmi\GdprData($gdprDb, 'oc_');
$export = $gdpr->export(7, "o'brien@example.test");
same('export: one row per payment', 1, count($export));
same('export: last 4 digits only', '**** 1111', $export[0]['card'] ?? null);
same('export: amount in MAD', '1060.00 MAD', $export[0]['amount'] ?? null);
check('export: orders of the account and of the e-mail', strpos(end($gdprDb->queries), "o.`customer_id` = '7' OR LCASE(o.`email`) = 'o\\'brien@example.test'") !== false);
same('anonymize: one payment changed', 1, $gdpr->anonymize(7, ''));
same('anonymize: card fields removed, the rest kept', array('TransId' => 'T1'), json_decode($gdprDb->rows[0]['last_response'], true));
same('anonymize again: nothing to change', 0, $gdpr->anonymize(7, ''));
same('no customer and no e-mail: nothing', array(), (new \Cmi\GdprData(new FakeGdprDb(array()), 'oc_'))->export(0, ' '));

// ── Result ────────────────────────────────────────────────────────────────────
echo sprintf("%d checks passed, %d failed.\n", $passed, count($failures));
foreach ($failures as $failure) {
    echo '  FAIL: ' . $failure . "\n";
}
exit($failures ? 1 : 0);
