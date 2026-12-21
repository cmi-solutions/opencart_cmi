<?php
/**
 * CMI payment extension for OpenCart.
 *
 * Storefront: the "Confirm order" step, the customer sent to CMI's payment page, CMI's server
 * callback, the customer's return, the Cancel link of CMI's page, the automatic checks (cron),
 * and the order updates the admin asks for.
 *
 * @author  CMI
 * @license GPL-3.0-or-later
 */
class ControllerExtensionPaymentCmi extends Controller
{
    /** @var \Cmi\Services|null */
    private $cmi;

    /** The payment step of the checkout: card logos and the "Confirm order" button. */
    public function index()
    {
        $this->load->language('extension/payment/cmi');
        $settings = $this->cmi()->settings();

        $data['button_confirm'] = $this->language->get('button_confirm');
        $data['text_redirecting'] = $this->language->get('text_redirecting');
        $data['text_secure'] = $this->language->get('text_secure');
        $data['error_generic'] = $this->language->get('error_generic');
        $data['test_mode'] = $settings->isTestMode();
        $data['text_testmode'] = $this->language->get('text_testmode');
        $data['send'] = $this->link('extension/payment/cmi/send');
        // The merchant's text, stored HTML-escaped as OpenCart stores it: escaped again by the template.
        $descriptions = $this->config->get('payment_cmi_description');
        $languageId = (int) $this->config->get('config_language_id');
        $data['description'] = is_array($descriptions) && isset($descriptions[$languageId]) && is_scalar($descriptions[$languageId]) ? trim(html_entity_decode((string) $descriptions[$languageId], ENT_QUOTES, 'UTF-8')) : '';
        $data['logos'] = array();
        foreach (array('visa' => 'Visa', 'mastercard' => 'Mastercard', 'maestro' => 'Maestro', 'cmi' => 'CMI') as $file => $name) {
            $data['logos'][] = array('src' => 'catalog/view/theme/default/image/cmi/' . $file . '.png', 'alt' => $name);
        }

        return $this->load->view('extension/payment/cmi', $data);
    }

    /**
     * "Confirm order": records a payment attempt and returns the signed form for CMI's page
     * (JSON; the page posts it to CMI).
     */
    public function send()
    {
        $this->load->language('extension/payment/cmi');
        $json = array();
        $services = $this->cmi();
        $settings = $services->settings();

        if ($this->request->server['REQUEST_METHOD'] !== 'POST' || empty($this->session->data['order_id'])) {
            $json['error'] = $this->language->get('error_session');

            return $this->json($json);
        }
        $this->load->model('checkout/order');
        $order = $this->model_checkout_order->getOrder((int) $this->session->data['order_id']);
        if (!$order || $order['payment_code'] !== 'cmi' || !$settings->isEnabled() || !$settings->isPaymentConfigured()) {
            $json['error'] = $this->language->get('error_unavailable');

            return $this->json($json);
        }
        if ((int) $order['order_status_id'] !== 0) {
            // Already placed (paid or pre-authorized meanwhile, e.g. in another tab).
            $json['redirect'] = $this->link('checkout/success');

            return $this->json($json);
        }

        $payments = $services->payments();
        if (!$payments->hasValidName($order)) {
            $json['error'] = $this->language->get('error_name');

            return $this->json($json);
        }
        $charge = $payments->charge($order);
        if (!is_array($charge)) {
            $json['error'] = $charge === \Cmi\PaymentRequest::ERROR_RATE
                ? sprintf($this->language->get('error_currency'), $order['currency_code'])
                : $this->language->get('error_unavailable');

            return $this->json($json);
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
            'ok' => $this->link('extension/payment/cmi/back'),
            'callback' => $this->link('extension/payment/cmi/callback'),
            'cancel' => $this->link('extension/payment/cmi/cancel', array('oid' => $transaction->oid(), 's' => $settings->sign('cancel|' . $transaction->oid()))),
        ));

