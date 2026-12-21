<?php
/**
 * CMI payment extension for OpenCart.
 *
 * Admin: the settings, the CMI tab of the order page, the CMI column of the orders list, and the
 * CMI actions (Confirm, Void, Refund, Check CMI) of the Complete Kit.
 *
 * @author  CMI
 * @license GPL-3.0-or-later
 */
class ControllerExtensionPaymentCmi extends Controller
{
    /** Settings kept as they are when the form is saved (not on the form). */
    const HIDDEN_KEYS = array('internal_key', 'cron_key', 'version', 'pending_status_id', 'modecallback');

    /** @var array<string, string> */
    private $error = array();
    /** @var \Cmi\Services|null */
    private $cmi;

    // ── Settings ─────────────────────────────────────────────────────────────

    public function index()
    {
        $this->load->language('extension/payment/cmi');
        $this->document->setTitle($this->language->get('heading_title'));
        $this->load->model('setting/setting');
        $this->load->model('extension/payment/cmi');
        $services = $this->cmi();
        $settings = $services->settings();

        if ($this->request->server['REQUEST_METHOD'] === 'POST' && $this->validate()) {
            $this->model_setting_setting->editSetting('payment_cmi', $this->settingsToSave());
            $this->model_extension_payment_cmi->setDeleteDataSetting(!empty($this->request->post['cmi_delete_data']));
            $this->session->data['success'] = $this->language->get('text_success');
            $this->response->redirect($this->url->link('marketplace/extension', 'user_token=' . $this->session->data['user_token'] . '&type=payment', true));
        }

        $data = array();
        foreach (array('heading_title', 'text_edit', 'text_enabled', 'text_disabled', 'text_all_zones', 'text_none', 'text_yes', 'text_no') as $key) {
            $data[$key] = $this->language->get($key);
        }
        $data['error_warning'] = isset($this->error['warning']) ? $this->error['warning'] : '';
        $data['errors'] = $this->error;
        $data['breadcrumbs'] = array(
            array('text' => $this->language->get('text_home'), 'href' => $this->url->link('common/dashboard', 'user_token=' . $this->session->data['user_token'], true)),
            array('text' => $this->language->get('text_extension'), 'href' => $this->url->link('marketplace/extension', 'user_token=' . $this->session->data['user_token'] . '&type=payment', true)),
            array('text' => $this->language->get('heading_title'), 'href' => $this->url->link('extension/payment/cmi', 'user_token=' . $this->session->data['user_token'], true)),
        );
        $data['action'] = $this->url->link('extension/payment/cmi', 'user_token=' . $this->session->data['user_token'], true);
        $data['cancel'] = $this->url->link('marketplace/extension', 'user_token=' . $this->session->data['user_token'] . '&type=payment', true);

        $posted = $this->request->server['REQUEST_METHOD'] === 'POST';
        $value = function (string $name, $default = '') use ($posted, $settings) {
            $field = 'payment_cmi_' . $name;
            if ($posted && isset($this->request->post[$field])) {
                // OpenCart escapes the request: decode, the template escapes on output.
                return self::decoded($this->request->post[$field]);
            }
            $stored = $settings->raw($name);

            return $stored !== null && $stored !== '' ? $stored : $default;
        };
        foreach (array('status', 'environment', 'merchant_id', 'gateway', 'kit', 'apigateway', 'usernameapi', 'modeconfirm', 'autoredirect', 'language', 'prefix', 'order_status_id', 'preauth_status_id', 'void_status_id', 'refund_status_id', 'total', 'geo_zone_id', 'sort_order') as $name) {
            $data['payment_cmi_' . $name] = $value($name);
        }
        // Stored as OpenCart stores what it receives (HTML-escaped): shown decoded, escaped by the template.
        $data['payment_cmi_title'] = self::decoded((array) $value('title', array()));
        $data['payment_cmi_description'] = self::decoded((array) $value('description', array()));
        $rates = $value('rates', array());
        $data['payment_cmi_rates'] = is_array($rates) ? $rates : array();
        // Secrets are never printed: an empty field keeps the saved value.
        $data['secret_saved'] = $settings->storeKey() !== '';
        $data['api_password_saved'] = $settings->apiPassword() !== '';
        $data['cmi_delete_data'] = $posted ? !empty($this->request->post['cmi_delete_data']) : $this->model_extension_payment_cmi->getDeleteDataSetting();

        $data['platform_urls'] = \Cmi\Settings::PLATFORM_URLS;
        $this->load->model('localisation/language');
        $data['languages'] = $this->model_localisation_language->getLanguages();
        $this->load->model('localisation/order_status');
        $data['order_statuses'] = $this->model_localisation_order_status->getOrderStatuses();
        $this->load->model('localisation/geo_zone');
        $data['geo_zones'] = $this->model_localisation_geo_zone->getGeoZones();
        $data['currencies'] = $this->model_extension_payment_cmi->currencies();

        $catalog = $this->catalogUrl();
        $data['callback_url'] = $catalog . 'index.php?route=extension/payment/cmi/callback';
        $data['cron_url'] = $catalog . 'index.php?route=extension/payment/cmi/cron&key=' . rawurlencode($settings->cronKey());
        $data['cron_command'] = '*/10 * * * * curl -fsS "' . $data['cron_url'] . '" > /dev/null';
        $data['text'] = $this->texts(array(
            'tab_general', 'tab_connection', 'tab_payment', 'tab_statuses', 'tab_currencies', 'tab_advanced',
            'entry_status', 'entry_title', 'entry_environment', 'entry_merchant_id', 'entry_secret', 'entry_gateway',
            'entry_kit', 'entry_apigateway', 'entry_usernameapi', 'entry_passwordapi', 'entry_modeconfirm',
            'entry_autoredirect', 'entry_language', 'entry_prefix', 'entry_order_status', 'entry_preauth_status',
            'entry_void_status', 'entry_refund_status', 'entry_total', 'entry_geo_zone', 'entry_sort_order',
            'entry_delete_data', 'entry_callback_url', 'entry_cron_url', 'help_title', 'help_environment',
            'help_merchant_id', 'help_secret', 'help_gateway', 'help_kit', 'help_api', 'help_modeconfirm',
            'help_autoredirect', 'help_prefix', 'help_order_status', 'help_preauth_status', 'help_void_status',
            'help_refund_status', 'help_total', 'help_delete_data', 'help_callback_url', 'help_cron_url',
            'help_rates', 'help_rates_example', 'column_currency', 'column_rate', 'column_opencart_rate',
            'text_env_test', 'text_env_production', 'text_kit_standard', 'text_kit_complete', 'text_automatic',
            'text_manual', 'text_language_auto', 'text_language_fr', 'text_language_en', 'text_language_ar',
            'text_secret_saved', 'text_show', 'text_no_rate', 'text_currency_disabled', 'text_no_currencies',
            'text_mad_missing', 'text_test_warning', 'button_save', 'button_cancel', 'text_keep_status',
            'entry_description', 'help_description',
        ));
        $data['mad_missing'] = !$this->madExists();
        $data['setup_warnings'] = $this->setupWarnings($settings, $catalog);
        $data['header'] = $this->load->controller('common/header');
        $data['column_left'] = $this->load->controller('common/column_left');
        $data['footer'] = $this->load->controller('common/footer');

        $this->response->setOutput($this->load->view('extension/payment/cmi', $data));
    }

