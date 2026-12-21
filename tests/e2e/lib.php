<?php
/**
 * Helpers of the end-to-end tests (harness.php, upgrade-check.php): database, HTTP client,
 * admin session, guest checkout, the mock of CMI.
 */

error_reporting(E_ALL);
ini_set('display_errors', '1');

require '/var/www/html/config.php';

$PORT = (string) getenv('PORT');
$BASE = 'http://localhost:' . $PORT . '/';
$MOCK = rtrim((string) getenv('CMI_MOCK'), '/');
$ADMIN_PASSWORD = (string) getenv('ADMIN_PASSWORD');
$STORE_KEY = 'TEST_store_key_2026';
// OpenCart 4 keeps its extensions under extension/<name>/ (routes extension/cmi/payment/cmi.<method>).
$OC4 = is_dir('/var/www/html/extension/opencart');

$db = new mysqli(DB_HOSTNAME, DB_USERNAME, DB_PASSWORD, DB_DATABASE, (int) DB_PORT);
$db->set_charset('utf8mb4');

$passed = 0;
$failures = array();
$scenario = '';

// ── Assertions ───────────────────────────────────────────────────────────────

function check(string $label, bool $condition, $detail = null)
{
    global $passed, $failures, $scenario;
    if ($condition) {
        ++$passed;
        echo '  ok    ' . $label . "\n";
    } else {
        $failures[] = '[' . $scenario . '] ' . $label . ($detail !== null ? ' — ' . (is_string($detail) ? $detail : json_encode($detail)) : '');
        echo '  FAIL  ' . $label . ($detail !== null ? ' — ' . (is_string($detail) ? substr($detail, 0, 400) : json_encode($detail)) : '') . "\n";
    }
}

function same(string $label, $expected, $actual)
{
    check($label, $expected == $actual, 'expected ' . var_export($expected, true) . ', got ' . var_export($actual, true));
}

// ── Database ─────────────────────────────────────────────────────────────────

function q(string $sql): array
{
    global $db;
    $result = $db->query($sql);
    if ($result === false) {
        throw new RuntimeException('SQL error: ' . $db->error . ' in ' . $sql);
    }
    if ($result === true) {
        return array();
    }

    return $result->fetch_all(MYSQLI_ASSOC);
}

function one(string $sql)
{
    $rows = q($sql);

    return $rows ? $rows[0] : null;
}

function setting(string $key)
{
    $row = one("SELECT `value`, `serialized` FROM `" . DB_PREFIX . "setting` WHERE `store_id` = 0 AND `key` = '" . addslashes($key) . "'");
    if (!$row) {
        return null;
    }

    return $row['serialized'] ? json_decode($row['value'], true) : $row['value'];
}

function setSetting(string $code, string $key, $value)
{
    q("DELETE FROM `" . DB_PREFIX . "setting` WHERE `store_id` = 0 AND `key` = '" . addslashes($key) . "'");
    $serialized = is_array($value) ? 1 : 0;
    $stored = is_array($value) ? json_encode($value) : (string) $value;
    q("INSERT INTO `" . DB_PREFIX . "setting` SET `store_id` = 0, `code` = '" . addslashes($code) . "', `key` = '" . addslashes($key) . "', `value` = '" . addslashes($stored) . "', `serialized` = " . $serialized);
}

/** Inserts a row, giving every NOT NULL column without a default an empty value; returns its id. */
function insertRow(string $table, array $values): int
{
    $columns = q("SHOW COLUMNS FROM `" . DB_PREFIX . $table . "`");
    $values = array_intersect_key($values, array_flip(array_column($columns, 'Field')));
    foreach ($columns as $column) {
        if (!array_key_exists($column['Field'], $values) && $column['Null'] === 'NO' && $column['Default'] === null && strpos($column['Extra'], 'auto_increment') === false) {
            $values[$column['Field']] = preg_match('/int|decimal|float|double/i', $column['Type']) ? 0 : (stripos($column['Type'], 'date') === 0 ? date('Y-m-d H:i:s') : '');
        }
    }
    $set = array();
    foreach ($values as $field => $value) {
        $set[] = "`" . $field . "` = '" . addslashes((string) $value) . "'";
    }
    q("INSERT INTO `" . DB_PREFIX . $table . "` SET " . implode(', ', $set));

    return (int) one("SELECT LAST_INSERT_ID() AS `id`")['id'];
}

