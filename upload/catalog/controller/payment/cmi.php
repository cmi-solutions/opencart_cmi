<?php
/**
 * CMI payment extension for OpenCart 4.
 *
 * Storefront: the "Confirm order" step, the customer sent to CMI's payment page, CMI's server
 * callback, the customer's return, the Cancel link of CMI's page, the automatic checks (cron),
 * and the order updates the admin asks for.
 *
 * @author  CMI
 * @license GPL-3.0-or-later
 */
namespace Opencart\Catalog\Controller\Extension\Cmi\Payment;

require_once DIR_EXTENSION . 'cmi/system/library/cmi/autoload.php';

class Cmi extends \Opencart\System\Engine\Controller
{
    const ROUTE = 'extension/cmi/payment/cmi';

    /** @var \Cmi\Services|null */
    private $cmi;

    /** The payment step of the checkout: card logos and the "Confirm order" button. */
    public function index(): string
    {
        $this->texts();
        $settings = $this->cmi()->settings();

        $data['button_confirm'] = $this->language->get('button_confirm');
        $data['text_redirecting'] = $this->language->get('text_redirecting');
        $data['text_secure'] = $this->language->get('text_secure');
        $data['error_generic'] = $this->language->get('error_generic');
        $data['test_mode'] = $settings->isTestMode();
        $data['text_testmode'] = $this->language->get('text_testmode');
        $data['send'] = $this->link(self::ROUTE . '.send');
        // The merchant's text, stored HTML-escaped as OpenCart stores it: escaped again by the template.
        $descriptions = $this->config->get('payment_cmi_description');
        $languageId = (int) $this->config->get('config_language_id');
        $data['description'] = is_array($descriptions) && isset($descriptions[$languageId]) && is_scalar($descriptions[$languageId]) ? trim(html_entity_decode((string) $descriptions[$languageId], ENT_QUOTES, 'UTF-8')) : '';
        $data['logos'] = array();
        foreach (array('visa' => 'Visa', 'mastercard' => 'Mastercard', 'maestro' => 'Maestro', 'cmi' => 'CMI') as $file => $name) {
            $data['logos'][] = array('src' => 'extension/cmi/catalog/view/image/' . $file . '.png', 'alt' => $name);
        }

        return $this->load->view(self::ROUTE, $data);
    }

    /**
     * "Confirm order": records a payment attempt and returns the signed form for CMI's page
     * (JSON; the page posts it to CMI).
     */
    public function send(): void
    {
        $this->texts();
        $json = array();
        $services = $this->cmi();
        $settings = $services->settings();

        if ($this->request->server['REQUEST_METHOD'] !== 'POST' || empty($this->session->data['order_id'])) {
            $json['error'] = $this->language->get('error_session');
            $this->json($json);

            return;
        }
        if (!isset($this->session->data['payment_method']['code']) || $this->session->data['payment_method']['code'] !== 'cmi.cmi') {
            $json['error'] = $this->language->get('error_unavailable');
            $this->json($json);

            return;
        }
        $order = $services->orders()->getOrder((int) $this->session->data['order_id']);
        if (!$order || $order['payment_code'] !== 'cmi' || !$settings->isEnabled() || !$settings->isPaymentConfigured()) {
            $json['error'] = $this->language->get('error_unavailable');
            $this->json($json);

            return;
        }
        if ((int) $order['order_status_id'] !== 0) {
            // Already placed (paid or pre-authorized meanwhile, e.g. in another tab).
            $json['redirect'] = $this->link('checkout/success');
            $this->json($json);

            return;
        }

        $payments = $services->payments();
        if (!$payments->hasValidName($order)) {
            $json['error'] = $this->language->get('error_name');
            $this->json($json);

            return;
        }
        $charge = $payments->charge($order);
        if (!is_array($charge)) {
            $json['error'] = $charge === \Cmi\PaymentRequest::ERROR_RATE
                ? sprintf($this->language->get('error_currency'), $order['currency_code'])
                : $this->language->get('error_unavailable');
            $this->json($json);

            return;
        }

        $transaction = $payments->recordAttempt($order, $charge);
        $services->repository()->log($transaction, \Cmi\Repository::LOG_INFO, 'log_sent', array(
            '%oid%' => $transaction->oid(),
            '%amount%' => \Cmi\Protocol::formatAmount((float) $transaction->get('amount_charged')),
            '%currency%' => (string) $transaction->get('currency_iso'),
            '%order_amount%' => $transaction->isConverted() ? sprintf(' = %s %s', \Cmi\Protocol::formatAmount((float) $transaction->get('amount_order')), $transaction->get('order_currency')) : '',
        ));

        $json['action'] = $settings->gatewayUrl();
        $json['fields'] = $payments->formFields($transaction, $order, (string) $this->config->get('config_language'), array(
            'ok' => $this->link(self::ROUTE . '.back', array(), false),
            'callback' => $this->link(self::ROUTE . '.callback', array(), false),
            'cancel' => $this->link(self::ROUTE . '.cancel', array('oid' => $transaction->oid(), 's' => $settings->sign('cancel|' . $transaction->oid()))),
        ));

        $this->json($json);
    }

