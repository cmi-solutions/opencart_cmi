<?php
/**
 * CMI payment extension for OpenCart.
 *
 * @author  CMI
 * @license GPL-3.0-or-later
 */

namespace Cmi;

/**
 * The extension's settings, read from OpenCart's configuration (keys "payment_cmi_*").
 *
 * Keys of version 1.x are kept (merchant_id, secret, gateway, modeconfirm, order_status_id,
 * apigateway, usernameapi, passwordapi, autoredirect), so an update keeps the connection.
 */
final class Settings
{
    const VERSION = '2.0.0';

    const KIT_STANDARD = 'standard';
    const KIT_COMPLETE = 'complete';
    const MODE_AUTOMATIC = 'automatic';
    const MODE_MANUAL = 'manual';
    const ENV_TEST = 'test';
    const ENV_PRODUCTION = 'production';

    /** CMI's addresses for each platform: the payment page and the XML API. */
    const PLATFORM_URLS = array(
        self::ENV_TEST => array('gateway' => 'https://testpayment.cmi.co.ma/fim/est3Dgate', 'api' => 'https://testpayment.cmi.co.ma/fim/api'),
        self::ENV_PRODUCTION => array('gateway' => 'https://payment.cmi.co.ma/fim/est3Dgate', 'api' => 'https://payment.cmi.co.ma/fim/api'),
    );

    /** Settings stored outside "payment_cmi_*": OpenCart deletes those before the extension's uninstall runs. */
    const DATA_CODE = 'cmi_data';
    const DELETE_DATA_KEY = 'cmi_data_delete_on_uninstall';

    /** @var object|array */
    private $config;

    /** @param object|array $config OpenCart's Config (anything with get()), or an array of values */
    public function __construct($config)
    {
        $this->config = $config;
    }

    /** @return mixed */
    public function raw(string $name)
    {
        $key = 'payment_cmi_' . $name;
        if (is_array($this->config)) {
            return isset($this->config[$key]) ? $this->config[$key] : null;
        }

        return $this->config->get($key);
    }

    public function get(string $name): string
    {
        $value = $this->raw($name);

        return is_scalar($value) ? trim((string) $value) : '';
    }

    public function isEnabled(): bool
    {
        return (bool) $this->get('status');
    }

    public function clientId(): string
    {
        return $this->get('merchant_id');
    }

    public function storeKey(): string
    {
        return $this->get('secret');
    }

    /** The CMI platform chosen. Shops updated from 1.x follow the payment page URL they entered. */
    public function environment(): string
    {
        $environment = $this->get('environment');
        if (in_array($environment, array(self::ENV_TEST, self::ENV_PRODUCTION), true)) {
            return $environment;
        }
        $fromUrl = self::environmentOfUrl($this->get('gateway'));

        return $fromUrl !== null ? $fromUrl : self::ENV_PRODUCTION;
    }

    public function isTestMode(): bool
    {
        return $this->environment() === self::ENV_TEST;
    }

    /** The CMI platform an address belongs to, or null for another address (mock, proxy...). */
    public static function environmentOfUrl(string $url)
    {
        $host = strtolower((string) parse_url($url, PHP_URL_HOST));
        foreach (self::PLATFORM_URLS as $environment => $urls) {
            if ($host !== '' && $host === strtolower((string) parse_url($urls['gateway'], PHP_URL_HOST))) {
                return $environment;
            }
        }

        return null;
    }

    public function gatewayUrl(): string
    {
        $url = $this->get('gateway');

        return $url !== '' ? $url : self::PLATFORM_URLS[$this->environment()]['gateway'];
    }

    public function apiUrl(): string
    {
        $url = $this->get('apigateway');

        return $url !== '' ? $url : self::PLATFORM_URLS[$this->environment()]['api'];
    }

    public function apiUsername(): string
    {
        return $this->get('usernameapi');
    }

    public function apiPassword(): string
    {
        return $this->get('passwordapi');
    }

    public function kit(): string
    {
        return $this->get('kit') === self::KIT_COMPLETE ? self::KIT_COMPLETE : self::KIT_STANDARD;
    }

    public function hasApiCredentials(): bool
    {
        return $this->apiUsername() !== '' && $this->apiPassword() !== '' && $this->apiUrl() !== '';
    }

    /**
     * Whether the CMI API may be used: Complete Kit chosen and its credentials entered.
     * Everything that calls the API (actions, Check CMI, automatic checks) follows this, so a
     * Standard Kit shop never calls it, and a Complete Kit without credentials works like the
     * Standard Kit instead of offering actions that would fail.
     */
    public function isApiEnabled(): bool
    {
        return $this->kit() === self::KIT_COMPLETE && $this->hasApiCredentials();
    }

    /** "1" (or empty, the 1.x default) is automatic, "0" manual. */
    public function confirmationMode(): string
    {
        return $this->get('modeconfirm') === '0' ? self::MODE_MANUAL : self::MODE_AUTOMATIC;
    }

    public function isAutoRedirect(): bool
    {
        return $this->get('autoredirect') !== '0';
    }