    public function install()
    {
        $this->load->model('user/user_group');
        $this->model_user_user_group->addPermission($this->user->getId(), 'access', 'extension/payment/cmi');
        $this->model_user_user_group->addPermission($this->user->getId(), 'modify', 'extension/payment/cmi');
        $this->load->model('setting/setting');
        // Install (or reinstall): the stored version is set again by the installer.
        $this->config->set('payment_cmi_version', '');
        (new \Cmi\Installer($this->db, DB_PREFIX))->install($this->config);
    }

    public function uninstall()
    {
        // OpenCart has already deleted the "payment_cmi_*" settings at this point.
        $this->load->model('extension/payment/cmi');
        $delete = $this->model_extension_payment_cmi->getDeleteDataSetting();
        (new \Cmi\Installer($this->db, DB_PREFIX))->uninstall($delete, (int) $this->config->get('payment_cmi_preauth_status_id'));
    }

    // ── Order page ───────────────────────────────────────────────────────────

    /** The CMI tab of the order page (OpenCart calls this for orders paid with CMI). */
    public function order()
    {
        if (!$this->user->hasPermission('access', 'extension/payment/cmi')) {
            return '';
        }
        $orderId = isset($this->request->get['order_id']) ? (int) $this->request->get['order_id'] : 0;
        $this->load->language('extension/payment/cmi');

        return $this->load->view('extension/payment/cmi_order', array(
            'panel' => $this->panel($orderId),
            'order_id' => $orderId,
            'script' => $this->scriptTag(),
        ));
    }