/** The HTML parts of the e-mails PHP's mail() wrote to the bench's file (base64 parts decoded). */
function sentMails(): string
{
    $raw = (string) @file_get_contents('/tmp/cmi-mail.log');
    preg_match_all('/Content-Transfer-Encoding: base64\r?\n\r?\n(.*?)(?=\r?\n\r?\n|\r?\n--|$)/s', $raw, $parts);
    $decoded = '';
    foreach ($parts[1] as $part) {
        $decoded .= base64_decode((string) preg_replace('/\s+/', '', $part)) . "\n";
    }

    return $decoded;
}

function order(int $orderId): array
{
    return one("SELECT * FROM `" . DB_PREFIX . "order` WHERE `order_id` = " . $orderId) ?: array();
}

function tx(int $orderId): array
{
    return one("SELECT * FROM `" . DB_PREFIX . "cmi_transaction` WHERE `order_id` = " . $orderId . " ORDER BY `attempt` DESC, `cmi_transaction_id` DESC LIMIT 1") ?: array();
}

function logs(int $orderId): array
{
    return array_column(q("SELECT `message` FROM `" . DB_PREFIX . "cmi_transaction_log` WHERE `order_id` = " . $orderId . " ORDER BY `cmi_transaction_log_id`"), 'message');
}

function histories(int $orderId): array
{
    return q("SELECT `order_status_id`, `comment`, `notify` FROM `" . DB_PREFIX . "order_history` WHERE `order_id` = " . $orderId . " ORDER BY `order_history_id`");
}

function status(string $name): int
{
    $row = one("SELECT `order_status_id` FROM `" . DB_PREFIX . "order_status` WHERE `name` = '" . addslashes($name) . "' AND `language_id` = 1");

    return $row ? (int) $row['order_status_id'] : 0;
}

// ── Routes ───────────────────────────────────────────────────────────────────

/** The extension's route, or one of its methods. */
function cmiRoute(string $method = ''): string
{
    global $OC4;
    if ($OC4) {
        return 'extension/cmi/payment/cmi' . ($method !== '' ? '.' . $method : '');
    }

    return 'extension/payment/cmi' . ($method !== '' ? '/' . $method : '');
}

/** An OpenCart route with the version's method separator ("a/b/c" on OpenCart 3, "a/b.c" on OpenCart 4). */
function ocRoute(string $route): string
{
    global $OC4;

    return $OC4 ? preg_replace('#/([a-z_]+)$#', '.$1', $route) : $route;
}

/** A storefront address. */
function storeUrl(string $route, array $args = array()): string
{
    global $BASE, $OC4;
    if ($OC4) {
        $args = array('language' => 'en-gb') + $args;
    }

    return $BASE . 'index.php?' . http_build_query(array('route' => $route) + $args);
}

// ── HTTP ─────────────────────────────────────────────────────────────────────

class Client
{
    public $jar;

    public function __construct(bool $cookies = true)
    {
        $this->jar = $cookies ? tempnam(sys_get_temp_dir(), 'jar') : null;
    }