    /**
     * Server-to-server callback (callbackUrl): CMI posts the payment result here and reads the
     * answer: ACTION=POSTAUTH captures the payment, APPROVED keeps it pre-authorized.
     */
    public function callback(): void
    {
        if (strtoupper((string) $this->request->server['REQUEST_METHOD']) !== 'POST') {
            $this->answer('Method not allowed', 405);
        }
        if (isset($this->request->server['HTTP_SEC_FETCH_MODE']) && $this->request->server['HTTP_SEC_FETCH_MODE'] === 'navigate') {
            // A customer's browser, not CMI's server.
            $this->back();

            return;
        }
        try {
            $this->texts();
            // The raw fields: OpenCart's copy of the request is HTML-escaped, the signature is not.
            $result = $this->cmi()->callbacks()->handle($_POST, true);
        } catch (\Throwable $e) {
            $this->logger()->write('CMI callback failed: ' . $e->getMessage() . ' in ' . $e->getFile() . ':' . $e->getLine());
            $this->answer('ERROR', 500);

            return;
        }
        $this->answer($result['answer'], $result['valid'] ? 200 : 400);
    }

    /**
     * The customer comes back from CMI (okUrl / failUrl, a signed POST from CMI's site). The
     * POST carries no session cookie (OpenCart 4's session cookie is SameSite=Strict), so it is
     * processed, then a page of the shop itself opens the result page, with the customer's session.
     */
    public function back(): void
    {
        $orderId = 0;
        $outcome = '';
        if (strtoupper((string) $this->request->server['REQUEST_METHOD']) === 'POST') {
            try {
                $this->texts();
                $result = $this->cmi()->callbacks()->handle($_POST, false);
                if ($result['valid']) {
                    $orderId = (int) $result['order_id'];
                    $outcome = $result['approved'] ? 'approved' : 'declined';
                }
            } catch (\Throwable $e) {
                // The result page shows the saved state; CMI's callback updates the order.
                $this->logger()->write('CMI browser return failed: ' . $e->getMessage() . ' in ' . $e->getFile() . ':' . $e->getLine());
                $signed = \Cmi\Protocol::signedValues($_POST);
                $oid = isset($signed['oid']) ? (string) $signed['oid'] : '';
                if (\Cmi\Protocol::isWellFormedOid($oid) && \Cmi\Protocol::isValidCallback($_POST, $this->cmi()->settings()->storeKey())) {
                    $transaction = $this->cmi()->repository()->findByOid($oid);
                    $orderId = $transaction ? $transaction->orderId() : 0;
                }
            }
        }
        $target = $orderId > 0 ? $this->resultLink($orderId, $outcome) : $this->link(self::ROUTE . '.result', array('error' => 1));
        $this->bounce($target);
    }