    /**
     * A CMI action (AJAX, POST): confirm, void, refund, check, or preauth_info (days since the
     * pre-authorization, asked before confirming).
     */
    public function action()
    {
        $this->load->language('extension/payment/cmi');
        $json = array('success' => false);
        $orderId = isset($this->request->post['order_id']) ? (int) $this->request->post['order_id'] : 0;
        $action = isset($this->request->post['cmi_action']) ? (string) $this->request->post['cmi_action'] : '';
        if ($this->request->server['REQUEST_METHOD'] !== 'POST' || !$this->user->hasPermission('modify', 'extension/payment/cmi')) {
            $json['message'] = $this->language->get('error_permission');

            return $this->json($json);
        }
        $services = $this->cmi();
        $transaction = $this->transactionOf($orderId);
        if (!$transaction) {
            $json['message'] = $this->language->get('error_no_transaction');

            return $this->json($json);
        }
        $manager = $services->manager();
        $this->load->model('extension/payment/cmi');
        $this->model_extension_payment_cmi->lastDirect = false;
        switch ($action) {
            case 'preauth_info':
                $days = \Cmi\PaymentState::canConfirm($transaction->state()) ? $manager->preauthWarningDays($transaction) : 0;
                $json['success'] = true;
                $json['days'] = $days;
                $json['message'] = $days > 0 ? sprintf($this->language->get('text_preauth_warning'), $days) : '';

                return $this->json($json);
            case 'confirm':
                $result = $manager->confirm($transaction);
                break;
            case 'void':
                $result = $manager->void($transaction);
                break;
            case 'refund':
                $raw = isset($this->request->post['amount']) ? trim((string) $this->request->post['amount']) : '';
                $amount = $raw === '' ? null : \Cmi\Amounts::parse($raw);
                if ($raw !== '' && $amount <= 0) {
                    $json['message'] = $this->language->get('msg_refund_invalid');

                    return $this->json($json);
                }
                $reason = isset($this->request->post['reason']) ? trim(html_entity_decode((string) $this->request->post['reason'], ENT_QUOTES, 'UTF-8')) : '';
                $result = $manager->refund($transaction, $amount, substr($reason, 0, 255));
                break;
            case 'check':
                $result = $manager->check($transaction);
                break;
            default:
                $json['message'] = $this->language->get('error_action');

                return $this->json($json);
        }
        $json['success'] = $result->success;
        $json['code'] = $result->code;
        $json['message'] = $this->translate($result->key, $result->params);
        if ($this->model_extension_payment_cmi->lastDirect) {
            $json['warning'] = $this->language->get('warning_direct_status');
        }
        $json['panel'] = $this->panel($orderId);

        return $this->json($json);
    }

    // ── Orders list ──────────────────────────────────────────────────────────

