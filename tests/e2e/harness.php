<?php
/**
 * End-to-end scenarios of the CMI extension on a real OpenCart 3 or 4 shop and the mock of CMI.
 *
 * Runs inside a shop container:  php /cmi-tests/harness.php [scenario ...]
 * It plays the customer (guest checkout, CMI's page, return), CMI (callbacks, through the mock),
 * and the merchant (admin settings, CMI actions), and checks the database after each step.
 */

require __DIR__ . '/lib.php';

// ── Scenarios ────────────────────────────────────────────────────────────────

function scenarioSettings(Admin $admin)
{
    $page = $admin->get(cmiRoute());
    check('settings page renders', $page['status'] === 200 && strpos($page['body'], 'cmi-tab-connection') !== false, substr(strip_tags($page['body']), 0, 300));
    check('store key never printed', strpos($page['body'], 'TEST_store_key_2026') === false);
    check('API password never printed', strpos($page['body'], 'apipass') === false);
    check('callback URL shown', strpos($page['body'], 'route=' . cmiRoute('callback')) !== false);
    check('cron address shown with its key', strpos($page['body'], (string) setting('payment_cmi_cron_key')) !== false);
    // A save with empty secrets keeps them.
    configure($admin, array('secret' => '', 'passwordapi' => ''));
    same('empty store key field keeps the key', 'TEST_store_key_2026', setting('payment_cmi_secret'));
    same('empty API password field keeps it', 'apipass', setting('payment_cmi_passwordapi'));
    $bad = $admin->saveSettings(baseSettings(array('secret' => 'abcSKS123', 'gateway' => 'http://cmi.test/x', 'prefix' => 'bad prefix!')));
    check('store key with SKS refused', strpos($bad['body'], 'must not contain') !== false || strpos($bad['body'], 'SKS') !== false);
    check('http payment page refused', strpos($bad['body'], 'https://') !== false);
    same('the refused save changed nothing', 'TEST_store_key_2026', setting('payment_cmi_secret'));
    $xss = $admin->saveSettings(baseSettings(array('title' => array('1' => '<script>alert(1)</script>Card'))));
    $page = $admin->get(cmiRoute());
    check('title escaped in the form', strpos($page['body'], '<script>alert(1)</script>') === false);
    configure($admin);
}

function scenarioAutomatic(Admin $admin)
{
    list($customer, $orderId) = checkout();
    same('order not placed before payment (status 0)', 0, (int) order($orderId)['order_status_id']);
    $sent = send($customer);
    check('signed form returned', isset($sent['fields']['hash'], $sent['action']), $sent);
    same('form posted to the payment page', 'https://cmi.test/fim/est3Dgate', $sent['action']);
    $oid = $sent['fields']['oid'];
    same('OrderId = prefix + order number', 'OCT' . getenv('PORT') . '-' . $orderId, $oid);
    same('amount in MAD (USD order x 10)', number_format(round((float) order($orderId)['total'] * 10, 2), 2, '.', ''), $sent['fields']['amount']);
    same('currency MAD', '504', $sent['fields']['currency']);
    same('PreAuth', 'PreAuth', $sent['fields']['TranType']);
    same('name without accents', 'Said El Idrissi', $sent['fields']['BillToName']);
    same('converted amount shown on CMI\'s page', 'USD', $sent['fields']['symbolCur'] ?? '');
    $tx = tx($orderId);
    same('attempt recorded', 'initiated', $tx['payment_state']);
    check('pending check scheduled', (int) $tx['next_check_at'] > time() + 800);

    $paid = pay($sent, 'approve');
    same('callback answered ACTION=POSTAUTH', '200 ACTION=POSTAUTH', $paid['callback']);
    $order = order($orderId);
    same('order paid: captured status', 2, (int) $order['order_status_id']);
    $tx = tx($orderId);
    same('payment captured', 'confirmed', $tx['payment_state']);
    same('capture check scheduled', 'capture', $tx['check_kind']);
    $histories = histories($orderId);
    check('order history comment with TransId', strpos(end($histories)['comment'], 'TransId') !== false, $histories);
    same('stock taken once', 1, 1000 - (int) one("SELECT `quantity` FROM `" . DB_PREFIX . "product` WHERE `product_id` = 40")['quantity'] - $GLOBALS['stockTaken']);
    $GLOBALS['stockTaken']++;
    same('CMI captured it', 'C', mockState($oid)['ops'][0]['stat']);

    $final = comeBack($customer, $paid);
    check('customer lands on the order confirmation', strpos($final['url'], 'checkout/success') !== false, $final['url']);

    $again = callback($paid['fields']);
    same('repeated callback still answered POSTAUTH', 'ACTION=POSTAUTH', trim($again['body']));
    same('repeated callback: no second history', count($histories), count(histories($orderId)));
    $tampered = $paid['fields'];
    $tampered['amount'] = '1.00';
    $answer = callback($tampered);
    check('tampered callback refused', $answer['status'] === 400 && trim($answer['body']) === 'FAILURE', $answer);
    $unsigned = $paid['fields'];
    unset($unsigned['HASH']);
    same('unsigned callback refused', 400, callback($unsigned)['status']);
    same('GET on the callback refused', 405, (new Client(false))->get($GLOBALS['BASE'] . 'index.php?route=' . cmiRoute('callback'), false)['status']);

    // Capture check: CMI captured, the check stops.
    dueNow($orderId);
    check('cron runs', strpos(cron(), 'OK') === 0);
    same('capture check done', 0, (int) tx($orderId)['next_check_at']);
    same('still captured', 2, (int) order($orderId)['order_status_id']);

    // Admin: order tab, list column, refunds.
    $info = $admin->get(ocRoute('sale/order/info'), array('order_id' => $orderId));
    check('CMI tab on the order page', strpos($info['body'], 'cmi-panel') !== false && strpos($info['body'], $oid) !== false);
    $list = $admin->get('sale/order');
    check('CMI column data on the orders list', strpos($list['body'], 'window.CMI_LIST') !== false && strpos($list['body'], 'cmi_admin.js') !== false);
    $total = (float) $tx['amount_charged'];
    $refund = $admin->action($orderId, 'refund', array('amount' => '100.00', 'reason' => 'Article <b>abîmé</b>'));
    check('partial refund made', $refund['success'] === true, $refund);
    same('partial refund keeps the status', 2, (int) order($orderId)['order_status_id']);
    same('refunded amount recorded', 100.0, (float) tx($orderId)['refunded']);
    check('panel refreshed in the answer', strpos($refund['panel'] ?? '', 'cmi-panel') !== false);
    check('reason escaped in the panel', strpos($refund['panel'] ?? '', '<b>abîmé</b>') === false);
    $over = $admin->action($orderId, 'refund', array('amount' => number_format($total, 2, '.', '')));
    check('refund over the balance refused', $over['success'] === false, $over);
    $rest = $admin->action($orderId, 'refund', array('amount' => ''));
    check('refund of the rest made', $rest['success'] === true, $rest);
    same('fully refunded: refunded status', 11, (int) order($orderId)['order_status_id']);
    same('payment refunded', 'refunded', tx($orderId)['payment_state']);
    check('no warning about the storefront (loopback worked)', empty($rest['warning']), $rest);
    $credits = array_values(array_filter(mockState($oid)['ops'], static function ($op) {
        return $op['type'] === 'C';
    }));
    same('two credits on CMI', 2, count($credits));
}

