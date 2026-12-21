<?php
/**
 * CMI payment extension for OpenCart 4.
 *
 * Admin: the settings, the CMI tab of the order page, the CMI column of the orders list, and the
 * CMI actions (Confirm, Void, Refund, Check CMI) of the Complete Kit.
 *
 * @author  CMI
 * @license GPL-3.0-or-later
 */
namespace Opencart\Admin\Controller\Extension\Cmi\Payment;

require_once DIR_EXTENSION . 'cmi/system/library/cmi/autoload.php';

class Cmi extends \Opencart\System\Engine\Controller
{
    const ROUTE = 'extension/cmi/payment/cmi';

    /** Settings kept as they are when the form is saved (not on the form). */
    const HIDDEN_KEYS = array('internal_key', 'cron_key', 'version', 'pending_status_id', 'modecallback');

    /** @var \Cmi\Services|null */
    private $cmi;

    // ── Settings ─────────────────────────────────────────────────────────────

    public function index(): void
    {
        $this->texts();
        $this->document->setTitle($this->language->get('heading_title'));
        $this->load->model(self::ROUTE);
        $services = $this->cmi();
        $settings = $services->settings();
        $token = 'user_token=' . $this->session->data['user_token'];

        $data = array();
        foreach (array('heading_title', 'text_edit', 'text_all_zones', 'text_yes', 'text_no') as $key) {
            $data[$key] = $this->language->get($key);
        }
        $data['breadcrumbs'] = array(
            array('text' => $this->language->get('text_home'), 'href' => $this->url->link('common/dashboard', $token)),
            array('text' => $this->language->get('text_extension'), 'href' => $this->url->link('marketplace/extension', $token . '&type=payment')),
            array('text' => $this->language->get('heading_title'), 'href' => $this->url->link(self::ROUTE, $token)),
        );
        $data['save'] = $this->url->link(self::ROUTE . '.save', $token);
        $data['back'] = $this->url->link('marketplace/extension', $token . '&type=payment');

        foreach (array('status', 'environment', 'merchant_id', 'gateway', 'kit', 'apigateway', 'usernameapi', 'modeconfirm', 'autoredirect', 'language', 'prefix', 'order_status_id', 'preauth_status_id', 'void_status_id', 'refund_status_id', 'total', 'geo_zone_id', 'sort_order') as $name) {
            $stored = $settings->raw($name);
            $data['payment_cmi_' . $name] = $stored !== null ? $stored : '';
        }
        // Stored HTML-escaped, as OpenCart stores what it receives: shown decoded, escaped by the template.
        foreach (array('title', 'description') as $name) {
            $texts = $settings->raw($name);
            $data['payment_cmi_' . $name] = array_map(static function ($text) {
                return is_scalar($text) ? html_entity_decode((string) $text, ENT_QUOTES, 'UTF-8') : '';
            }, is_array($texts) ? $texts : array());
        }
        $rates = $settings->raw('rates');
        $data['payment_cmi_rates'] = is_array($rates) ? $rates : array();
        // Secrets are never printed: an empty field keeps the saved value.
        $data['secret_saved'] = $settings->storeKey() !== '';
        $data['api_password_saved'] = $settings->apiPassword() !== '';
        $data['cmi_delete_data'] = $this->model_extension_cmi_payment_cmi->getDeleteDataSetting();

        $data['platform_urls'] = \Cmi\Settings::PLATFORM_URLS;
        $this->load->model('localisation/language');
        $data['languages'] = $this->model_localisation_language->getLanguages();
        $this->load->model('localisation/order_status');
        $data['order_statuses'] = $this->model_localisation_order_status->getOrderStatuses();
        $this->load->model('localisation/geo_zone');
        $data['geo_zones'] = $this->model_localisation_geo_zone->getGeoZones();
        $data['currencies'] = $this->model_extension_cmi_payment_cmi->currencies();

        $catalog = HTTP_CATALOG;
        $data['callback_url'] = $catalog . 'index.php?route=' . self::ROUTE . '.callback';
        $data['cron_url'] = $catalog . 'index.php?route=' . self::ROUTE . '.cron&key=' . rawurlencode($settings->cronKey());
        $data['cron_command'] = '*/10 * * * * curl -fsS "' . $data['cron_url'] . '" > /dev/null';
        $data['text'] = $this->textsOf(array(
            'tab_general', 'tab_connection', 'tab_payment', 'tab_statuses', 'tab_currencies', 'tab_advanced',
            'entry_status', 'entry_title', 'entry_environment', 'entry_merchant_id', 'entry_secret', 'entry_gateway',
            'entry_kit', 'entry_apigateway', 'entry_usernameapi', 'entry_passwordapi', 'entry_modeconfirm',
            'entry_autoredirect', 'entry_language', 'entry_prefix', 'entry_order_status', 'entry_preauth_status',
            'entry_void_status', 'entry_refund_status', 'entry_total', 'entry_geo_zone', 'entry_sort_order',
            'entry_delete_data', 'entry_callback_url', 'entry_cron_url', 'help_title', 'help_environment',
            'help_merchant_id', 'help_secret', 'help_gateway', 'help_kit', 'help_api', 'help_modeconfirm',
            'help_autoredirect', 'help_prefix', 'help_order_status', 'help_preauth_status', 'help_void_status',
            'help_refund_status', 'help_total', 'help_delete_data', 'help_callback_url', 'help_cron_url_oc4',
            'help_rates', 'help_rates_example', 'column_currency', 'column_rate', 'column_opencart_rate',
            'text_env_test', 'text_env_production', 'text_kit_standard', 'text_kit_complete', 'text_automatic',
            'text_manual', 'text_language_auto', 'text_language_fr', 'text_language_en', 'text_language_ar',
            'text_secret_saved', 'text_no_rate', 'text_currency_disabled', 'text_no_currencies',
            'text_mad_missing', 'text_test_warning', 'button_save', 'button_back', 'text_keep_status',
            'entry_description', 'help_description',
        ));
        $data['mad_missing'] = !$this->madExists();
        $data['setup_warnings'] = $this->setupWarnings($settings, $catalog);
        $data['header'] = $this->load->controller('common/header');
        $data['column_left'] = $this->load->controller('common/column_left');
        $data['footer'] = $this->load->controller('common/footer');

        $this->response->setOutput($this->load->view(self::ROUTE, $data));
    }