    /** Language of CMI's payment page: the setting, or the shop's language (fr, en, ar), else en. */
    public function paymentLanguage(string $shopLanguage): string
    {
        $setting = $this->get('language');
        if (in_array($setting, array('fr', 'en', 'ar'), true)) {
            return $setting;
        }
        $shopLanguage = strtolower(substr($shopLanguage, 0, 2));

        return in_array($shopLanguage, array('fr', 'en', 'ar'), true) ? $shopLanguage : 'en';
    }

    public function oidPrefix(): string
    {
        return TransactionGuard::sanitizeOidPrefix($this->get('prefix'));
    }

    public function capturedStatusId(): int
    {
        return (int) $this->get('order_status_id');
    }

    public function preauthorizedStatusId(): int
    {
        return (int) $this->get('preauth_status_id');
    }

    public function voidedStatusId(): int
    {
        return (int) $this->get('void_status_id');
    }

    public function refundedStatusId(): int
    {
        return (int) $this->get('refund_status_id');
    }

    /**
     * Manual exchange rates: how much of each currency 1 MAD is worth (e.g. EUR => 0.0926).
     *
     * @return array<string, float>
     */
    public function manualRates(): array
    {
        $raw = $this->raw('rates');
        if (is_string($raw) && $raw !== '') {
            $decoded = json_decode($raw, true);
            $raw = is_array($decoded) ? $decoded : array();
        }
        $rates = array();
        foreach (is_array($raw) ? $raw : array() as $code => $value) {
            $code = strtoupper(trim((string) $code));
            $value = Amounts::parse($value);
            if (preg_match('/^[A-Z]{3}$/', $code) && $value > 0) {
                $rates[$code] = $value;
            }
        }

        return $rates;
    }

    /**
     * What keeps the settings from working as the merchant expects, for the settings page:
     * language keys, each with the missing settings' language keys.
     *
     * @param string $catalogUrl the storefront's address (CMI calls it back)
     *
     * @return array<string, string[]>
     */
    public function setupWarnings(string $catalogUrl): array
    {
        $warnings = array();
        $missing = array();
        if ($this->clientId() === '') {
            $missing[] = 'entry_merchant_id';
        }
        if ($this->storeKey() === '') {
            $missing[] = 'entry_secret';
        }
        if ($this->gatewayUrl() === '') {
            $missing[] = 'entry_gateway';
        }
        if ($missing) {
            $warnings['warning_not_offered'] = $missing;
        }
        if ($this->kit() === self::KIT_COMPLETE && !$this->hasApiCredentials()) {
            $missing = array();
            foreach (array('entry_apigateway' => $this->apiUrl(), 'entry_usernameapi' => $this->apiUsername(), 'entry_passwordapi' => $this->apiPassword()) as $key => $value) {
                if ($value === '') {
                    $missing[] = $key;
                }
            }
            $warnings['warning_api_missing'] = $missing;
        }
        if (stripos($catalogUrl, 'https://') !== 0) {
            $warnings['warning_no_https'] = array();
        }

        return $warnings;
    }

    /**
     * Whether an address may be used for CMI's payment page or API: https:// on CMI's domain
     * (cmi.co.ma), or on a host listed in the constant CMI_EXTRA_HOSTS (config.php, comma
     * separated). The settings page refuses other addresses, so an admin allowed to edit the
     * settings cannot send customers' card entry, or the saved API password, to another server.
     */
    public static function isCmiAddress(string $url): bool
    {
        $parts = parse_url(trim($url));
        if (!is_array($parts) || strtolower(isset($parts['scheme']) ? $parts['scheme'] : '') !== 'https' || empty($parts['host']) || isset($parts['user']) || isset($parts['pass'])) {
            return false;
        }
        $host = strtolower(rtrim($parts['host'], '.'));
        if ($host === 'cmi.co.ma' || substr($host, -strlen('.cmi.co.ma')) === '.cmi.co.ma') {
            return true;
        }
        $extra = defined('CMI_EXTRA_HOSTS') ? array_filter(array_map('trim', explode(',', strtolower((string) constant('CMI_EXTRA_HOSTS'))))) : array();

        return in_array($host, $extra, true);
    }

    /** Payment can be offered: the connection to CMI is configured. */
    public function isPaymentConfigured(): bool
    {
        return $this->clientId() !== '' && $this->storeKey() !== '' && $this->gatewayUrl() !== '';
    }

    public function cronKey(): string
    {
        return $this->get('cron_key');
    }

    /** Secret signing the extension's own links (result page, cancel link, order updates from the admin). */
    public function internalKey(): string
    {
        return $this->get('internal_key');
    }

    /** HMAC of a value with the internal key ('' when no key is set). */
    public function sign(string $value): string
    {
        $key = $this->internalKey();

        return $key !== '' ? hash_hmac('sha256', $value, $key) : '';
    }

    public function verify(string $value, string $signature): bool
    {
        $expected = $this->sign($value);

        return $expected !== '' && $signature !== '' && hash_equals($expected, $signature);
    }
}