function scenarioManual(Admin $admin)
{
    configure($admin, array('modeconfirm' => '0'));
    $preauth = status('Pre-authorized (CMI)');
    list($customer, $orderId) = checkout();
    $sent = send($customer);
    $paid = pay($sent, 'approve');
    same('callback answered APPROVED', '200 APPROVED', $paid['callback']);
    same('order pre-authorized', $preauth, (int) order($orderId)['order_status_id']);
    same('payment to confirm', 'pre_confirmation_required', tx($orderId)['payment_state']);
    same('CMI left it pre-authorized', 'A', mockState($sent['fields']['oid'])['ops'][0]['stat']);
    $stockBefore = (int) one("SELECT `quantity` FROM `" . DB_PREFIX . "product` WHERE `product_id` = 40")['quantity'];
    $info = $admin->action($orderId, 'preauth_info');
    same('no warning for a fresh pre-authorization', 0, $info['days']);
    mock('/mock/back-office', array('oid' => $sent['fields']['oid'], 'action' => 'age', 'days' => 6));
    $info = $admin->action($orderId, 'preauth_info');
    same('warning after 6 days (CMI\'s authorization date)', 6, $info['days']);
    check('warning text', strpos($info['message'], '6') !== false, $info);
    $confirm = $admin->action($orderId, 'confirm');
    check('Confirm captures', $confirm['success'] === true, $confirm);
    same('order captured', 2, (int) order($orderId)['order_status_id']);
    same('CMI captured it', 'C', mockState($sent['fields']['oid'])['ops'][0]['stat']);
    same('stock taken at capture', $stockBefore - 1, (int) one("SELECT `quantity` FROM `" . DB_PREFIX . "product` WHERE `product_id` = 40")['quantity']);
    $GLOBALS['stockTaken']++;
    $before = count(mock('/mock/state', null, 'GET')['api_log'] ?? array());
    $again = $admin->action($orderId, 'confirm');
    same('second Confirm: already confirmed', 'already_confirmed', $again['code'] ?? '');
    $sentAfter = array_slice(mock('/mock/state', null, 'GET')['api_log'] ?? array(), $before);
    check('second Confirm sent nothing to CMI', !preg_grep('/^PostAuth/', $sentAfter), $sentAfter);

    list($customer, $orderId) = checkout();
    $sent = send($customer);
    pay($sent, 'approve');
    $void = $admin->action($orderId, 'void');
    check('Void made', $void['success'] === true, $void);
    same('order voided status', 16, (int) order($orderId)['order_status_id']);
    same('payment voided', 'voided', tx($orderId)['payment_state']);
    same('CMI voided it', 'V', mockState($sent['fields']['oid'])['ops'][0]['stat']);
    $refund = $admin->action($orderId, 'refund', array('amount' => '1'));
    check('a voided payment cannot be refused... refunded', $refund['success'] === false);
    configure($admin);
}