    /** @return array{status: int, body: string, location: string, url: string} */
    public function request(string $method, string $url, $data = null, bool $follow = false, array $headers = array()): array
    {
        $curl = curl_init($url);
        $options = array(
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HEADER => false,
            CURLOPT_FOLLOWLOCATION => $follow,
            CURLOPT_MAXREDIRS => 10,
            CURLOPT_TIMEOUT => 90,
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_HTTPHEADER => $headers,
            // OpenCart 4 records the browser of each admin login.
            CURLOPT_USERAGENT => 'Mozilla/5.0 (CMI e2e tests)',
        );
        if ($this->jar) {
            $options[CURLOPT_COOKIEJAR] = $this->jar;
            $options[CURLOPT_COOKIEFILE] = $this->jar;
        }
        if ($data !== null) {
            $upload = is_array($data) && array_filter($data, static function ($value) {
                return $value instanceof CURLFile;
            });
            $options[CURLOPT_POSTFIELDS] = is_array($data) && !$upload ? http_build_query($data) : $data;
        }
        curl_setopt_array($curl, $options);
        $body = (string) curl_exec($curl);
        $info = curl_getinfo($curl);
        $error = curl_error($curl);
        curl_close($curl);
        if ($error !== '') {
            throw new RuntimeException('HTTP error on ' . $url . ': ' . $error);
        }

        return array('status' => (int) $info['http_code'], 'body' => $body, 'location' => (string) ($info['redirect_url'] ?? ''), 'url' => (string) $info['url']);
    }

    public function get(string $url, bool $follow = true): array
    {
        return $this->request('GET', $url, null, $follow);
    }

    public function post(string $url, array $data, bool $follow = false): array
    {
        return $this->request('POST', $url, $data, $follow);
    }

    public function json(string $url, array $data): array
    {
        $answer = $this->post($url, $data);
        $json = json_decode($answer['body'], true);
        if (!is_array($json)) {
            throw new RuntimeException('Not JSON from ' . $url . ' (' . $answer['status'] . '): ' . substr($answer['body'], 0, 600));
        }

        return $json;
    }
}

function mock(string $path, $data = null, string $method = 'POST'): array
{
    global $MOCK;
    $client = new Client(false);
    $answer = $client->request($method, $MOCK . $path, is_array($data) ? json_encode($data) : $data, false, array('Content-Type: application/json'));

    return json_decode($answer['body'], true) ?: array();
}

function mockState(string $oid): array
{
    global $MOCK;
    $answer = (new Client(false))->get($MOCK . '/mock/state?oid=' . rawurlencode($oid));

    return json_decode($answer['body'], true) ?: array();
}

// ── Admin ────────────────────────────────────────────────────────────────────

class Admin
{
    public $client;
    public $token = '';

    public function __construct(string $username = 'admin', string $password = '')
    {
        global $BASE, $ADMIN_PASSWORD;
        global $OC4;
        $password = $password !== '' ? $password : (string) $ADMIN_PASSWORD;
        $this->client = new Client();
        $page = $this->client->get($BASE . 'admin/index.php');
        $login = $BASE . 'admin/index.php?route=common/login';
        if ($OC4 && preg_match('#id="form-login" action="([^"]+)"#', $page['body'], $form)) {
            $login = html_entity_decode($form[1], ENT_QUOTES, 'UTF-8');
        }
        $answer = $this->client->post($login, array('username' => $username, 'password' => $password));
        if (!preg_match('/user_token=([A-Za-z0-9]+)/', $answer['location'] . $answer['body'], $match)) {
            throw new RuntimeException('Admin login failed: ' . $answer['status'] . ' ' . substr($answer['body'], 0, 300));
        }
        $this->token = $match[1];
    }

    public function url(string $route, array $args = array()): string
    {
        global $BASE;

        return $BASE . 'admin/index.php?' . http_build_query(array('route' => $route, 'user_token' => $this->token) + $args);
    }

    public function get(string $route, array $args = array()): array
    {
        return $this->client->get($this->url($route, $args));
    }

    public function action(int $orderId, string $action, array $extra = array()): array
    {
        return $this->client->json($this->url(cmiRoute('action')), array('order_id' => $orderId, 'cmi_action' => $action) + $extra);
    }

