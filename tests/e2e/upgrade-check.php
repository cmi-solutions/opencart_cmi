<?php
/**
 * Upgrade test from version 1.x, in two phases around the copy of the 2.0 files (upgrade.sh):
 *
 *   php upgrade-check.php before 1.2   a shop running 1.x: settings, a paid order, a payment in progress
 *   php upgrade-check.php after 1.2    the same shop on 2.0: settings kept, tables and status created,
 *                                      the 1.x orders handled
 */

require __DIR__ . '/lib.php';

$phase = $argv[1] ?? '';
$legacy = $argv[2] ?? '1.2';
$scenario = 'upgrade ' . $legacy . ' ' . $phase;
$stateFile = '/tmp/cmi-upgrade.json';
echo "== " . $scenario . "\n";

try {
    if ($phase === 'before') {
        // Version 1.x installed from Extensions > Payments, configured as a merchant would.
        $admin = new Admin();
        q("INSERT INTO `" . DB_PREFIX . "currency` SET `title` = 'Dirham', `code` = 'MAD', `symbol_left` = '', `symbol_right` = ' DH', `decimal_place` = '2', `value` = 10.00000000, `status` = 1, `date_modified` = NOW()");
        q("UPDATE `" . DB_PREFIX . "event` SET `status` = 0 WHERE `action` LIKE 'mail/%'");
        $install = $admin->get('extension/extension/payment/install', array('extension' => 'cmi'));
        check('1.x installed', $install['status'] === 200 && (bool) one("SELECT * FROM `" . DB_PREFIX . "extension` WHERE `code` = 'cmi'"));
        $settings = array(
            'payment_cmi_merchant_id' => '600000001', 'payment_cmi_secret' => 'TEST_store_key_2026',
            'payment_cmi_gateway' => 'https://testpayment.cmi.co.ma/fim/est3Dgate', 'payment_cmi_modeconfirm' => '1',
            'payment_cmi_order_status_id' => '2', 'payment_cmi_pending_status_id' => '10', 'payment_cmi_total' => '',
            'payment_cmi_geo_zone_id' => '0', 'payment_cmi_status' => '1', 'payment_cmi_sort_order' => '3',
        );
        if ($legacy === '1.2') {
            $settings += array(
                'payment_cmi_modecallback' => '1', 'payment_cmi_apigateway' => 'https://cmi.test/fim/api',
                'payment_cmi_usernameapi' => 'apiuser', 'payment_cmi_passwordapi' => 'apipass', 'payment_cmi_autoredirect' => '1',
            );
        }
        foreach ($settings as $key => $value) {
            setSetting('payment_cmi', $key, $value);
        }
        // A payment in progress (the customer is on CMI's page) and a paid order.
        list(, $inFlight) = checkout(array('legacy' => true));
        list(, $paid) = checkout(array('legacy' => true));
        q("UPDATE `" . DB_PREFIX . "order` SET `order_status_id` = 2 WHERE `order_id` = " . $paid);
        q("INSERT INTO `" . DB_PREFIX . "order_history` SET `order_id` = " . $paid . ", `order_status_id` = 2, `notify` = 0, `comment` = 'Paid with CMI 1.x', `date_added` = NOW()");
        same('payment in progress is a "missing order"', 0, (int) order($inFlight)['order_status_id']);
        file_put_contents($stateFile, json_encode(array('in_flight' => $inFlight, 'paid' => $paid)));
    } elseif ($phase === 'after') {
        $state = json_decode((string) file_get_contents($stateFile), true);
        // The merchant opens the CMI settings: the update runs.
        $admin = new Admin();
        $page = $admin->get('extension/payment/cmi');
        check('settings page opens after the update', $page['status'] === 200 && strpos($page['body'], 'cmi-tab-connection') !== false);
        same('version recorded', '2.0.0', setting('payment_cmi_version'));
        check('tables created', (bool) q("SHOW TABLES LIKE '" . DB_PREFIX . "cmi_transaction'"));
        same('client ID kept', '600000001', setting('payment_cmi_merchant_id'));
        same('store key kept', 'TEST_store_key_2026', setting('payment_cmi_secret'));
        same('captured status kept', '2', setting('payment_cmi_order_status_id'));
        same('environment from the 1.x URL', 'test', setting('payment_cmi_environment'));
        same('kit', $legacy === '1.2' ? 'complete' : 'standard', setting('payment_cmi_kit'));
        same('automatic confirmation kept', '1', setting('payment_cmi_modeconfirm'));
        check('pre-authorized status created', (int) setting('payment_cmi_preauth_status_id') > 0 && status('Pre-authorized (CMI)') === (int) setting('payment_cmi_preauth_status_id'));
        check('OrderId prefix generated', (bool) preg_match('/^OC[0-9A-F]{4}-$/', (string) setting('payment_cmi_prefix')));
        check('orders list event registered', (bool) one("SELECT * FROM `" . DB_PREFIX . "event` WHERE `code` = 'cmi_payment'"));
        check('1.x templates removed', !is_file('/var/www/html/admin/view/template/extension/payment/cmitpl.twig') && !is_file('/var/www/html/catalog/view/theme/default/template/extension/payment/cmitpl.twig'));
        if ($legacy === '1.2') {
            // Saving the form must keep the hidden values (internal keys, 1.x values).
            $saved = $admin->saveSettings(baseSettings(array('prefix' => (string) setting('payment_cmi_prefix'))));
            same('settings form saved', 302, $saved['status']);
            same('1.x "pending" status kept for the 1.x orders', '10', setting('payment_cmi_pending_status_id'));
        }

        // CMI answers the payment the customer started on 1.x (OrderId = order number).
        $inFlight = (int) $state['in_flight'];
        $order = order($inFlight);
        $amount = number_format(round((float) $order['total'] * 10, 2), 2, '.', '');
        $fields = mock('/mock/sign', array(
            'clientid' => '600000001', 'oid' => (string) $inFlight, 'amount' => $amount, 'currency' => '504', 'Response' => 'Approved',
            'ProcReturnCode' => '00', 'TransId' => 'LEGACY1', 'AuthCode' => '123456', 'HostRefNum' => '111', 'ReturnOid' => (string) $inFlight,
            'EXTRA.TRXDATE' => date('Ymd H:i:s'), 'rnd' => 'abc', 'storetype' => '3d_pay_hosting',
        ));
        $answer = callback($fields);
        same('1.x payment answered POSTAUTH', 'ACTION=POSTAUTH', trim($answer['body']));
        same('1.x payment placed the order', 2, (int) order($inFlight)['order_status_id']);
        $tx = tx($inFlight);
        check('1.x payment recorded', ($tx['oid'] ?? '') === (string) $inFlight && (int) $tx['legacy'] === 1 && $tx['payment_state'] === 'confirmed', $tx);
        // The 1.x customer's browser comes back to the callback address (1.x "callback" mode).
        $browser = (new Client(false))->request('POST', $GLOBALS['BASE'] . 'index.php?route=extension/payment/cmi/callback', $fields, false, array('Sec-Fetch-Mode: navigate'));
        check('1.x customer return redirected to the result page', $browser['status'] === 302 && strpos($browser['location'], 'cmi/result') !== false, $browser);

        // The 1.x paid order in the admin.
        $paid = (int) $state['paid'];
        $info = $admin->get('sale/order/info', array('order_id' => $paid));
        check('CMI tab on a 1.x order', strpos($info['body'], 'cmi-panel') !== false && strpos($info['body'], 'version 1.x') !== false);
        $tx = tx($paid);
        check('1.x order recorded as captured', ($tx['payment_state'] ?? '') === 'confirmed' && ($tx['oid'] ?? '') === (string) $paid, $tx);
        if ($legacy === '1.2') {
            $check = $admin->action($paid, 'check');
            check('Check CMI on a 1.x order', isset($check['message']) && $check['message'] !== '', $check);
            same('nothing changed: CMI does not know it (mock)', 2, (int) order($paid)['order_status_id']);
        }
        // A new payment uses the 2.0 flow.
        configure($admin, array('prefix' => (string) setting('payment_cmi_prefix')));
        list($customer, $orderId) = checkout();
        $sent = send($customer);
        check('new payment with a prefixed OrderId', strpos($sent['fields']['oid'], (string) setting('payment_cmi_prefix')) === 0, $sent);
        pay($sent, 'approve');
        same('new payment paid', 2, (int) order($orderId)['order_status_id']);
    } else {
        throw new RuntimeException('Usage: upgrade-check.php before|after 1.0|1.2');
    }
} catch (Throwable $e) {
    $failures[] = 'exception: ' . $e->getMessage() . ' (' . basename($e->getFile()) . ':' . $e->getLine() . ')';
    echo '  FAIL  exception: ' . $e->getMessage() . "\n";
}

echo sprintf("%s: %d checks passed, %d failed.\n", $scenario, $passed, count($failures));
foreach ($failures as $failure) {
    echo '  FAIL: ' . $failure . "\n";
}
exit($failures ? 1 : 0);