function scenarioDeclineRetry(Admin $admin)
{
    list($customer, $orderId) = checkout();
    $sent = send($customer);
    $paid = pay($sent, 'decline');
    same('decline answered APPROVED (nothing to capture)', '200 APPROVED', $paid['callback']);
    same('order still not placed', 0, (int) order($orderId)['order_status_id']);
    same('attempt declined', 'failed', tx($orderId)['payment_state']);
    $final = comeBack($customer, $paid);
    check('declined page', strpos($final['body'], 'Payment declined') !== false || strpos($final['body'], 'Paiement refusé') !== false, $final['url'] . ' ' . (preg_match('#<h1>(.*?)</h1>#s', $final['body'], $h) ? $h[1] : substr(strip_tags($final['body']), 0, 300)));
    check('try again offered', strpos($final['body'], 'route=checkout/checkout') !== false);
    $retry = send($customer);
    same('second attempt OrderId', $sent['fields']['oid'] . '-1', $retry['fields']['oid'] ?? '');
    $paid = pay($retry, 'approve');
    same('second attempt paid', 2, (int) order($orderId)['order_status_id']);
    $GLOBALS['stockTaken']++;
    same('two attempts recorded', 2, (int) one("SELECT COUNT(*) AS n FROM `" . DB_PREFIX . "cmi_transaction` WHERE `order_id` = " . $orderId)['n']);
    // A late approval of the first attempt must not be captured.
    $late = mock('/mock/sign', array_merge($paid['fields'], array('oid' => $sent['fields']['oid'], 'ReturnOid' => $sent['fields']['oid'], 'TransId' => 'LATE1')));
    $answer = callback($late);
    same('late approval of another attempt not captured', 'APPROVED', trim($answer['body']));
    check('double payment logged', in_array('log_callback_double_payment', logs($orderId), true), logs($orderId));
    same('order stays paid', 2, (int) order($orderId)['order_status_id']);
}

function scenarioCancel(Admin $admin)
{
    list($customer, $orderId) = checkout();
    $sent = send($customer);
    $cancel = pay($sent, 'cancel');
    $final = visit($customer, $cancel['action']);
    check('cancelled page', strpos($final['body'], 'Payment cancelled') !== false || strpos($final['body'], 'Paiement annulé') !== false, substr(strip_tags($final['body']), 0, 200));
    same('attempt cancelled by the customer', 'client_cancelled', tx($orderId)['payment_state']);
    check('cancel logged', in_array('log_customer_cancelled', logs($orderId), true));
    $forged = $customer->get(storeUrl(cmiRoute('cancel')) . '&oid=' . rawurlencode($sent['fields']['oid']) . '&s=forged');
    check('unsigned cancel link ignored', strpos($forged['url'], 'checkout/checkout') !== false, $forged['url']);
    // Cancel refused when CMI shows a payment (the customer paid in another tab).
    list($customer, $orderId) = checkout();
    $sent = send($customer);
    pay($sent, 'approve', true);
    visit($customer, $sent['fields']['shopurl']);
    check('cancel refused: CMI has a payment', in_array('log_customer_cancel_refused', logs($orderId), true), logs($orderId));
    same('the payment found by the check is recorded', 'pre_confirmation_required', tx($orderId)['payment_state']);
}

function scenarioLostCallback(Admin $admin)
{
    list($customer, $orderId) = checkout();
    $sent = send($customer);
    $paid = pay($sent, 'approve', true);
    same('no callback reached the shop', 'none', $paid['callback']);
    $started = microtime(true);
    $final = comeBack($customer, $paid);
    check('return waited for the callback', microtime(true) - $started >= 5.5);
    check('customer lands on the order confirmation', strpos($final['url'], 'checkout/success') !== false, $final['url']);
    same('recorded as pre-authorized (CMI did not capture)', 'pre_confirmation_required', tx($orderId)['payment_state']);
    same('pre-authorized status', status('Pre-authorized (CMI)'), (int) order($orderId)['order_status_id']);
    check('logged', in_array('log_return_not_captured', logs($orderId), true), logs($orderId));
    $confirm = $admin->action($orderId, 'confirm');
    check('Confirm captures it', $confirm['success'] === true, $confirm);
    $GLOBALS['stockTaken']++;
}