    /** Saves the CMI settings form (values as the merchant types them). */
    public function saveSettings(array $values, bool $deleteData = false): array
    {
        $post = array();
        foreach ($values as $name => $value) {
            $post['payment_cmi_' . $name] = $value;
        }
        if ($deleteData) {
            $post['cmi_delete_data'] = '1';
        }

        global $OC4;

        $answer = $this->client->post($this->url($OC4 ? cmiRoute('save') : cmiRoute()), $post);
        $json = $OC4 ? json_decode($answer['body'], true) : null;
        if (is_array($json)) {
            // The messages as the page shows them.
            $answer['body'] = json_encode($json, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        }

        return $answer;
    }

    /** Extensions > Payments: install or uninstall. */
    public function extension(string $what): array
    {
        global $OC4;
        if ($OC4) {
            return $this->client->get($this->url('extension/payment.' . $what, array('extension' => 'cmi', 'code' => 'cmi')));
        }

        return $this->get('extension/extension/payment/' . $what, array('extension' => 'cmi'));
    }
}

function baseSettings(array $override = array()): array
{
    return $override + array(
        'status' => '1', 'environment' => 'test', 'merchant_id' => '600000001', 'secret' => 'TEST_store_key_2026',
        'gateway' => 'https://cmi.test/fim/est3Dgate', 'kit' => 'complete', 'apigateway' => 'https://cmi.test/fim/api',
        'usernameapi' => 'apiuser', 'passwordapi' => 'apipass', 'modeconfirm' => '1', 'autoredirect' => '1', 'language' => 'auto',
        'prefix' => 'OCT' . getenv('PORT') . '-', 'order_status_id' => '2', 'preauth_status_id' => (string) status('Pre-authorized (CMI)'),
        'void_status_id' => '16', 'refund_status_id' => '11', 'total' => '', 'geo_zone_id' => '0', 'sort_order' => '1',
        'title' => array('1' => ''), 'description' => array('1' => ''), 'rates' => array(),
    );
}

function configure(Admin $admin, array $override = array())
{
    global $OC4;
    $answer = $admin->saveSettings(baseSettings($override));
    if ($OC4) {
        $json = json_decode($answer['body'], true);
        if (!is_array($json) || empty($json['success'])) {
            throw new RuntimeException('Saving the CMI settings failed (' . $answer['status'] . '): ' . substr($answer['body'], 0, 600));
        }

        return;
    }
    if ($answer['status'] !== 302) {
        preg_match_all('/class="text-danger">([^<]+)</', $answer['body'], $m);
        throw new RuntimeException('Saving the CMI settings failed (' . $answer['status'] . '): ' . implode(' | ', $m[1]) . ' ' . (preg_match('/alert-danger[^>]*>(.*?)<button/s', $answer['body'], $w) ? strip_tags($w[1]) : ''));
    }
}

// ── Customer ─────────────────────────────────────────────────────────────────

/** A guest checkout up to "Confirm order": returns the customer's client and the order id. */
function checkout(array $options = array()): array
{
    global $BASE, $OC4;
    if ($OC4) {
        return checkout4($options);
    }
    $client = new Client();
    $client->get($BASE . 'index.php?route=common/home');
    if (!empty($options['currency'])) {
        $client->post($BASE . 'index.php?route=common/currency/currency', array('code' => $options['currency'], 'redirect' => $BASE));
    }
    $client->post($BASE . 'index.php?route=checkout/cart/add', array('product_id' => $options['product'] ?? 40, 'quantity' => $options['quantity'] ?? 1));
    $zone = one("SELECT `zone_id` FROM `" . DB_PREFIX . "zone` WHERE `country_id` = 144 ORDER BY `zone_id` LIMIT 1");
    $guest = $client->json($BASE . 'index.php?route=checkout/guest/save', array(
        'customer_group_id' => 1, 'firstname' => $options['firstname'] ?? 'Saïd', 'lastname' => $options['lastname'] ?? 'El Idrissi',
        'email' => 'said@example.test', 'telephone' => '+212 600-000-000', 'company' => '', 'address_1' => '15 rue Ibn Battouta',
        'address_2' => '', 'city' => 'Casablanca', 'postcode' => '20000', 'country_id' => 144, 'zone_id' => $zone['zone_id'], 'shipping_address' => 1,
    ));
    if (!empty($guest['error'])) {
        throw new RuntimeException('Guest checkout refused: ' . json_encode($guest['error']));
    }
    $client->get($BASE . 'index.php?route=checkout/shipping_method');
    $shipping = $client->json($BASE . 'index.php?route=checkout/shipping_method/save', array('shipping_method' => 'flat.flat', 'comment' => ''));
    if (!empty($shipping['error'])) {
        throw new RuntimeException('Shipping refused: ' . json_encode($shipping['error']));
    }
    $methods = $client->get($BASE . 'index.php?route=checkout/payment_method');
    if (!empty($options['expect_no_cmi'])) {
        return array($client, 0, strpos($methods['body'], 'value="cmi"') !== false);
    }
    $payment = $client->json($BASE . 'index.php?route=checkout/payment_method/save', array('payment_method' => 'cmi', 'agree' => 1, 'comment' => ''));
    if (!empty($payment['error'])) {
        throw new RuntimeException('Payment method refused: ' . json_encode($payment['error']) . ' ' . substr(strip_tags($methods['body']), 0, 300));
    }
    $confirm = $client->get($BASE . 'index.php?route=checkout/confirm');
    $GLOBALS['lastConfirm'] = $confirm['body'];
    $GLOBALS['lastMethods'] = $methods['body'];
    if (empty($options['legacy']) && strpos($confirm['body'], 'cmi/checkout.js') === false) {
        throw new RuntimeException('The confirm step has no CMI button: ' . substr(strip_tags($confirm['body']), 0, 500));
    }
    $row = one("SELECT `order_id` FROM `" . DB_PREFIX . "order` ORDER BY `order_id` DESC LIMIT 1");

    return array($client, (int) $row['order_id'], true);
}

/** The same on OpenCart 4's one-page checkout. */
function checkout4(array $options): array
{
    $client = new Client();
    $client->get(storeUrl('common/home'));
    if (!empty($options['currency'])) {
        $client->post(storeUrl('common/currency.save'), array('code' => $options['currency'], 'redirect' => storeUrl('common/home')));
    }
    $cart = $client->json(storeUrl('checkout/cart.add'), array('product_id' => $options['product'] ?? 40, 'quantity' => $options['quantity'] ?? 1));
    if (!empty($cart['error'])) {
        throw new RuntimeException('Add to cart refused: ' . json_encode($cart['error']));
    }
    $client->get(storeUrl('checkout/checkout'));
    $zone = one("SELECT `zone_id` FROM `" . DB_PREFIX . "zone` WHERE `country_id` = 144 ORDER BY `zone_id` LIMIT 1");
    $address = array('company' => '', 'address_1' => '15 rue Ibn Battouta', 'address_2' => '', 'city' => 'Casablanca', 'postcode' => '20000', 'country_id' => 144, 'zone_id' => $zone['zone_id']);
    $firstname = $options['firstname'] ?? 'Saïd';
    $lastname = $options['lastname'] ?? 'El Idrissi';
    $guest = array('account' => 0, 'customer_group_id' => 1, 'firstname' => $firstname, 'lastname' => $lastname,
        'email' => 'said@example.test', 'telephone' => '+212 600-000-000', 'address_match' => 0, 'agree' => 1);
    foreach ($address as $key => $value) {
        $guest['payment_' . $key] = $value;
        $guest['shipping_' . $key] = $value;
    }
    $guest['shipping_firstname'] = $firstname;
    $guest['shipping_lastname'] = $lastname;
    $saved = $client->json(storeUrl('checkout/register.save'), $guest);
    if (!empty($saved['error'])) {
        throw new RuntimeException('Guest checkout refused: ' . json_encode($saved['error']));
    }
    $quote = $client->json(storeUrl('checkout/shipping_method.quote'), array());
    if (!empty($quote['error'])) {
        throw new RuntimeException('Shipping quote refused: ' . json_encode($quote['error']));
    }
    $shipping = $client->json(storeUrl('checkout/shipping_method.save'), array('shipping_method' => 'flat.flat'));
    if (!empty($shipping['error'])) {
        throw new RuntimeException('Shipping refused: ' . json_encode($shipping['error']));
    }
    $methods = $client->json(storeUrl('checkout/payment_method.getMethods'), array());
    $offered = isset($methods['payment_methods']['cmi']);
    if (!empty($options['expect_no_cmi'])) {
        return array($client, 0, $offered);
    }
    if (!$offered) {
        throw new RuntimeException('CMI not offered: ' . json_encode($methods));
    }
    $payment = $client->json(storeUrl('checkout/payment_method.save'), array('payment_method' => 'cmi.cmi'));
    if (!empty($payment['error'])) {
        throw new RuntimeException('Payment method refused: ' . json_encode($payment['error']));
    }
    $client->post(storeUrl('checkout/payment_method.agree'), array('agree' => 1));
    $confirm = $client->get(storeUrl('checkout/confirm.confirm'));
    $GLOBALS['lastConfirm'] = $confirm['body'];
    $GLOBALS['lastMethods'] = json_encode($methods, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    if (strpos($confirm['body'], 'cmi/catalog/view/javascript/checkout.js') === false) {
        throw new RuntimeException('The confirm step has no CMI button: ' . substr(strip_tags($confirm['body']), 0, 500));
    }
    $row = one("SELECT `order_id` FROM `" . DB_PREFIX . "order` ORDER BY `order_id` DESC LIMIT 1");

    return array($client, (int) $row['order_id'], true);
}

function send(Client $client): array
{
    global $BASE;

    return $client->json(storeUrl(cmiRoute('send')), array());
}

/**
 * The customer on CMI's page: the signed form goes to the mock, then Approve / Decline. Returns
 * the callback answer CMI got, and the form CMI's result page posts back to the shop.
 */
function pay(array $sent, string $outcome, bool $loseCallback = false): array
{
    global $MOCK;
    $client = new Client(false);
    $page = $client->post($MOCK . '/fim/est3Dgate', $sent['fields']);
    if ($page['status'] !== 200) {
        throw new RuntimeException('Mock CMI refused the form: ' . $page['body']);
    }
    $data = array('oid' => $sent['fields']['oid'], 'outcome' => $outcome);
    if ($loseCallback) {
        $data['no_callback'] = '1';
    }
    $result = $client->post($MOCK . '/mock/pay', $data);
    if ($outcome === 'cancel') {
        return array('callback' => '', 'action' => $result['location'], 'fields' => array());
    }
    preg_match('#<p id="callback">Callback answer: <b>(.*?)</b>#', $result['body'], $callback);
    preg_match('#<form id="back" method="post" action="([^"]+)"#', $result['body'], $action);
    preg_match_all('#<input type="hidden" name="([^"]+)" value="([^"]*)">#', $result['body'], $inputs, PREG_SET_ORDER);
    $fields = array();
    foreach ($inputs as $input) {
        $fields[html_entity_decode($input[1], ENT_QUOTES, 'UTF-8')] = html_entity_decode($input[2], ENT_QUOTES, 'UTF-8');
    }

    return array('callback' => html_entity_decode($callback[1] ?? '', ENT_QUOTES), 'action' => html_entity_decode($action[1] ?? '', ENT_QUOTES), 'fields' => $fields);
}

/** The customer's browser posts CMI's result to the shop (no session cookie: cross-site), then follows to the result page with its session. */
function comeBack(Client $customer, array $paid): array
{
    $first = (new Client(false))->post(str_replace('https://', 'http://', $paid['action']), $paid['fields']);
    $next = $first['status'] === 302 ? $first['location'] : bounceTarget($first);
    if ($next === '') {
        return array('status' => $first['status'], 'url' => '', 'body' => $first['body']);
    }

    return $customer->get($next);
}

/** The customer opens an address of the shop (following OpenCart 4's same-site hop, if any). */
function visit(Client $customer, string $url): array
{
    $answer = $customer->get(str_replace('https://', 'http://', $url));
    $next = bounceTarget($answer);

    return $next !== '' ? $customer->get($next) : $answer;
}

/** OpenCart 4: the page of the shop that opens the result page (a same-site navigation, for the session cookie). */
function bounceTarget(array $answer): string
{
    if ($answer['status'] === 200 && preg_match('#<meta http-equiv="refresh" content="0;url=([^"]+)">#', $answer['body'], $match)) {
        return html_entity_decode($match[1], ENT_QUOTES, 'UTF-8');
    }

    return '';
}

/** The extension's own library, as deployed in the shop (to sign like CMI does). */
function loadCmiLibrary()
{
    global $OC4;
    $dir = $OC4 ? '/var/www/html/extension/cmi/system/library/cmi/' : '/var/www/html/system/library/cmi/';
    spl_autoload_register(static function (string $class) use ($dir) {
        if (strpos($class, 'Cmi\\') === 0 && is_file($dir . strtolower(substr($class, 4)) . '.php')) {
            require_once $dir . strtolower(substr($class, 4)) . '.php';
        }
    });
}

/** A payment result for a form sent to CMI, signed with the store key as CMI signs it. */
function signedResult(array $sent, array $override): array
{
    loadCmiLibrary();
    $fields = $sent['fields'];
    unset($fields['hash']);
    $fields = $override + $fields + array('TransId' => 'T' . bin2hex(random_bytes(5)), 'AuthCode' => '123456', 'HostRefNum' => '123456789012', 'ReturnOid' => $sent['fields']['oid'], 'mdStatus' => '1', 'ErrMsg' => '');
    $fields['HASH'] = \Cmi\Protocol::callbackHash($fields, (string) setting('payment_cmi_secret'));

    return $fields;
}

/** The server callback, posted directly (as CMI would). */
function callback(array $fields): array
{
    global $BASE;

    return (new Client(false))->post($BASE . 'index.php?route=' . cmiRoute('callback'), $fields);
}

function cron(): string
{
    global $BASE;
    $key = setting('payment_cmi_cron_key');

    return (new Client(false))->get($BASE . 'index.php?route=' . cmiRoute('cron') . '&key=' . rawurlencode((string) $key))['body'];
}

/** OpenCart caches some tables (currencies on OpenCart 4): after a change made in the database. */
function clearCache()
{
    foreach (glob(DIR_STORAGE . 'cache/cache.*') ?: array() as $file) {
        @unlink($file);
    }
}

function dueNow(int $orderId)
{
    q("UPDATE `" . DB_PREFIX . "cmi_transaction` SET `next_check_at` = 1 WHERE `order_id` = " . $orderId . " AND `next_check_at` > 0");
}

// ── Setup ────────────────────────────────────────────────────────────────────

function setup()
{
    global $scenario;
    $scenario = 'setup';
    echo "== setup\n";
    // MAD at 10 per USD (the demo's default currency), EUR as in the demo.
    if (!one("SELECT `currency_id` FROM `" . DB_PREFIX . "currency` WHERE `code` = 'MAD'")) {
        q("INSERT INTO `" . DB_PREFIX . "currency` SET `title` = 'Dirham', `code` = 'MAD', `symbol_left` = '', `symbol_right` = ' DH', `decimal_place` = '2', `value` = 10.00000000, `status` = 1, `date_modified` = NOW()");
    }
    q("UPDATE `" . DB_PREFIX . "currency` SET `value` = 10.00000000 WHERE `code` = 'MAD'");
    q("UPDATE `" . DB_PREFIX . "currency` SET `value` = 0.92000000, `status` = 1 WHERE `code` = 'EUR'");
    // No automatic rate updates, no e-mails.
    setSetting('config', 'config_currency_auto', '0');
    if ($GLOBALS['OC4']) {
        // OpenCart 4's daily cron job would fetch real rates.
        q("UPDATE `" . DB_PREFIX . "cron` SET `status` = 0 WHERE `code` = 'currency'");
    }
    q("UPDATE `" . DB_PREFIX . "event` SET `status` = 0 WHERE `action` LIKE 'mail/%' OR `action` LIKE 'extension/mail%'");
    q("UPDATE `" . DB_PREFIX . "product` SET `quantity` = 1000, `subtract` = 1 WHERE `product_id` = 40");
    if ($GLOBALS['OC4']) {
        // Registers the extension's events again (new ones included) at the next page that uses it.
        setSetting('payment_cmi', 'payment_cmi_version', '');
    }
    clearCache();

    if ($GLOBALS['OC4'] && !one("SELECT * FROM `" . DB_PREFIX . "extension_install` WHERE `code` = 'cmi'")) {
        // What OpenCart 4's Extension Installer records for an uploaded cmi.ocmod.zip (the bench copies the files).
        $values = array('extension_id' => 0, 'extension_download_id' => 0, 'name' => 'CMI', 'description' => '', 'code' => 'cmi', 'version' => '2.0.0', 'author' => 'CMI', 'link' => 'https://www.cmi.co.ma', 'status' => 1, 'date_added' => date('Y-m-d H:i:s'));
        $columns = array_column(q("SHOW COLUMNS FROM `" . DB_PREFIX . "extension_install`"), 'Field');
        $set = array();
        foreach ($values as $column => $value) {
            if (in_array($column, $columns, true)) {
                $set[] = "`" . $column . "` = '" . addslashes((string) $value) . "'";
            }
        }
        q("INSERT INTO `" . DB_PREFIX . "extension_install` SET " . implode(', ', $set));
    }
    $admin = new Admin();
    if (!one("SELECT `extension_id` FROM `" . DB_PREFIX . "extension` WHERE `type` = 'payment' AND `code` = 'cmi'")) {
        $answer = $admin->extension('install');
        check('extension installed from Extensions > Payments', $answer['status'] === 200 && strpos($answer['body'], '"error"') === false, $answer['status'] . ' ' . substr($answer['body'], 0, 300));
    }
    check('payment record tables created', (bool) q("SHOW TABLES LIKE '" . DB_PREFIX . "cmi_transaction'") && (bool) q("SHOW TABLES LIKE '" . DB_PREFIX . "cmi_transaction_log'"));
    check('"Pre-authorized (CMI)" status created', status('Pre-authorized (CMI)') > 0);
    check('event for the orders list registered', (bool) one("SELECT * FROM `" . DB_PREFIX . "event` WHERE `code` = 'cmi_payment' AND `trigger` = 'admin/view/sale/order_list/after'"));
    if ($GLOBALS['OC4']) {
        check('OpenCart cron job registered', (bool) one("SELECT * FROM `" . DB_PREFIX . "cron` WHERE `code` = 'cmi_payment' AND `status` = 1"));
    }
    configure($admin);
    check('settings saved', setting('payment_cmi_merchant_id') === '600000001' && setting('payment_cmi_kit') === 'complete');
    check('internal keys kept by the save', strlen((string) setting('payment_cmi_internal_key')) === 48 && strlen((string) setting('payment_cmi_cron_key')) === 48);
    mock('/mock/reset', array());

    return $admin;
}