    /** Saves the settings (AJAX, the form's data-oc-toggle="ajax"). */
    public function save(): void
    {
        $this->texts();
        $json = array();
        $errors = $this->validate();
        if ($errors) {
            $json['error'] = $errors;
        } else {
            $this->load->model('setting/setting');
            $this->load->model(self::ROUTE);
            $this->model_setting_setting->editSetting('payment_cmi', $this->settingsToSave());
            $this->model_extension_cmi_payment_cmi->setDeleteDataSetting(!empty($this->request->post['cmi_delete_data']));
            $json['success'] = $this->language->get('text_success');
        }
        $this->json($json);
    }

    public function install(): void
    {
        // OpenCart has added the permissions. Install (or reinstall): the installer sets the version again.
        $this->config->set('payment_cmi_version', '');
        (new \Cmi\Installer($this->db, DB_PREFIX, \Cmi\Platform::EVENTS))->install($this->config);
        $this->load->model('setting/cron');
        $this->model_setting_cron->deleteCronByCode(\Cmi\Platform::CRON_CODE);
        $this->model_setting_cron->addCron(\Cmi\Platform::CRON_CODE, 'CMI payment: checks payments awaiting a result at CMI (Complete Kit).', 'hour', \Cmi\Platform::CRON_ACTION, true);
    }

    public function uninstall(): void
    {
        // OpenCart has already deleted the "payment_cmi_*" settings at this point.
        $this->load->model(self::ROUTE);
        $delete = $this->model_extension_cmi_payment_cmi->getDeleteDataSetting();
        (new \Cmi\Installer($this->db, DB_PREFIX, \Cmi\Platform::EVENTS))->uninstall($delete, (int) $this->config->get('payment_cmi_preauth_status_id'));
        $this->load->model('setting/cron');
        $this->model_setting_cron->deleteCronByCode(\Cmi\Platform::CRON_CODE);
    }

    // ── Order page ───────────────────────────────────────────────────────────