function scenarioCaptureCheck(Admin $admin)
{
    list($customer, $orderId) = checkout();
    $sent = send($customer);
    pay($sent, 'approve');
    $GLOBALS['stockTaken']++;
    mock('/mock/back-office', array('oid' => $sent['fields']['oid'], 'action' => 'uncapture'));
    dueNow($orderId);
    cron();
    same('not captured by CMI: back to pre-authorized', status('Pre-authorized (CMI)'), (int) order($orderId)['order_status_id']);
    same('payment to confirm', 'pre_confirmation_required', tx($orderId)['payment_state']);
    check('capture failure logged', in_array('log_capture_failed', logs($orderId), true), logs($orderId));
}

function scenarioPendingCheck(Admin $admin)
{
    // Never paid: the checks find nothing and change nothing.
    list($customer, $orderId) = checkout();
    $sent = send($customer);
    (new Client(false))->post($GLOBALS['MOCK'] . '/fim/est3Dgate', $sent['fields']);
    dueNow($orderId);
    cron();
    same('nothing on CMI: order still not placed', 0, (int) order($orderId)['order_status_id']);
    same('one check done', 1, (int) tx($orderId)['pending_checks']);
    check('next check scheduled', (int) tx($orderId)['next_check_at'] > time());
    // Paid, but neither the callback nor the customer came back.
    list($customer, $orderId) = checkout();
    $sent = send($customer);
    (new Client(false))->post($GLOBALS['MOCK'] . '/fim/est3Dgate', $sent['fields']);
    (new Client(false))->post($GLOBALS['MOCK'] . '/mock/pay', array('oid' => $sent['fields']['oid'], 'outcome' => 'approve', 'no_callback' => '1'));
    dueNow($orderId);
    cron();
    same('check found the pre-authorization', 'pre_confirmation_required', tx($orderId)['payment_state']);
    same('order placed as pre-authorized', status('Pre-authorized (CMI)'), (int) order($orderId)['order_status_id']);
    $answer = (new Client(false))->get($GLOBALS['BASE'] . 'index.php?route=' . cmiRoute('cron') . '&key=wrong');
    same('cron with a wrong key refused', 403, $answer['status']);
}

function scenarioCurrency(Admin $admin)
{
    list($customer, $orderId) = checkout(array('currency' => 'EUR'));
    $sent = send($customer);
    $order = order($orderId);
    $amountEur = round((float) $order['total'] * (float) $order['currency_value'], 2);
    // OpenCart's rates as they stand (OpenCart 4 may refresh them by itself).
    $eur = (float) one("SELECT `value` FROM `" . DB_PREFIX . "currency` WHERE `code` = 'EUR'")['value'];
    $mad = (float) one("SELECT `value` FROM `" . DB_PREFIX . "currency` WHERE `code` = 'MAD'")['value'];
    same('EUR converted with OpenCart rates', number_format(round($amountEur * ($mad / $eur), 2), 2, '.', ''), $sent['fields']['amount']);
    same('EUR amount shown on CMI\'s page', number_format($amountEur, 2, '.', ''), $sent['fields']['amountCur']);
    configure($admin, array('rates' => array('EUR' => '0.1')));
    $retry = send($customer);
    same('manual rate takes precedence', number_format(round($amountEur * 10, 2), 2, '.', ''), $retry['fields']['amount']);
    pay($retry, 'approve');
    $GLOBALS['stockTaken']++;
    $tx = tx($orderId);
    same('rate frozen at payment', 10.0, round((float) $tx['rate'], 6));
    $refund = $admin->action($orderId, 'refund', array('amount' => '10.00'));
    check('refund in MAD', $refund['success'] === true, $refund);
    configure($admin);
    // No MAD currency, no manual rate: CMI is not offered for EUR.
    q("UPDATE `" . DB_PREFIX . "currency` SET `code` = 'MAX' WHERE `code` = 'MAD'");
    clearCache();
    list(, , $offered) = checkout(array('currency' => 'EUR', 'expect_no_cmi' => true));
    check('without a MAD rate CMI is not offered', !$offered);
    q("UPDATE `" . DB_PREFIX . "currency` SET `code` = 'MAD' WHERE `code` = 'MAX'");
    clearCache();
}