    /** The customer's result page: the order confirmation when paid or authorized, otherwise why and "Try again". */
    public function result(): void
    {
        $this->texts();
        $services = $this->cmi();
        $orderId = isset($this->request->get['order_id']) ? (int) $this->request->get['order_id'] : 0;
        $signature = isset($this->request->get['s']) ? (string) $this->request->get['s'] : '';
        $transaction = null;
        if ($orderId > 0 && $services->settings()->verify('result|' . $orderId, $signature)) {
            $transaction = $services->repository()->findByOrder($orderId);
        }
        $state = $transaction ? $transaction->state() : '';
        if (in_array($state, array(\Cmi\PaymentState::CONFIRMED, \Cmi\PaymentState::PRE_CONFIRMATION_REQUIRED), true)) {
            $this->response->redirect($this->link('checkout/success'));

            return;
        }

        $outcome = isset($this->request->get['outcome']) ? (string) $this->request->get['outcome'] : '';
        if (!$transaction) {
            $key = 'unreadable';
        } elseif ($state === \Cmi\PaymentState::FAILED) {
            $key = 'declined';
        } elseif ($state === \Cmi\PaymentState::CLIENT_CANCELLED) {
            $key = 'cancelled';
        } elseif (in_array($state, array(\Cmi\PaymentState::VOIDED, \Cmi\PaymentState::REFUNDED), true)) {
            $key = 'closed';
        } elseif ($outcome === 'approved') {
            $key = 'confirming';
        } else {
            $key = 'pending';
        }

        $this->document->setTitle($this->language->get('result_title_' . $key));
        $data['heading_title'] = $this->language->get('result_title_' . $key);
        $data['message'] = $this->language->get('result_text_' . $key);
        $data['text_order'] = $transaction ? sprintf($this->language->get('text_order_reference'), $transaction->orderId()) : '';
        $data['retry'] = in_array($key, array('declined', 'cancelled', 'pending'), true) && $this->cart->hasProducts() ? $this->link('checkout/checkout') : '';
        $data['refresh'] = in_array($key, array('confirming', 'pending'), true) ? $this->resultLink($orderId, $outcome) : '';
        $data['auto_refresh'] = $key === 'confirming';
        $data['button_retry'] = $this->language->get('button_retry');
        $data['button_refresh'] = $this->language->get('button_refresh');
        $data['button_continue'] = $this->language->get('button_continue');
        $data['continue'] = $this->link('common/home');
        $data['contact'] = $this->link('information/contact');
        $data['text_contact'] = $this->language->get('text_contact');

        $data['breadcrumbs'] = array(
            array('text' => $this->language->get('text_home'), 'href' => $this->link('common/home')),
            array('text' => $data['heading_title'], 'href' => ''),
        );
        $data['column_left'] = $this->load->controller('common/column_left');
        $data['column_right'] = $this->load->controller('common/column_right');
        $data['content_top'] = $this->load->controller('common/content_top');
        $data['content_bottom'] = $this->load->controller('common/content_bottom');
        $data['footer'] = $this->load->controller('common/footer');
        $data['header'] = $this->load->controller('common/header');

        $this->response->setOutput($this->load->view(self::ROUTE . '_result', $data));
    }

    /**
     * The customer clicked Cancel on CMI's payment page (shopurl). The attempt is cancelled only
     * when CMI shows no payment for it: this link never undoes a payment.
     */
    public function cancel(): void
    {
        $services = $this->cmi();
        $oid = isset($this->request->get['oid']) ? (string) $this->request->get['oid'] : '';
        $signature = isset($this->request->get['s']) ? (string) $this->request->get['s'] : '';
        if (!\Cmi\Protocol::isWellFormedOid($oid) || !$services->settings()->verify('cancel|' . $oid, $signature)) {
            $this->response->redirect($this->link('checkout/checkout'));

            return;
        }
        $this->texts();
        $repository = $services->repository();
        $transaction = $repository->findByOid($oid);
        if (!$transaction) {
            $this->response->redirect($this->link('checkout/checkout'));

            return;
        }
        if ($repository->acquireLockWaiting($transaction, 5)) {
            try {
                $this->customerCancel($repository->refresh($transaction));
            } catch (\Throwable $e) {
                $this->logger()->write('CMI cancel failed: ' . $e->getMessage() . ' in ' . $e->getFile() . ':' . $e->getLine());
            } finally {
                $repository->releaseLock($transaction);
            }
        }
        // CMI's Cancel link is a cross-site navigation: the shop's own page opens the result.
        $this->bounce($this->resultLink($transaction->orderId(), ''));
    }