    /** The CMI tab of the order page (OpenCart calls this for orders paid with CMI). */
    public function order(): string
    {
        if (!$this->user->hasPermission('access', self::ROUTE)) {
            return '';
        }
        $orderId = isset($this->request->get['order_id']) ? (int) $this->request->get['order_id'] : 0;
        $this->texts();

        return $this->load->view(self::ROUTE . '_order', array(
            'panel' => $this->panel($orderId),
            'order_id' => $orderId,
            'history_url' => $this->plainLink('sale/order.history', 'user_token=' . $this->session->data['user_token'] . '&order_id=' . $orderId),
            'script' => $this->scriptTag(),
        ));
    }

    /**
     * A CMI action (AJAX, POST): confirm, void, refund, check, or preauth_info (days since the
     * pre-authorization, asked before confirming).
     */
    public function action(): void
    {
        $this->texts();
        $json = array('success' => false);
        $orderId = isset($this->request->post['order_id']) ? (int) $this->request->post['order_id'] : 0;
        $action = isset($this->request->post['cmi_action']) ? (string) $this->request->post['cmi_action'] : '';
        if ($this->request->server['REQUEST_METHOD'] !== 'POST' || !$this->user->hasPermission('modify', self::ROUTE)) {
            $json['message'] = $this->language->get('error_permission');
            $this->json($json);

            return;
        }
        $services = $this->cmi();
        $transaction = $this->transactionOf($orderId);
        if (!$transaction) {
            $json['message'] = $this->language->get('error_no_transaction');
            $this->json($json);

            return;
        }
        $manager = $services->manager();
        $this->load->model(self::ROUTE);
        $this->model_extension_cmi_payment_cmi->resetDirect();
        switch ($action) {
            case 'preauth_info':
                $days = \Cmi\PaymentState::canConfirm($transaction->state()) ? $manager->preauthWarningDays($transaction) : 0;
                $json['success'] = true;
                $json['days'] = $days;
                $json['message'] = $days > 0 ? sprintf($this->language->get('text_preauth_warning'), $days) : '';
                $this->json($json);

                return;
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
                    $this->json($json);

                    return;
                }
                $reason = isset($this->request->post['reason']) ? trim(html_entity_decode((string) $this->request->post['reason'], ENT_QUOTES, 'UTF-8')) : '';
                $result = $manager->refund($transaction, $amount, substr($reason, 0, 255));
                break;
            case 'check':
                $result = $manager->check($transaction);
                break;
            default:
                $json['message'] = $this->language->get('error_action');
                $this->json($json);

                return;
        }
        $json['success'] = $result->success;
        $json['code'] = $result->code;
        $json['message'] = $this->translate($result->key, $result->params);
        if ($this->model_extension_cmi_payment_cmi->wasDirect()) {
            $json['warning'] = $this->language->get('warning_direct_status');
        }
        $json['panel'] = $this->panel($orderId);
        $this->json($json);
    }

    // ── Orders list ──────────────────────────────────────────────────────────

    // ── GDPR ─────────────────────────────────────────────────────────────────

    /** @var array<string, mixed>|null the GDPR export request being completed (see eventGdprStatus) */
    private static $gdprExport = null;

    /**
     * Event admin/model/customer/gdpr.editStatus/before: remembers an export request being
     * completed (status 3), for eventGdprExport (OpenCart then e-mails the export).
     */
    public function eventGdprStatus(string &$route, array &$args): void
    {
        self::$gdprExport = null;
        if (!isset($args[0], $args[1]) || (int) $args[1] !== 3) {
            return;
        }
        $this->load->model('customer/gdpr');
        $request = $this->model_customer_gdpr->getGdpr((int) $args[0]);
        if (!empty($request['action']) && $request['action'] === 'export' && !empty($request['email'])) {
            self::$gdprExport = $request;
        }
    }

    /** Event admin/view/mail/gdpr_export/after: adds the customer's CMI payments to the export e-mail. */
    public function eventGdprExport(string &$route, array &$args, &$output): void
    {
        $request = self::$gdprExport;
        self::$gdprExport = null;
        if (!$request || !is_string($output)) {
            return;
        }
        try {
            $this->load->model('customer/customer');
            $customer = $this->model_customer_customer->getCustomerByEmail((string) $request['email']);
            $rows = (new \Cmi\GdprData($this->db, DB_PREFIX))->export(!empty($customer['customer_id']) ? (int) $customer['customer_id'] : 0, (string) $request['email']);
            if (!$rows) {
                return;
            }
            $this->load->model('localisation/language');
            $language = $this->model_localisation_language->getLanguage((int) $request['language_id']);
            $section = $this->gdprSection($rows, self::sharedTexts(!empty($language['code']) ? (string) $language['code'] : (string) $this->config->get('config_language')));
            // Before the e-mail's closing text ("contact us"), or at its end.
            $at = strrpos($output, '</div>');
            $output = $at !== false ? substr($output, 0, $at) . $section . substr($output, $at) : $output . $section;
        } catch (\Throwable $e) {
            $this->log->write('CMI: GDPR export: ' . $e->getMessage());
        }
    }

    /** @param array<int, array<string, string>> $rows */
    private function gdprSection(array $rows, array $text): string
    {
        $e = static function ($value): string {
            return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
        };
        $columns = array('order_id' => 'gdpr_order', 'oid' => 'gdpr_oid', 'state' => 'gdpr_state', 'amount' => 'gdpr_amount', 'amount_order' => 'gdpr_amount_order', 'refunded' => 'gdpr_refunded', 'card' => 'gdpr_card', 'date' => 'gdpr_date');
        $html = '<h3 style="margin-top: 20px;">' . $e($text['gdpr_heading']) . '</h3><p>' . $e($text['gdpr_intro']) . '</p>'
            . '<table style="border-collapse: collapse; width: 100%; margin-bottom: 20px;"><thead><tr>';
        foreach ($columns as $key) {
            $html .= '<th style="text-align: left; border-bottom: 1px solid #ddd; padding: 4px;">' . $e($text[$key]) . '</th>';
        }
        $html .= '</tr></thead><tbody>';
        foreach ($rows as $row) {
            $row['state'] = isset($text['state_' . $row['state']]) ? $text['state_' . $row['state']] : $row['state'];
            $row['card'] = trim($row['card'] . ' ' . $row['brand']);
            $html .= '<tr>';
            foreach (array_keys($columns) as $field) {
                $html .= '<td style="border-bottom: 1px solid #eee; padding: 4px;">' . $e($row[$field]) . '</td>';
            }
            $html .= '</tr>';
        }

        return $html . '</tbody></table>';
    }

    /** The texts shared with the storefront, in a language (English when it has no translation). */
    private static function sharedTexts(string $code): array
    {
        $file = DIR_EXTENSION . 'cmi/system/library/cmi/i18n/' . (stripos($code, 'fr') === 0 ? 'fr-fr' : 'en-gb') . '.php';
        $read = static function (string $path): array {
            $_ = array();
            include $path;

            return $_;
        };

        return array_merge($read(DIR_EXTENSION . 'cmi/system/library/cmi/i18n/en-gb.php'), $read($file));
    }

    /**
     * Event admin/view/sale/order_list/after: adds the CMI column (state and actions) to the
     * orders list, and runs the automatic checks that are due.
     */
    public function eventOrderList(string &$route, array &$data, string &$output): void
    {
        try {
            if (!$this->user->hasPermission('access', self::ROUTE) || empty($data['orders'])) {
                return;
            }
            $this->texts();
            $services = $this->cmi();
            $settings = $services->settings();
            if ($settings->isApiEnabled()) {
                // A few at most, so the page stays quick; the cron runs the rest.
                $services->checker()->runDue(3, 8);
            }
            $this->load->model(self::ROUTE);
            $orderIds = array_map('intval', array_column($data['orders'], 'order_id'));
            $cmiIds = $this->model_extension_cmi_payment_cmi->cmiOrderIds($orderIds);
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
                'actionUrl' => $this->plainLink(self::ROUTE . '.action', 'user_token=' . $this->session->data['user_token']),
                'text' => $this->textsOf(array(
                    'column_cmi', 'button_confirm', 'button_void', 'button_refund', 'button_check', 'button_close',
                    'text_confirm_confirm', 'text_confirm_void', 'text_confirm_refund', 'text_refund_title', 'entry_refund_amount',
                    'entry_refund_reason', 'help_refund_amount', 'text_working', 'error_request', 'text_remaining',
                )),
            );
            // The list is also reloaded by AJAX (sorting, pages): the script decorates each new copy.
            $output .= '<script type="text/javascript">window.CMI_LIST = ' . json_encode($config, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) . ';'
                . 'if (window.CmiAdmin) { window.CmiAdmin.list(); }</script>' . $this->scriptTag();
        } catch (\Throwable $e) {
            (new \Opencart\System\Library\Log('cmi.log'))->write('CMI orders list: ' . $e->getMessage() . ' in ' . $e->getFile() . ':' . $e->getLine());
        }
    }

    // ── Helpers ──────────────────────────────────────────────────────────────

    /** @return \Cmi\Transaction|null the order's latest CMI attempt */
    private function transactionOf(int $orderId)
    {
        if ($orderId <= 0) {
            return null;
        }

        return $this->cmi()->repository()->findByOrder($orderId);
    }

    /** The CMI panel of an order (HTML). */
    private function panel(int $orderId): string
    {
        $services = $this->cmi();
        $settings = $services->settings();
        $order = $services->orders()->getOrder($orderId);
        $transaction = $order ? $this->transactionOf($orderId) : null;
        $data = array('found' => (bool) $transaction, 'order_id' => $orderId);
        $data['text'] = $this->textsOf(array(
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
        $data['action_url'] = $this->plainLink(self::ROUTE . '.action', 'user_token=' . $this->session->data['user_token']);
        $data['can_modify'] = $this->user->hasPermission('modify', self::ROUTE);
        if (!$transaction) {
            return $this->load->view(self::ROUTE . '_panel', $data);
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

        return $this->load->view(self::ROUTE . '_panel', $data);
    }

    /** What the orders list shows for an order paid with CMI. */
    private function rowData(int $orderId, $transaction): array
    {
        $api = $this->cmi()->settings()->isApiEnabled();
        if (!$transaction) {
            return array('order_id' => $orderId, 'oid' => '', 'state' => '', 'label' => $this->language->get('state_none'), 'class' => 'secondary', 'actions' => array());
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

    /** Bootstrap 5 colour of a payment state. */
    private function stateClass(string $state): string
    {
        $classes = array(
            \Cmi\PaymentState::CONFIRMED => 'success',
            \Cmi\PaymentState::PRE_CONFIRMATION_REQUIRED => 'warning',
            \Cmi\PaymentState::FAILED => 'danger',
            \Cmi\PaymentState::REFUNDED => 'info',
            \Cmi\PaymentState::VOIDED => 'secondary',
            \Cmi\PaymentState::CLIENT_CANCELLED => 'secondary',
            \Cmi\PaymentState::INITIATED => 'primary',
        );

        return isset($classes[$state]) ? $classes[$state] : 'secondary';
    }

    private function scriptTag(): string
    {
        $base = '../extension/cmi/admin/view/';

        return '<link href="' . $base . 'stylesheet/cmi.css?v=2.0.0" rel="stylesheet" type="text/css"/><script src="' . $base . 'javascript/cmi_admin.js?v=2.0.0" type="text/javascript"></script>';
    }

    /** @return array<string, string> the errors, by field */
    private function validate(): array
    {
        $errors = array();
        if (!$this->user->hasPermission('modify', self::ROUTE)) {
            return array('warning' => $this->language->get('error_permission'));
        }
        $post = $this->request->post;
        $settings = $this->cmi()->settings();
        $text = function (string $name) use ($post): string {
            $field = 'payment_cmi_' . $name;

            return isset($post[$field]) && is_scalar($post[$field]) ? trim(html_entity_decode((string) $post[$field], ENT_QUOTES, 'UTF-8')) : '';
        };

        if ($text('merchant_id') === '') {
            $errors['merchant_id'] = $this->language->get('error_required');
        }
        $secret = $text('secret') !== '' ? $text('secret') : $settings->storeKey();
        if ($secret === '') {
            $errors['secret'] = $this->language->get('error_required');
        } elseif (!\Cmi\TransactionGuard::isValidStoreKey($secret)) {
            $errors['secret'] = $this->language->get('error_secret_sks');
        }
        if ($text('gateway') !== '' && !preg_match('#^https://#i', $text('gateway'))) {
            $errors['gateway'] = $this->language->get('error_https');
        } elseif ($text('gateway') !== '' && !\Cmi\Settings::isCmiAddress($text('gateway'))) {
            $errors['gateway'] = $this->language->get('error_cmi_host');
        }
        // Checked whatever the kit: the API password is sent to this address.
        if ($text('apigateway') !== '' && !preg_match('#^https://#i', $text('apigateway'))) {
            $errors['apigateway'] = $this->language->get('error_https');
        } elseif ($text('apigateway') !== '' && !\Cmi\Settings::isCmiAddress($text('apigateway'))) {
            $errors['apigateway'] = $this->language->get('error_cmi_host');
        } elseif ($text('apigateway') !== '' && stripos($text('apigateway'), 'est3Dgate') !== false) {
            $errors['apigateway'] = $this->language->get('error_api_url_gateway');
        }
        if ($text('kit') === \Cmi\Settings::KIT_COMPLETE) {
            if ($text('usernameapi') === '') {
                $errors['usernameapi'] = $this->language->get('error_required');
            }
            if ($text('passwordapi') === '' && $settings->apiPassword() === '') {
                $errors['passwordapi'] = $this->language->get('error_required');
            }
        }
        $prefix = $text('prefix');
        if ($prefix !== '' && $prefix !== \Cmi\TransactionGuard::sanitizeOidPrefix($prefix)) {
            $errors['prefix'] = $this->language->get('error_prefix');
        }
        foreach (array('order_status_id', 'preauth_status_id') as $name) {
            if ((int) $text($name) <= 0) {
                $errors[$name] = $this->language->get('error_required');
            }
        }
        if ((int) $text('preauth_status_id') > 0 && (int) $text('preauth_status_id') === (int) $text('order_status_id')) {
            $errors['preauth_status_id'] = $this->language->get('error_same_status');
        }
        $rates = isset($post['payment_cmi_rates']) && is_array($post['payment_cmi_rates']) ? $post['payment_cmi_rates'] : array();
        foreach ($rates as $code => $raw) {
            $raw = trim((string) $raw);
            if ($raw !== '' && \Cmi\Amounts::parse($raw) <= 0) {
                $errors['rates'] = sprintf($this->language->get('error_rate'), htmlspecialchars((string) $code, ENT_QUOTES, 'UTF-8'));
            }
        }
        if ($errors) {
            $errors['warning'] = $this->language->get('error_form');
        }

        return $errors;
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

    private function madExists(): bool
    {
        $query = $this->db->query("SELECT `currency_id` FROM `" . DB_PREFIX . "currency` WHERE `code` = 'MAD' LIMIT 1");

        return (bool) $query->num_rows;
    }

    /** An admin address with plain "&", for scripts. */
    private function plainLink(string $route, string $args): string
    {
        return str_replace('&amp;', '&', $this->url->link($route, $args));
    }

    /** The extension's texts: English first, then the admin's language (OpenCart 4 has no fallback). */
    private function texts(): void
    {
        $this->load->language(self::ROUTE, '', 'en-gb');
        $this->load->language(self::ROUTE);
    }

    /** @return array<string, string> */
    /**
     * A text per language, cut to its length, kept HTML-escaped as OpenCart keeps what it
     * receives: OpenCart's checkout prints payment method names as they are, unescaped.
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
            $texts[(int) $languageId] = htmlspecialchars(mb_substr($plain, 0, $length, 'UTF-8'), ENT_QUOTES, 'UTF-8');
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

    private function textsOf(array $keys): array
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

    private function json(array $json): void
    {
        $this->response->addHeader('Content-Type: application/json');
        $this->response->addHeader('Cache-Control: no-store');
        $this->response->setOutput(json_encode($json));
    }

    private function cmi(): \Cmi\Services
    {
        if ($this->cmi === null) {
            (new \Cmi\Installer($this->db, DB_PREFIX, \Cmi\Platform::EVENTS))->ensure($this->config);
            $this->texts();
            $this->load->model(self::ROUTE);
            $model = $this->model_extension_cmi_payment_cmi;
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
            $logger = new \Opencart\System\Library\Log('cmi.log');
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