function scenarioForeign(Admin $admin)
{
    configure($admin, array('modeconfirm' => '0'));
    list($customer, $orderId) = checkout();
    $sent = send($customer);
    pay($sent, 'approve');
    // The OrderId recorded here belongs, at CMI, to another website's older payment.
    $foreignOid = 'FOREIGN-' . uniqid();
    mock('/mock/seed', array('oid' => $foreignOid, 'amount' => 999, 'days_ago' => 40));
    q("UPDATE `" . DB_PREFIX . "cmi_transaction` SET `oid` = '" . $foreignOid . "', `own_ids` = '[]' WHERE `order_id` = " . $orderId);
    $before = count(mock('/mock/state', null, 'GET')['api_log'] ?? array());
    $confirm = $admin->action($orderId, 'confirm');
    same('another website\'s payment is never confirmed', 'foreign', $confirm['code'] ?? '');
    $refund = $admin->action($orderId, 'refund', array('amount' => '5'));
    check('nor refunded', $refund['success'] === false, $refund);
    $void = $admin->action($orderId, 'void');
    check('nor voided', $void['success'] === false, $void);
    $check = $admin->action($orderId, 'check');
    check('Check CMI reports it as a problem', $check['success'] === false && ($check['code'] ?? '') === 'FOREIGN', $check);
    $sentAfter = array_slice(mock('/mock/state', null, 'GET')['api_log'] ?? array(), $before);
    check('only read-only queries were sent', !preg_grep('/^(PostAuth|Void|Credit)/', $sentAfter), $sentAfter);
    same('the order kept its status', status('Pre-authorized (CMI)'), (int) order($orderId)['order_status_id']);
    configure($admin);
}

function scenarioStandard(Admin $admin)
{
    configure($admin, array('kit' => 'standard'));
    list($customer, $orderId) = checkout();
    $sent = send($customer);
    same('Standard Kit: no automatic check scheduled', 0, (int) tx($orderId)['next_check_at']);
    pay($sent, 'approve');
    $GLOBALS['stockTaken']++;
    same('paid', 2, (int) order($orderId)['order_status_id']);
    same('no capture check without the API', 0, (int) tx($orderId)['next_check_at']);
    $action = $admin->action($orderId, 'refund', array('amount' => '1'));
    check('actions refused without the API', $action['success'] === false, $action);
    $info = $admin->get(ocRoute('sale/order/info'), array('order_id' => $orderId));
    check('tab says to use the CMI back office', strpos($info['body'], 'CMI back office') !== false || strpos($info['body'], 'back-office CMI') !== false);
    configure($admin);
}

function scenarioCheckoutTexts(Admin $admin)
{
    $title = 'Carte & CMI <b>x</b>';
    $description = "Paiement sécurisé <i>\nDeuxième ligne & fin";
    configure($admin, array('title' => array('1' => $title), 'description' => array('1' => $description)));
    $stored = setting('payment_cmi_title');
    same('title stored HTML-escaped once', 'Carte &amp; CMI &lt;b&gt;x&lt;/b&gt;', is_array($stored) ? (string) reset($stored) : '');
    $page = $admin->get(cmiRoute())['body'];
    check('title shown as typed in the form', strpos($page, 'value="Carte &amp; CMI &lt;b&gt;x&lt;/b&gt;"') !== false);
    check('description shown as typed in the form', strpos($page, 'Paiement sécurisé &lt;i&gt;') !== false);
    configure($admin, array('title' => array('1' => $title), 'description' => array('1' => $description)));
    $again = setting('payment_cmi_title');
    same('saving again does not encode twice', 'Carte &amp; CMI &lt;b&gt;x&lt;/b&gt;', is_array($again) ? (string) reset($again) : '');
    $long = setting('payment_cmi_description');
    check('description stored', is_array($long) && strpos((string) reset($long), 'Deuxième ligne') !== false, $long);

    list($customer, $orderId) = checkout();
    $confirm = $GLOBALS['lastConfirm'];
    check('description at checkout, escaped, line breaks kept', (bool) preg_match('#Paiement sécurisé &lt;i&gt;<br ?/?>\s*Deuxième ligne &amp; fin#u', $confirm), substr(strip_tags($confirm), 0, 300));
    check('no HTML from the description', strpos($confirm, 'sécurisé <i>') === false);
    check('no HTML from the title in the payment methods', strpos($GLOBALS['lastMethods'], '<b>x') === false, substr($GLOBALS['lastMethods'], 0, 400));
    configure($admin);
    $plain = checkout();
    check('no description when empty', strpos($GLOBALS['lastConfirm'], 'cmi-description') === false);
}

function scenarioWarnings(Admin $admin)
{
    configure($admin);
    $page = $admin->get(cmiRoute())['body'];
    same('complete settings: only the HTTPS warning (the bench uses http)', 1, substr_count($page, 'cmi-setup-warning'));
    check('storefront without HTTPS reported', strpos($page, 'does not use HTTPS') !== false);
    setSetting('payment_cmi', 'payment_cmi_merchant_id', '');
    setSetting('payment_cmi', 'payment_cmi_passwordapi', '');
    $page = $admin->get(cmiRoute())['body'];
    check('missing Client ID reported', strpos($page, 'not offered at checkout yet: enter the Client ID (merchant ID)') !== false);
    check('Complete Kit without its API password reported', strpos($page, 'missing: API password') !== false);
    setSetting('payment_cmi', 'payment_cmi_kit', 'standard');
    $page = $admin->get(cmiRoute())['body'];
    check('Standard Kit: no API warning', strpos($page, 'missing: API password') === false);
    configure($admin);
}