    /**
     * Event admin/view/sale/order_list/after: adds the CMI column (state and actions) to the
     * orders list, and runs the automatic checks that are due.
     */
    public function eventOrderList(&$route, &$data, &$output)
    {
        try {
            if (!$this->user->hasPermission('access', 'extension/payment/cmi') || empty($data['orders'])) {
                return;
            }
            $this->load->language('extension/payment/cmi');
            $services = $this->cmi();
            $settings = $services->settings();
            if ($settings->isApiEnabled()) {
                // A few at most, so the page stays quick; the cron address runs the rest.
                $services->checker()->runDue(3, 8);
            }
            $this->load->model('extension/payment/cmi');
            $orderIds = array_map('intval', array_column($data['orders'], 'order_id'));
            $cmiIds = $this->model_extension_payment_cmi->cmiOrderIds($orderIds);
            if (!$cmiIds) {
                return;
            }
            $transactions = $services->repository()->latestForOrders($cmiIds);
            $rows = array();
            foreach ($cmiIds as $orderId) {
                $rows[$orderId] = $this->rowData($orderId, isset($transactions[$orderId]) ? $transactions[$orderId] : null);
            }
            $config = array(
                'rows' => $rows,
                'actionUrl' => str_replace('&amp;', '&', $this->url->link('extension/payment/cmi/action', 'user_token=' . $this->session->data['user_token'], true)),
                'text' => $this->texts(array(
                    'column_cmi', 'button_confirm', 'button_void', 'button_refund', 'button_check', 'button_close',
                    'text_confirm_confirm', 'text_confirm_void', 'text_confirm_refund', 'text_refund_title', 'entry_refund_amount',
                    'entry_refund_reason', 'help_refund_amount', 'text_working', 'error_request', 'text_remaining',
                )),
            );
            $html = '<script type="text/javascript">window.CMI_LIST = ' . json_encode($config, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) . ';</script>' . $this->scriptTag();
            $position = strripos($output, '</body>');
            $output = $position !== false ? substr($output, 0, $position) . $html . substr($output, $position) : $output . $html;
        } catch (\Throwable $e) {
            (new \Log('cmi.log'))->write('CMI orders list: ' . $e->getMessage() . ' in ' . $e->getFile() . ':' . $e->getLine());
        }
    }

    // ── Helpers ──────────────────────────────────────────────────────────────

    /** The order's latest CMI attempt; orders paid with version 1.x get one on first use. @return \Cmi\Transaction|null */
    private function transactionOf(int $orderId)
    {
        if ($orderId <= 0) {
            return null;
        }
        $services = $this->cmi();
        $transaction = $services->repository()->findByOrder($orderId);
        if ($transaction) {
            return $transaction;
        }
        $order = $services->orders()->getOrder($orderId);

        return $order ? $services->legacy()->forOrder($order) : null;
    }

