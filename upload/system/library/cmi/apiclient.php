<?php
/**
 * CMI payment extension for OpenCart.
 *
 * @author  CMI
 * @license GPL-3.0-or-later
 */

namespace Cmi;

/**
 * Sends XML requests to CMI's API (Complete Kit) for one transaction.
 */
class ApiClient
{
    const TIMEOUT_SECONDS = 45;

    /** @var Settings */
    private $settings;
    /** @var callable|null fn(string $message): void, for OpenCart's error log */
    private $logger;

    public function __construct(Settings $settings, $logger = null)
    {
        $this->settings = $settings;
        $this->logger = $logger;
    }

    /**
     * @param string      $type  PostAuth, Void, Credit, ORDERSTATUS or ORDERHISTORY
     * @param string|null $total amount in MAD (partial PostAuth, Credit)
     *
     * @return array<string, mixed> parsed answer
     *
     * @throws ApiException
     */
    public function request(string $type, Transaction $transaction, $total = null): array
    {
        if (!$this->settings->isApiEnabled()) {
            throw new ApiException('not_configured', 'The CMI API is not configured (Complete Kit with API URL, username and password).');
        }
        $clientId = (string) $transaction->get('client_id') !== '' ? (string) $transaction->get('client_id') : $this->settings->clientId();
        $xml = Protocol::xmlRequest(
            $type,
            $this->settings->apiUsername(),
            $this->settings->apiPassword(),
            $clientId,
            $transaction->oid(),
            $total,
            (string) $transaction->get('currency_num')
        );
        if ($xml === null) {
            throw new ApiException('unknown_type', 'Unknown CMI API request type.');
        }
        $url = $this->settings->apiUrl();
        if (!preg_match('#^https://#i', $url)) {
            throw new ApiException('insecure_url', 'The CMI API URL must start with https://.');
        }

        return ApiResponseParser::parse($this->post($url, $xml));
    }

    /** @throws ApiException */
    protected function post(string $url, string $xml): string
    {
        if (!function_exists('curl_init')) {
            throw new ApiException('no_curl', 'The PHP cURL extension is required to call the CMI API.');
        }
        $curl = curl_init($url);
        curl_setopt_array($curl, array(
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $xml,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => array('Content-Type: text/xml; charset=UTF-8', 'Accept: text/xml, application/xml'),
            CURLOPT_TIMEOUT => self::TIMEOUT_SECONDS,
            CURLOPT_CONNECTTIMEOUT => 15,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
        ));
        $body = curl_exec($curl);
        $error = curl_error($curl);
        $status = (int) curl_getinfo($curl, CURLINFO_HTTP_CODE);
        if (PHP_VERSION_ID < 80000) {
            // Does nothing since PHP 8.0, and is deprecated in PHP 8.5.
            curl_close($curl);
        }

        if ($body === false) {
            $this->log('CMI API connection failed: ' . $error);
            throw new ApiException('connection_failed', 'Could not reach the CMI API: ' . $error);
        }
        if ($status < 200 || $status >= 300) {
            throw new ApiException('http_error', sprintf('The CMI API answered with HTTP error %d.', $status));
        }

        return (string) $body;
    }

    private function log(string $message)
    {
        if (is_callable($this->logger)) {
            call_user_func($this->logger, $message);
        }
    }
}