function scenarioGdpr(Admin $admin)
{
    global $OC4;
    if (!$OC4) {
        echo "  (OpenCart 3.0 has no GDPR tools: nothing to test)\n";

        return;
    }
    configure($admin);
    list($customer, $orderId) = checkout();
    $sent = send($customer);
    pay($sent, 'approve');
    $email = 'gdpr-' . $orderId . '@example.test';
    q("UPDATE `" . DB_PREFIX . "order` SET `email` = '" . $email . "' WHERE `order_id` = " . $orderId);
    $answer = json_decode(tx($orderId)['last_response'], true);
    same('card recorded', '411111***1111', $answer['MaskedPan'] ?? '');

    // Export: the customer's request, approved by the admin, is e-mailed.
    @unlink('/tmp/cmi-mail.log');
    setSetting('config', 'config_mail_engine', 'mail');
    q("UPDATE `" . DB_PREFIX . "event` SET `status` = 1 WHERE `code` = 'admin_mail_gdpr'");
    $gdprId = insertRow('gdpr', array('store_id' => 0, 'language_id' => 1, 'code' => bin2hex(random_bytes(8)), 'email' => $email, 'action' => 'export', 'status' => 1, 'date_added' => date('Y-m-d H:i:s')));
    $approve = $admin->get(ocRoute('customer/gdpr/approve'), array('gdpr_id' => $gdprId));
    q("UPDATE `" . DB_PREFIX . "event` SET `status` = 0 WHERE `code` = 'admin_mail_gdpr'");
    setSetting('config', 'config_mail_engine', '');
    $mail = sentMails();
    check('export e-mail sent', strpos($mail, $email) !== false || strpos($mail, 'gdpr') !== false || $mail !== '', $approve['body']);
    check('export lists the CMI payment', strpos($mail, 'Card payments (CMI)') !== false && strpos($mail, $sent['fields']['oid']) !== false, substr(strip_tags($mail), 0, 600));
    check('export shows only the last 4 digits', strpos($mail, '**** 1111') !== false && strpos($mail, '411111') === false);

    // Deletion: OpenCart's GDPR cron deletes the customer once the request is due.
    $customerId = insertRow('customer', array('customer_group_id' => 1, 'store_id' => 0, 'language_id' => 1, 'firstname' => 'Said', 'lastname' => 'El Idrissi', 'email' => $email, 'telephone' => '', 'password' => '', 'custom_field' => '', 'status' => 1, 'date_added' => date('Y-m-d H:i:s')));
    q("UPDATE `" . DB_PREFIX . "order` SET `customer_id` = " . $customerId . " WHERE `order_id` = " . $orderId);
    insertRow('gdpr', array('store_id' => 0, 'language_id' => 1, 'code' => bin2hex(random_bytes(8)), 'email' => $email, 'action' => 'remove', 'status' => 2, 'date_added' => date('Y-m-d H:i:s')));
    q("UPDATE `" . DB_PREFIX . "cron` SET `status` = 1, `date_modified` = '2000-01-01 00:00:00' WHERE `code` = 'gdpr'");
    // OpenCart's cron address (System > Maintenance > Cron Jobs; 4.1's cron.php fails to start).
    $cron = (new Client())->get(storeUrl('cron/cron'));
    same('customer deleted by OpenCart', null, one("SELECT `customer_id` FROM `" . DB_PREFIX . "customer` WHERE `customer_id` = " . $customerId), $cron['status'] . ' ' . substr($cron['body'], 0, 300));
    $after = tx($orderId);
    $answer = json_decode($after['last_response'], true);
    check('card digits and brand removed', !isset($answer['MaskedPan']) && !isset($answer['EXTRA_CARDBRAND']), $answer);
    check('payment kept for accounting', $after['payment_state'] === 'confirmed' && (float) $after['amount_charged'] > 0 && ($answer['TransId'] ?? '') !== '');
}