    /** The CMI panel of an order (HTML). */
    private function panel(int $orderId): string
    {
        $services = $this->cmi();
        $settings = $services->settings();
        $order = $services->orders()->getOrder($orderId);
        $transaction = $order ? $this->transactionOf($orderId) : null;
        $data = array('found' => (bool) $transaction, 'order_id' => $orderId);
        $data['text'] = $this->texts(array(
            'text_no_transaction', 'text_oid', 'text_state', 'text_amount', 'text_refunded', 'text_remaining',
            'text_rate', 'text_card', 'text_transid', 'text_authcode', 'text_cmi_state', 'text_preauth_date',
            'text_kit', 'text_environment', 'text_attempts', 'text_history', 'text_standard_note',
            'text_api_missing', 'column_date', 'column_message', 'button_confirm', 'button_void', 'button_refund',
            'button_check', 'entry_refund_amount', 'entry_refund_reason', 'help_refund_amount',
            'text_confirm_confirm', 'text_confirm_void', 'text_confirm_refund', 'text_working', 'error_request',
            'text_legacy', 'text_capture_check',
        ));
        $data['kit'] = $this->language->get($settings->kit() === \Cmi\Settings::KIT_COMPLETE ? 'text_kit_complete' : 'text_kit_standard');
        $data['environment'] = $this->language->get($settings->isTestMode() ? 'text_env_test' : 'text_env_production');
        $data['api_enabled'] = $settings->isApiEnabled();
        $data['api_missing'] = $settings->kit() === \Cmi\Settings::KIT_COMPLETE && !$settings->isApiEnabled();
        $data['action_url'] = str_replace('&amp;', '&', $this->url->link('extension/payment/cmi/action', 'user_token=' . $this->session->data['user_token'], true));
        $data['can_modify'] = $this->user->hasPermission('modify', 'extension/payment/cmi');
        if (!$transaction) {
            return $this->load->view('extension/payment/cmi_panel', $data);
        }

        $balance = $transaction->balance();
        $last = $transaction->getLastResponse();
        $state = $transaction->state();
        $data['oid'] = $transaction->oid();
        $data['state'] = $this->language->get('state_' . ($state !== '' ? $state : 'none'));
        $data['state_class'] = $this->stateClass($state);
        $data['amount'] = $transaction->hasKnownAmount() ? \Cmi\Protocol::formatAmount($balance['total']) . ' ' . $transaction->get('currency_iso') : '';
        $data['order_amount'] = $transaction->isConverted() ? \Cmi\Protocol::formatAmount((float) $transaction->get('amount_order')) . ' ' . $transaction->get('order_currency') : '';
        $data['rate'] = $transaction->isConverted() && $transaction->hasKnownAmount() ? sprintf('1 %s = %s MAD', $transaction->get('order_currency'), rtrim(rtrim(number_format((float) $transaction->get('rate'), 6, '.', ''), '0'), '.')) : '';
        $data['refunded'] = $balance['refunded'] > 0 ? \Cmi\Protocol::formatAmount($balance['refunded']) . ' ' . $transaction->get('currency_iso') : '';
        $data['remaining'] = $transaction->hasKnownAmount() ? \Cmi\Protocol::formatAmount($balance['remaining']) : '';
        $data['remaining_label'] = $data['remaining'] !== '' ? $data['remaining'] . ' ' . $transaction->get('currency_iso') : '';
        $data['currency'] = (string) $transaction->get('currency_iso');
        $pan = isset($last['MaskedPan']) ? preg_replace('/[^0-9*Xx ]/', '', (string) $last['MaskedPan']) : '';
        $brand = isset($last['EXTRA_CARDBRAND']) ? preg_replace('/[^A-Za-z0-9 _-]/', '', (string) $last['EXTRA_CARDBRAND']) : '';
        $data['card'] = trim($brand . ' ' . $pan);
        $data['transid'] = isset($last['TransId']) ? (string) $last['TransId'] : '';
        $data['authcode'] = isset($last['AuthCode']) ? (string) $last['AuthCode'] : '';
        $data['trans_stat'] = (string) $transaction->get('trans_stat');
        $data['preauth_date'] = $state === \Cmi\PaymentState::PRE_CONFIRMATION_REQUIRED && (int) $transaction->get('preauth_at') > 0 ? date($this->language->get('datetime_format'), (int) $transaction->get('preauth_at')) : '';
        $data['legacy'] = $transaction->isLegacy();
        $data['capture_check'] = $transaction->get('check_kind') === \Cmi\Transaction::CHECK_CAPTURE && (int) $transaction->get('next_check_at') > 0;
        $data['can_confirm'] = $data['api_enabled'] && \Cmi\PaymentState::canConfirm($state);
        $data['can_void'] = $data['can_confirm'];
        $data['can_refund'] = $data['api_enabled'] && \Cmi\PaymentState::canRefund($state) && $transaction->hasKnownAmount() && $balance['remaining'] > 0.001;
        $data['can_check'] = $data['api_enabled'] && $state !== '';

        $attempts = array();
        foreach ($services->repository()->attemptsOf($orderId) as $attempt) {
            $attempts[] = array(
                'oid' => $attempt->oid(),
                'state' => $this->language->get('state_' . ($attempt->state() !== '' ? $attempt->state() : 'none')),
                'date' => $attempt->get('date_added'),
            );
        }
        $data['attempts'] = count($attempts) > 1 ? $attempts : array();
        $data['logs'] = array();
        foreach ($services->repository()->logsOfOrder($orderId) as $log) {
            $data['logs'][] = array(
                'date' => date($this->language->get('datetime_format'), strtotime($log['date_added'])),
                'level' => $log['level'],
                'oid' => $log['oid'],
                // Shown escaped: values come from CMI and from merchants.
                'message' => htmlspecialchars($this->translate($log['message'], $log['params']), ENT_QUOTES, 'UTF-8'),
            );
        }

        return $this->load->view('extension/payment/cmi_panel', $data);
    }