    /**
     * Automatic checks (Complete Kit), by address: call it every 5 to 15 minutes from the
     * server's cron (the address with its key is shown in the extension's settings).
     */
    public function cron(): void
    {
        $services = $this->cmi();
        $key = isset($this->request->get['key']) ? (string) $this->request->get['key'] : '';
        if ($services->settings()->cronKey() === '' || !hash_equals($services->settings()->cronKey(), $key)) {
            $this->answer('Forbidden', 403);
        }
        try {
            $checked = $this->runChecks(50, 50);
        } catch (\Throwable $e) {
            $this->logger()->write('CMI automatic checks failed: ' . $e->getMessage() . ' in ' . $e->getFile() . ':' . $e->getLine());
            $this->answer('ERROR', 500);

            return;
        }
        $this->answer('OK ' . $checked);
    }

    /** Automatic checks run by OpenCart's own cron (System > Maintenance > Cron Jobs). */
    public function scheduled(int $cron_id = 0, string $code = '', string $cycle = '', string $date_added = '', string $date_modified = ''): void
    {
        try {
            $this->runChecks(50, 50);
        } catch (\Throwable $e) {
            $this->logger()->write('CMI automatic checks failed: ' . $e->getMessage() . ' in ' . $e->getFile() . ':' . $e->getLine());
        }
    }

    /**
     * An order status change asked by the admin (CMI actions), made here with OpenCart's own
     * order history, so stock, coupons and e-mails follow. Signed with the extension's secret.
     */
    public function history(): void
    {
        $settings = $this->cmi()->settings();
        $post = $this->request->post;
        $orderId = isset($post['order_id']) ? (int) $post['order_id'] : 0;
        $statusId = isset($post['order_status_id']) ? (int) $post['order_status_id'] : 0;
        $notify = !empty($post['notify']) ? 1 : 0;
        $time = isset($post['time']) ? (int) $post['time'] : 0;
        // OpenCart escapes request values: the admin signed the comment as it sent it.
        $comment = isset($_POST['comment']) && is_string($_POST['comment']) ? $_POST['comment'] : '';
        $signature = isset($post['signature']) ? (string) $post['signature'] : '';
        $message = 'history|' . $orderId . '|' . $statusId . '|' . $notify . '|' . $time . '|' . hash('sha256', $comment);
        if (strtoupper((string) $this->request->server['REQUEST_METHOD']) !== 'POST' || $orderId <= 0 || $statusId <= 0
            || abs(time() - $time) > 300 || !$settings->verify($message, $signature)) {
            $this->answer('Forbidden', 403);
        }
        // Each signed request is used once (it stays valid 5 minutes).
        $used = 'cmi_history_' . substr($signature, 0, 64);
        if ($this->cache->get($used)) {
            $this->answer('Forbidden', 403);
        }
        $this->cache->set($used, 1, 900);
        $order = $this->cmi()->orders()->getOrder($orderId);
        if (!$order || $order['payment_code'] !== 'cmi') {
            $this->answer('Not found', 404);
        }
        $this->load->model('checkout/order');
        // Stored escaped, like any comment typed in OpenCart.
        $this->model_checkout_order->addHistory($orderId, $statusId, htmlspecialchars($comment, ENT_COMPAT, 'UTF-8'), (bool) $notify);
        $this->answer('OK');
    }