function scenarioAudit(Admin $admin)
{
    global $OC4, $BASE;
    configure($admin);

    // CMI's addresses only: another host would receive the card entry or the hidden API password.
    $attempts = array(
        array('gateway', 'https://evil.example/fim/est3Dgate'),
        array('apigateway', 'https://payment.cmi.co.ma.evil.example/fim/api'),
        array('apigateway', 'https://user@evil.example/fim/api'),
    );
    foreach ($attempts as $attempt) {
        $answer = $admin->saveSettings(baseSettings(array($attempt[0] => $attempt[1])));
        check('refused: ' . $attempt[0] . ' ' . $attempt[1], strpos($answer['body'], 'Only CMI') !== false);
    }
    $answer = $admin->saveSettings(baseSettings(array('kit' => 'standard', 'apigateway' => 'https://evil.example/fim/api')));
    check('API address checked with the Standard Kit too', strpos($answer['body'], 'Only CMI') !== false);
    same('refused saves changed nothing', 'https://cmi.test/fim/api', setting('payment_cmi_apigateway'));
    configure($admin, array('gateway' => 'https://testpayment.cmi.co.ma/fim/est3Dgate'));
    same('CMI\'s own address accepted', 'https://testpayment.cmi.co.ma/fim/est3Dgate', setting('payment_cmi_gateway'));
    configure($admin);

    // An approval needs Response "Approved" too.
    list($customer, $orderId) = checkout();
    $sent = send($customer);
    $answer = callback(signedResult($sent, array('ProcReturnCode' => '00', 'Response' => 'Declined')));
    same('ProcReturnCode 00 with Response Declined: not paid', 'failed', tx($orderId)['payment_state'], $answer['body']);
    same('order not placed', 0, (int) order($orderId)['order_status_id']);

    // Text from CMI is printed escaped.
    list($customer, $xssOrder) = checkout();
    $sent = send($customer);
    callback(signedResult($sent, array('ProcReturnCode' => '05', 'Response' => 'Declined', 'ErrMsg' => '<script>alert("cmi")</script>')));
    $page = $admin->get(ocRoute('sale/order/info'), array('order_id' => $xssOrder))['body'];
    check('order page shows the CMI tab', strpos($page, 'cmi-panel') !== false);
    check('CMI error text not printed as HTML', strpos($page, '<script>alert("cmi")') === false);

    // A paid order for the permission checks.
    list($customer, $paidOrder) = checkout();
    pay(send($customer), 'approve');
    same('paid', 'confirmed', tx($paidOrder)['payment_state']);

    // An admin who may only view the extension.
    $route = $OC4 ? 'extension/cmi/payment/cmi' : 'extension/payment/cmi';
    $groupId = insertRow('user_group', array('name' => 'CMI viewer ' . time(), 'permission' => json_encode(array('access' => array($route, 'sale/order'), 'modify' => array()))));
    $password = 'Viewer-2026';
    insertRow('user', array('user_group_id' => $groupId, 'username' => 'viewer' . $groupId, 'password' => $OC4 ? password_hash($password, PASSWORD_DEFAULT) : md5($password), 'salt' => '', 'firstname' => 'View', 'lastname' => 'Only', 'email' => 'viewer' . $groupId . '@example.test', 'status' => 1, 'date_added' => date('Y-m-d H:i:s')));
    $viewer = new Admin('viewer' . $groupId, $password);
    $answer = $viewer->action($paidOrder, 'refund', array('amount' => '1.00'));
    check('view-only admin cannot refund', empty($answer['success']) && stripos((string) ($answer['message'] ?? ''), 'permission') !== false, $answer);
    $answer = $viewer->action($paidOrder, 'check');
    check('view-only admin cannot run Check CMI', empty($answer['success']), $answer);
    $viewer->saveSettings(baseSettings(array('merchant_id' => '999999999')));
    same('view-only admin cannot change the settings', '600000001', setting('payment_cmi_merchant_id'));
    same('nothing refunded', 0.0, (float) tx($paidOrder)['refunded']);

    // Actions need a POST with the admin's token.
    $get = $admin->get(cmiRoute('action'), array('order_id' => $paidOrder, 'cmi_action' => 'check'));
    $json = json_decode($get['body'], true);
    check('action by GET refused', !is_array($json) || empty($json['success']), substr($get['body'], 0, 200));
    $anonymous = (new Client())->post($BASE . 'admin/index.php?route=' . cmiRoute('action'), array('order_id' => $paidOrder, 'cmi_action' => 'refund'));
    $json = json_decode($anonymous['body'], true);
    check('action without a session refused', !is_array($json) || empty($json['success']), $anonymous['status']);
    $forged = (new Client())->post($admin->url(cmiRoute('action')), array('order_id' => $paidOrder, 'cmi_action' => 'refund'));
    $json = json_decode($forged['body'], true);
    check('action with the token but without the session refused', !is_array($json) || empty($json['success']), $forged['status']);

    // The admin's signed status change (admin -> storefront).
    $history = $BASE . 'index.php?route=' . cmiRoute('history');
    $key = (string) setting('payment_cmi_internal_key');
    $signed = static function (int $orderId, int $statusId, int $time) use ($key): array {
        $comment = 'audit';
        $message = 'history|' . $orderId . '|' . $statusId . '|0|' . $time . '|' . hash('sha256', $comment);

        return array('order_id' => $orderId, 'order_status_id' => $statusId, 'notify' => 0, 'time' => $time, 'comment' => $comment, 'signature' => hash_hmac('sha256', $message, $key));
    };
    $forgedHistory = array('signature' => str_repeat('0', 64)) + $signed($paidOrder, 7, time());
    same('status change with a wrong signature refused', 403, (new Client(false))->post($history, $forgedHistory)['status']);
    same('status change signed 10 minutes ago refused', 403, (new Client(false))->post($history, $signed($paidOrder, 7, time() - 600))['status']);
    $valid = $signed($paidOrder, 2, time());
    same('status change signed by the admin accepted', 200, (new Client(false))->post($history, $valid)['status']);
    same('the same signed request replayed: refused', 403, (new Client(false))->post($history, $valid)['status']);

    // No customer data in the logs.
    $logs = '';
    foreach (glob(DIR_STORAGE . 'logs/*.log') ?: array() as $file) {
        $logs .= (string) file_get_contents($file);
    }
    foreach (array('said@example.test', 'Idrissi', '600-000-000', 'Ibn Battouta', '411111') as $data) {
        check('logs hold no "' . $data . '"', stripos($logs, $data) === false);
    }
}