    /** What the orders list shows for an order paid with CMI. */
    private function rowData(int $orderId, $transaction): array
    {
        $settings = $this->cmi()->settings();
        $api = $settings->isApiEnabled();
        if (!$transaction) {
            return array('order_id' => $orderId, 'oid' => (string) $orderId, 'state' => '', 'label' => $this->language->get('text_legacy_short'), 'class' => 'default', 'actions' => $api ? array('check') : array());
        }
        $state = $transaction->state();
        $actions = array();
        if ($api && \Cmi\PaymentState::canConfirm($state)) {
            $actions[] = 'confirm';
            $actions[] = 'void';
        }
        $balance = $transaction->balance();
        if ($api && \Cmi\PaymentState::canRefund($state) && $transaction->hasKnownAmount() && $balance['remaining'] > 0.001) {
            $actions[] = 'refund';
        }
        if ($api && $state !== '') {
            $actions[] = 'check';
        }
        $label = $this->language->get('state_' . ($state !== '' ? $state : 'none'));
        if ($state === \Cmi\PaymentState::CONFIRMED && $balance['refunded'] > 0) {
            $label = $this->language->get('text_partly_refunded');
        }

        return array(
            'order_id' => $orderId,
            'oid' => $transaction->oid(),
            'state' => $state,
            'label' => $label,
            'class' => $this->stateClass($state),
            'total' => $transaction->hasKnownAmount() ? \Cmi\Protocol::formatAmount($balance['total']) : '',
            'refunded' => $balance['refunded'] > 0 ? \Cmi\Protocol::formatAmount($balance['refunded']) : '',
            'remaining' => $transaction->hasKnownAmount() ? \Cmi\Protocol::formatAmount($balance['remaining']) : '',
            'currency' => (string) $transaction->get('currency_iso'),
            'actions' => $actions,
        );
    }

    private function stateClass(string $state): string
    {
        $classes = array(
            \Cmi\PaymentState::CONFIRMED => 'success',
            \Cmi\PaymentState::PRE_CONFIRMATION_REQUIRED => 'warning',
            \Cmi\PaymentState::FAILED => 'danger',
            \Cmi\PaymentState::REFUNDED => 'info',
            \Cmi\PaymentState::VOIDED => 'default',
            \Cmi\PaymentState::CLIENT_CANCELLED => 'default',
            \Cmi\PaymentState::INITIATED => 'primary',
        );

        return isset($classes[$state]) ? $classes[$state] : 'default';
    }

    private function scriptTag(): string
    {
        return '<link href="view/stylesheet/cmi/cmi.css?v=2.0.0" rel="stylesheet" type="text/css" /><script src="view/javascript/cmi/cmi_admin.js?v=2.0.0" type="text/javascript"></script>';
    }

    protected function validate(): bool
    {
        if (!$this->user->hasPermission('modify', 'extension/payment/cmi')) {
            $this->error['warning'] = $this->language->get('error_permission');

            return false;
        }
        $post = $this->request->post;
        $settings = $this->cmi()->settings();
        $text = function (string $name) use ($post): string {
            $field = 'payment_cmi_' . $name;

            return isset($post[$field]) && is_scalar($post[$field]) ? trim(html_entity_decode((string) $post[$field], ENT_QUOTES, 'UTF-8')) : '';
        };

        if ($text('merchant_id') === '') {
            $this->error['merchant_id'] = $this->language->get('error_required');
        }
        $secret = $text('secret') !== '' ? $text('secret') : $settings->storeKey();
        if ($secret === '') {
            $this->error['secret'] = $this->language->get('error_required');
        } elseif (!\Cmi\TransactionGuard::isValidStoreKey($secret)) {
            $this->error['secret'] = $this->language->get('error_secret_sks');
        }
        if ($text('gateway') !== '' && !preg_match('#^https://#i', $text('gateway'))) {
            $this->error['gateway'] = $this->language->get('error_https');
        } elseif ($text('gateway') !== '' && !\Cmi\Settings::isCmiAddress($text('gateway'))) {
            $this->error['gateway'] = $this->language->get('error_cmi_host');
        }
        // Checked whatever the kit: the API password is sent to this address.
        if ($text('apigateway') !== '' && !preg_match('#^https://#i', $text('apigateway'))) {
            $this->error['apigateway'] = $this->language->get('error_https');
        } elseif ($text('apigateway') !== '' && !\Cmi\Settings::isCmiAddress($text('apigateway'))) {
            $this->error['apigateway'] = $this->language->get('error_cmi_host');
        } elseif ($text('apigateway') !== '' && stripos($text('apigateway'), 'est3Dgate') !== false) {
            $this->error['apigateway'] = $this->language->get('error_api_url_gateway');
        }
        if ($text('kit') === \Cmi\Settings::KIT_COMPLETE) {
            if ($text('usernameapi') === '') {
                $this->error['usernameapi'] = $this->language->get('error_required');
            }
            if ($text('passwordapi') === '' && $settings->apiPassword() === '') {
                $this->error['passwordapi'] = $this->language->get('error_required');
            }
        }
        $prefix = $text('prefix');
        if ($prefix !== '' && $prefix !== \Cmi\TransactionGuard::sanitizeOidPrefix($prefix)) {
            $this->error['prefix'] = $this->language->get('error_prefix');
        }
        foreach (array('order_status_id', 'preauth_status_id') as $name) {
            if ((int) $text($name) <= 0) {
                $this->error[$name] = $this->language->get('error_required');
            }
        }
        if ((int) $text('preauth_status_id') > 0 && (int) $text('preauth_status_id') === (int) $text('order_status_id')) {
            $this->error['preauth_status_id'] = $this->language->get('error_same_status');
        }
        $rates = isset($post['payment_cmi_rates']) && is_array($post['payment_cmi_rates']) ? $post['payment_cmi_rates'] : array();
        foreach ($rates as $code => $raw) {
            $raw = trim((string) $raw);
            if ($raw !== '' && \Cmi\Amounts::parse($raw) <= 0) {
                $this->error['rates'] = sprintf($this->language->get('error_rate'), htmlspecialchars((string) $code, ENT_QUOTES, 'UTF-8'));
            }
        }
        if ($this->error && !isset($this->error['warning'])) {
            $this->error['warning'] = $this->language->get('error_form');
        }

        return !$this->error;
    }