    private function runChecks(int $limit, int $seconds): int
    {
        $this->texts();

        return $this->cmi()->checker()->runDue($limit, $seconds);
    }

    private function customerCancel(\Cmi\Transaction $transaction): void
    {
        $services = $this->cmi();
        $repository = $services->repository();
        $order = $services->orders()->getOrder($transaction->orderId());
        if (!\Cmi\PaymentState::isAwaitingPayment($transaction->state()) || !$order || (int) $order['order_status_id'] !== 0) {
            $check = $transaction->state();
            $allowed = false;
        } else {
            $check = '';
            if ($services->settings()->isApiEnabled()) {
                $result = $services->manager()->sync($transaction);
                $check = (string) $result['status'];
                // The check may have updated the payment.
                $transaction = $repository->refresh($transaction);
            }
            $allowed = \Cmi\PaymentState::customerCancelAllowed($check) && \Cmi\PaymentState::isAwaitingPayment($transaction->state());
        }
        if (!$allowed) {
            $repository->log($transaction, \Cmi\Repository::LOG_WARNING, 'log_customer_cancel_refused', array('%status%' => $check !== '' ? $check : 'unknown'));

            return;
        }
        $transaction->set('payment_state', \Cmi\PaymentState::CLIENT_CANCELLED);
        $transaction->set('next_check_at', 0);
        $transaction->set('check_kind', '');
        $repository->save($transaction);
        // The order stays unplaced (a "missing order"): the customer's cart is kept.
        $repository->log($transaction, \Cmi\Repository::LOG_INFO, 'log_customer_cancelled');
    }

    /**
     * A page of the shop that opens $url. A navigation started by the shop's own page is
     * same-site, so the browser sends the customer's session cookie (SameSite=Strict).
     */
    private function bounce(string $url): void
    {
        $this->texts();
        $safe = htmlspecialchars($url, ENT_QUOTES, 'UTF-8');
        $this->response->addHeader('Content-Type: text/html; charset=utf-8');
        $this->response->addHeader('Cache-Control: no-store');
        $this->response->addHeader('Referrer-Policy: same-origin');
        $this->response->setOutput('<!DOCTYPE html><html><head><meta charset="utf-8"><meta name="robots" content="noindex"><meta http-equiv="refresh" content="0;url=' . $safe . '"><title>' . htmlspecialchars((string) $this->language->get('text_redirecting'), ENT_QUOTES, 'UTF-8') . '</title></head>'
            . '<body><p><a href="' . $safe . '">' . htmlspecialchars((string) $this->language->get('button_continue'), ENT_QUOTES, 'UTF-8') . '</a></p>'
            . '<script>window.location.replace(' . json_encode($url, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_SLASHES) . ');</script></body></html>');
    }

    private function resultLink(int $orderId, string $outcome): string
    {
        $args = array('order_id' => $orderId, 's' => $this->cmi()->settings()->sign('result|' . $orderId));
        if ($outcome !== '') {
            $args['outcome'] = $outcome;
        }

        return $this->link(self::ROUTE . '.result', $args);
    }

    /** An absolute address of the shop with plain "&", in the customer's language (unless $withLanguage is false). */
    private function link(string $route, array $args = array(), bool $withLanguage = true): string
    {
        if ($withLanguage) {
            $args = array('language' => (string) $this->config->get('config_language')) + $args;
        }

        return str_replace('&amp;', '&', $this->url->link($route, $args ? http_build_query($args) : '', true));
    }

    /** The extension's texts: English first, then the shop's language (OpenCart 4 has no fallback). */
    private function texts(): void
    {
        $this->load->language(self::ROUTE, '', 'en-gb');
        $this->load->language(self::ROUTE);
    }

    private function json(array $json): void
    {
        $this->response->addHeader('Content-Type: application/json');
        $this->response->addHeader('Cache-Control: no-store');
        $this->response->setOutput(json_encode($json));
    }