function scenarioUninstall(Admin $admin)
{
    $count = (int) one("SELECT COUNT(*) AS n FROM `" . DB_PREFIX . "cmi_transaction`")['n'];
    $admin->extension('uninstall');
    check('uninstall keeps the payment records', $count > 0 && (int) one("SELECT COUNT(*) AS n FROM `" . DB_PREFIX . "cmi_transaction`")['n'] === $count);
    check('uninstall removes the event', !one("SELECT * FROM `" . DB_PREFIX . "event` WHERE `code` = 'cmi_payment'"));
    if ($GLOBALS['OC4']) {
        check('uninstall removes the cron job', !one("SELECT * FROM `" . DB_PREFIX . "cron` WHERE `code` = 'cmi_payment'"));
    }
    $admin->extension('install');
    configure($admin);
    check('reinstall: records still there', (int) one("SELECT COUNT(*) AS n FROM `" . DB_PREFIX . "cmi_transaction`")['n'] === $count);
    check('reinstall: event back', (bool) one("SELECT * FROM `" . DB_PREFIX . "event` WHERE `code` = 'cmi_payment'"));
    if ($GLOBALS['OC4']) {
        same('reinstall: one cron job', 1, (int) one("SELECT COUNT(*) AS n FROM `" . DB_PREFIX . "cron` WHERE `code` = 'cmi_payment'")['n']);
    }
    same('reinstall: a single "Pre-authorized (CMI)" status', 1, (int) one("SELECT COUNT(*) AS n FROM `" . DB_PREFIX . "order_status` WHERE `name` = 'Pre-authorized (CMI)' AND `language_id` = 1")['n']);
}

// ── Run ──────────────────────────────────────────────────────────────────────

$all = array(
    'settings' => 'scenarioSettings', 'automatic' => 'scenarioAutomatic', 'manual' => 'scenarioManual', 'decline' => 'scenarioDeclineRetry',
    'cancel' => 'scenarioCancel', 'lost' => 'scenarioLostCallback', 'capture' => 'scenarioCaptureCheck', 'pending' => 'scenarioPendingCheck',
    'currency' => 'scenarioCurrency', 'foreign' => 'scenarioForeign', 'standard' => 'scenarioStandard',
    'checkout-texts' => 'scenarioCheckoutTexts', 'warnings' => 'scenarioWarnings', 'gdpr' => 'scenarioGdpr', 'audit' => 'scenarioAudit',
    'uninstall' => 'scenarioUninstall',
);
$chosen = array_slice($argv, 1) ?: array_keys($all);
$stockTaken = 0;
try {
    $admin = setup();
    $stockTaken = 1000 - (int) one("SELECT `quantity` FROM `" . DB_PREFIX . "product` WHERE `product_id` = 40")['quantity'];
    foreach ($chosen as $name) {
        if (!isset($all[$name])) {
            throw new RuntimeException('Unknown scenario ' . $name);
        }
        $scenario = $name;
        echo "== " . $name . "\n";
        try {
            $all[$name]($admin);
        } catch (Throwable $e) {
            $failures[] = '[' . $name . '] exception: ' . $e->getMessage() . ' (' . basename($e->getFile()) . ':' . $e->getLine() . ')';
            echo '  FAIL  exception: ' . $e->getMessage() . ' (' . basename($e->getFile()) . ':' . $e->getLine() . ")\n";
        }
    }
} catch (Throwable $e) {
    $failures[] = 'exception: ' . $e->getMessage() . ' (' . basename($e->getFile()) . ':' . $e->getLine() . ')';
}

$errors = '/var/www/html/system/storage/logs/error.log';
if (is_file($errors) && filesize($errors) > 0) {
    $lines = array_filter(file($errors, FILE_IGNORE_NEW_LINES), static function ($line) {
        return stripos($line, 'cmi') !== false;
    });
    if ($lines) {
        $failures[] = 'PHP errors mentioning CMI in error.log: ' . implode(' | ', array_slice($lines, -5));
    }
}

echo sprintf("\nOpenCart %s: %d checks passed, %d failed.\n", (string) getenv('OC_VERSION'), $passed, count($failures));
foreach ($failures as $failure) {
    echo '  FAIL: ' . $failure . "\n";
}
exit($failures ? 1 : 0);