    /** Every "payment_cmi_*" value: OpenCart's editSetting() replaces them all. */
    private function settingsToSave(): array
    {
        $post = $this->request->post;
        $settings = $this->cmi()->settings();
        $text = function (string $name) use ($post): string {
            $field = 'payment_cmi_' . $name;

            return isset($post[$field]) && is_scalar($post[$field]) ? trim(html_entity_decode((string) $post[$field], ENT_QUOTES, 'UTF-8')) : '';
        };
        $values = array();
        foreach (self::HIDDEN_KEYS as $name) {
            $stored = $settings->raw($name);
            if ($stored !== null) {
                $values['payment_cmi_' . $name] = $stored;
            }
        }
        foreach (array('status', 'merchant_id', 'gateway', 'apigateway', 'usernameapi', 'total', 'geo_zone_id', 'sort_order', 'order_status_id', 'preauth_status_id', 'void_status_id', 'refund_status_id') as $name) {
            $values['payment_cmi_' . $name] = $text($name);
        }
        $values['payment_cmi_environment'] = $text('environment') === \Cmi\Settings::ENV_PRODUCTION ? \Cmi\Settings::ENV_PRODUCTION : \Cmi\Settings::ENV_TEST;
        $values['payment_cmi_kit'] = $text('kit') === \Cmi\Settings::KIT_COMPLETE ? \Cmi\Settings::KIT_COMPLETE : \Cmi\Settings::KIT_STANDARD;
        $values['payment_cmi_modeconfirm'] = $text('modeconfirm') === '0' ? '0' : '1';
        $values['payment_cmi_autoredirect'] = $text('autoredirect') === '0' ? '0' : '1';
        $values['payment_cmi_language'] = in_array($text('language'), array('fr', 'en', 'ar'), true) ? $text('language') : 'auto';
        $prefix = \Cmi\TransactionGuard::sanitizeOidPrefix($text('prefix'));
        $values['payment_cmi_prefix'] = $prefix !== '' ? $prefix : ($settings->oidPrefix() !== '' ? $settings->oidPrefix() : \Cmi\TransactionGuard::generateOidPrefix());
        // Secrets: an empty field keeps the saved value.
        $values['payment_cmi_secret'] = $text('secret') !== '' ? $text('secret') : $settings->storeKey();
        $values['payment_cmi_passwordapi'] = $text('passwordapi') !== '' ? $text('passwordapi') : $settings->apiPassword();
        $values['payment_cmi_title'] = self::perLanguage($post, 'payment_cmi_title', 128);
        $values['payment_cmi_description'] = self::perLanguage($post, 'payment_cmi_description', 1000);
        $rates = array();
        foreach (isset($post['payment_cmi_rates']) && is_array($post['payment_cmi_rates']) ? $post['payment_cmi_rates'] : array() as $code => $raw) {
            $code = strtoupper(preg_replace('/[^A-Za-z]/', '', (string) $code));
            $rate = \Cmi\Amounts::parse($raw);
            if (strlen($code) === 3 && $rate > 0) {
                $rates[$code] = rtrim(rtrim(number_format($rate, 8, '.', ''), '0'), '.');
            }
        }
        $values['payment_cmi_rates'] = $rates;

        return $values;
    }