        return $this->json($json);
    }

    /**
     * Server-to-server callback (callbackUrl): CMI posts the payment result here and reads the
     * answer: ACTION=POSTAUTH captures the payment, APPROVED keeps it pre-authorized.
     */
    public function callback()
    {
        if (strtoupper((string) $this->request->server['REQUEST_METHOD']) !== 'POST') {
            $this->answer('Method not allowed', 405);
        }
        if (isset($this->request->server['HTTP_SEC_FETCH_MODE']) && $this->request->server['HTTP_SEC_FETCH_MODE'] === 'navigate') {
            // A customer's browser, not CMI's server: version 1.x sent customers back to this
            // address. Their return is handled as one (it is signed the same way).
            $this->back();

            return;
        }
        try {
            $this->load->language('extension/payment/cmi');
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
     * POST carries no session cookie, so it is processed and redirected; the result page is shown
     * on the following GET, with the customer's session.
     */
    public function back()
    {
        $orderId = 0;
        $outcome = '';
        if (strtoupper((string) $this->request->server['REQUEST_METHOD']) === 'POST') {
            try {
                $this->load->language('extension/payment/cmi');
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
                // Only a result signed by CMI may lead to the order's result page.
                if (\Cmi\Protocol::isWellFormedOid($oid) && \Cmi\Protocol::isValidCallback($_POST, $this->cmi()->settings()->storeKey())) {
                    $transaction = $this->cmi()->repository()->findByOid($oid);
                    $orderId = $transaction ? $transaction->orderId() : 0;
                }
            }
        }
        if ($orderId <= 0) {
            $this->response->redirect($this->link('extension/payment/cmi/result', array('error' => 1)));
        }
        $this->response->redirect($this->resultLink($orderId, $outcome));
    }

    /** The customer's result page: the order confirmation when paid or authorized, otherwise why and "Try again". */
    public function result()
    {
        $this->load->language('extension/payment/cmi');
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
        $data['order_id'] = $transaction ? $transaction->orderId() : 0;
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

        $this->response->setOutput($this->load->view('extension/payment/cmi_result', $data));
    }

    /**
     * The customer clicked Cancel on CMI's payment page (shopurl). The attempt is cancelled only
     * when CMI shows no payment for it: this link never undoes a payment.
     */
    public function cancel()
    {
        $services = $this->cmi();
        $oid = isset($this->request->get['oid']) ? (string) $this->request->get['oid'] : '';
        $signature = isset($this->request->get['s']) ? (string) $this->request->get['s'] : '';
        if (!\Cmi\Protocol::isWellFormedOid($oid) || !$services->settings()->verify('cancel|' . $oid, $signature)) {
            $this->response->redirect($this->link('checkout/checkout'));
        }
        $this->load->language('extension/payment/cmi');
        $repository = $services->repository();
        $transaction = $repository->findByOid($oid);
        if (!$transaction) {
            $this->response->redirect($this->link('checkout/checkout'));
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
        $this->response->redirect($this->resultLink($transaction->orderId(), ''));
    }

    /**
     * Automatic checks (Complete Kit). Call this address every 5 to 15 minutes from the server's
     * cron (the address with its key is shown in the extension's settings).
     */
    public function cron()
    {
        $services = $this->cmi();
        $key = isset($this->request->get['key']) ? (string) $this->request->get['key'] : '';
        if ($services->settings()->cronKey() === '' || !hash_equals($services->settings()->cronKey(), $key)) {
            $this->answer('Forbidden', 403);
        }
        $this->load->language('extension/payment/cmi');
        try {
            $checked = $services->checker()->runDue(50, 50);
        } catch (\Throwable $e) {
            $this->logger()->write('CMI automatic checks failed: ' . $e->getMessage() . ' in ' . $e->getFile() . ':' . $e->getLine());
            $this->answer('ERROR', 500);

            return;
        }
        $this->answer('OK ' . $checked);
    }

    /**
     * An order status change asked by the admin (CMI actions), made here with OpenCart's own
     * order history, so stock, coupons and e-mails follow. Signed with the extension's secret.
     */
    public function history()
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
        $this->load->model('checkout/order');
        $order = $this->model_checkout_order->getOrder($orderId);
        if (!$order || $order['payment_code'] !== 'cmi') {
            $this->answer('Not found', 404);
        }
        // Stored escaped, like any comment typed in OpenCart.
        $this->model_checkout_order->addOrderHistory($orderId, $statusId, htmlspecialchars($comment, ENT_COMPAT, 'UTF-8'), (bool) $notify);
        $this->answer('OK');
    }

    private function customerCancel(\Cmi\Transaction $transaction)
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

    private function resultLink(int $orderId, string $outcome): string
    {
        $args = array('order_id' => $orderId, 's' => $this->cmi()->settings()->sign('result|' . $orderId));
        if ($outcome !== '') {
            $args['outcome'] = $outcome;
        }

        return $this->link('extension/payment/cmi/result', $args);
    }

    /** An absolute https address of the shop, with plain "&" (OpenCart's links use "&amp;"). */
    private function link(string $route, array $args = array()): string
    {
        return str_replace('&amp;', '&', $this->url->link($route, $args ? http_build_query($args) : '', true));
    }

    private function json(array $json)
    {
        $this->response->addHeader('Content-Type: application/json');
        $this->response->addHeader('Cache-Control: no-store');
        $this->response->setOutput(json_encode($json));
    }

    /** Send a plain-text answer and stop, with nothing else in the response. */
    private function answer(string $text, int $status = 200)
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

    private function logger(): \Log
    {
        return new \Log('cmi.log');
    }

    private function cmi(): \Cmi\Services
    {
        if ($this->cmi === null) {
            (new \Cmi\Installer($this->db, DB_PREFIX))->ensure($this->config);
            $this->load->language('extension/payment/cmi');
            $this->load->model('checkout/order');
            $model = $this->model_checkout_order;
            $language = $this->language;
            $settings = new \Cmi\Settings($this->config);
            $orders = new \Cmi\CallableOrders(
                static function (int $orderId) use ($model) {
                    return $model->getOrder($orderId);
                },
                static function (int $orderId, int $statusId, string $comment, bool $notify) use ($model) {
                    // Stored escaped, like any comment typed in OpenCart.
                    $model->addOrderHistory($orderId, $statusId, htmlspecialchars($comment, ENT_COMPAT, 'UTF-8'), $notify);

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