    /** Send a plain-text answer and stop, with nothing else in the response. */
    private function answer(string $text, int $status = 200): void
    {
        while (ob_get_level() > 0 && @ob_end_clean()) {
            continue;
        }
        http_response_code($status);
        header('Content-Type: text/plain; charset=utf-8');
        header('Cache-Control: no-store');
        echo $text;
        exit;
    }

    private function logger(): \Opencart\System\Library\Log
    {
        return new \Opencart\System\Library\Log('cmi.log');
    }

    /**
     * Event catalog/model/account/customer.deleteCustomer/before (OpenCart's GDPR deletion):
     * removes the card data (last digits, brand) of the customer's CMI payments. The payments
     * themselves stay, for the shop's accounting, like the orders OpenCart keeps.
     */
    public function eventGdprDelete(string &$route, array &$args): void
    {
        $customerId = isset($args[0]) ? (int) $args[0] : 0;
        if ($customerId <= 0) {
            return;
        }
        try {
            $this->load->model('account/customer');
            $customer = $this->model_account_customer->getCustomer($customerId);
            (new \Cmi\GdprData($this->db, DB_PREFIX))->anonymize($customerId, !empty($customer['email']) ? (string) $customer['email'] : '');
        } catch (\Throwable $e) {
            $this->log->write('CMI: GDPR deletion: ' . $e->getMessage());
        }
    }

    /** OpenCart 4 orders keep the payment method as an array: the library reads "payment_code". */
    public static function normalizeOrder($order)
    {
        if (!is_array($order) || !$order) {
            return $order;
        }
        $method = isset($order['payment_method']) ? $order['payment_method'] : array();
        if (is_string($method)) {
            $decoded = json_decode($method, true);
            $method = is_array($decoded) ? $decoded : array();
        }
        $code = is_array($method) && isset($method['code']) ? (string) $method['code'] : '';
        $order['payment_code'] = $code !== '' ? (string) strtok($code, '.') : '';
        // The payment address is optional in OpenCart 4: CMI then gets the customer's name.
        if (trim((isset($order['payment_firstname']) ? $order['payment_firstname'] : '') . (isset($order['payment_lastname']) ? $order['payment_lastname'] : '')) === '') {
            $order['payment_firstname'] = isset($order['firstname']) ? $order['firstname'] : '';
            $order['payment_lastname'] = isset($order['lastname']) ? $order['lastname'] : '';
        }
        foreach (array('payment_company', 'payment_address_1', 'payment_address_2', 'payment_city', 'payment_zone', 'payment_iso_code_2', 'payment_postcode', 'telephone', 'email') as $field) {
            if (!isset($order[$field])) {
                $order[$field] = '';
            }
        }

        return $order;
    }

    private function cmi(): \Cmi\Services
    {
        if ($this->cmi === null) {
            (new \Cmi\Installer($this->db, DB_PREFIX, \Cmi\Platform::EVENTS))->ensure($this->config);
            $this->texts();
            $this->load->model('checkout/order');
            $model = $this->model_checkout_order;
            $language = $this->language;
            $settings = new \Cmi\Settings($this->config);
            $orders = new \Cmi\CallableOrders(
                static function (int $orderId) use ($model) {
                    return self::normalizeOrder($model->getOrder($orderId));
                },
                static function (int $orderId, int $statusId, string $comment, bool $notify) use ($model) {
                    // Stored escaped, like any comment typed in OpenCart.
                    $model->addHistory($orderId, $statusId, htmlspecialchars($comment, ENT_COMPAT, 'UTF-8'), $notify);

                    return true;
                },
                \Cmi\CallableOrders::paidStatuses($this->config, $settings)
            );
            $logger = $this->logger();
            $this->cmi = new \Cmi\Services(
                $this->db,
                DB_PREFIX,
                $this->config,
                $orders,
                static function (string $key, array $params = array()) use ($language) {
                    return strtr((string) $language->get($key), $params);
                },
                static function (string $message) use ($logger) {
                    $logger->write($message);
                }
            );
        }

        return $this->cmi;
    }
}