    /** @param mixed $value */
    /**
     * A text per language, cut to its length, kept HTML-escaped as OpenCart keeps what it
     * receives (the storefront prints payment titles as they are stored).
     *
     * @return array<int, string>
     */
    private static function perLanguage(array $post, string $field, int $length): array
    {
        $texts = array();
        foreach (isset($post[$field]) && is_array($post[$field]) ? $post[$field] : array() as $languageId => $text) {
            if (!is_scalar($text)) {
                continue;
            }
            $plain = trim(html_entity_decode((string) $text, ENT_QUOTES, 'UTF-8'));
            $texts[(int) $languageId] = htmlspecialchars(function_exists('mb_substr') ? mb_substr($plain, 0, $length, 'UTF-8') : substr($plain, 0, $length), ENT_QUOTES, 'UTF-8');
        }

        return $texts;
    }

    /** @return string[] the settings page's warnings, ready to print (escaped by the template) */
    private function setupWarnings(\Cmi\Settings $settings, string $catalogUrl): array
    {
        $messages = array();
        foreach ($settings->setupWarnings($catalogUrl) as $key => $missing) {
            $labels = array_map(function ($label) {
                return $this->language->get($label);
            }, $missing);
            $last = array_pop($labels);
            $list = $labels ? implode(', ', $labels) . $this->language->get('text_and') . $last : (string) $last;
            $messages[] = $missing ? sprintf($this->language->get($key), $list) : $this->language->get($key);
        }

        return $messages;
    }

    private static function decoded($value)
    {
        if (is_array($value)) {
            return array_map(array(__CLASS__, 'decoded'), $value);
        }

        return is_scalar($value) ? html_entity_decode((string) $value, ENT_QUOTES, 'UTF-8') : '';
    }

    private function madExists(): bool
    {
        $query = $this->db->query("SELECT `currency_id` FROM `" . DB_PREFIX . "currency` WHERE `code` = 'MAD' LIMIT 1");

        return (bool) $query->num_rows;
    }

    private function catalogUrl(): string
    {
        return defined('HTTPS_CATALOG') && HTTPS_CATALOG ? HTTPS_CATALOG : HTTP_CATALOG;
    }

    /** @return array<string, string> */
    private function texts(array $keys): array
    {
        $texts = array();
        foreach ($keys as $key) {
            $texts[$key] = $this->language->get($key);
        }

        return $texts;
    }

    private function translate(string $key, array $params = array()): string
    {
        return strtr((string) $this->language->get($key), $params);
    }

    private function json(array $json)
    {
        $this->response->addHeader('Content-Type: application/json');
        $this->response->addHeader('Cache-Control: no-store');
        $this->response->setOutput(json_encode($json));
    }

    private function cmi(): \Cmi\Services
    {
        if ($this->cmi === null) {
            (new \Cmi\Installer($this->db, DB_PREFIX))->ensure($this->config);
            $this->load->language('extension/payment/cmi');
            $this->load->model('extension/payment/cmi');
            $model = $this->model_extension_payment_cmi;
            $language = $this->language;
            $settings = new \Cmi\Settings($this->config);
            $orders = new \Cmi\CallableOrders(
                static function (int $orderId) use ($model) {
                    return $model->getOrder($orderId);
                },
                static function (int $orderId, int $statusId, string $comment, bool $notify) use ($model, $settings) {
                    return $model->addHistory($orderId, $statusId, $comment, $notify, $settings);
                },
                \Cmi\CallableOrders::paidStatuses($this->config, $settings)
            );
            $logger = new \Log('cmi.log');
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
