<?php
/**
 * CMI payment extension for OpenCart.
 *
 * @author  CMI
 * @license GPL-3.0-or-later
 */

namespace Cmi;

/**
 * Builds the extension's services once per request, from what the OpenCart controller gives.
 */
class Services
{
    /** @var object OpenCart DB */
    private $db;
    /** @var string */
    private $prefix;
    /** @var Settings */
    private $settings;
    /** @var OrderGateway */
    private $orders;
    /** @var callable */
    private $translate;
    /** @var callable|null */
    private $logger;
    /** @var array<string, object> */
    private $instances = array();

    /**
     * @param object        $db        OpenCart DB
     * @param object        $config    OpenCart Config
     * @param callable      $translate fn(string $key, array $params): string
     * @param callable|null $logger    fn(string $message): void
     */
    public function __construct($db, string $prefix, $config, OrderGateway $orders, callable $translate, $logger = null)
    {
        $this->db = $db;
        $this->prefix = $prefix;
        $this->settings = new Settings($config);
        $this->orders = $orders;
        $this->translate = $translate;
        $this->logger = $logger;
    }

    public function settings(): Settings
    {
        return $this->settings;
    }

    public function orders(): OrderGateway
    {
        return $this->orders;
    }

    public function repository(): Repository
    {
        return $this->once('repository', function () {
            return new Repository($this->db, $this->prefix);
        });
    }

    public function api(): ApiClient
    {
        return $this->once('api', function () {
            return new ApiClient($this->settings, $this->logger);
        });
    }

    public function payments(): PaymentRequest
    {
        return $this->once('payments', function () {
            $db = $this->db;
            $prefix = $this->prefix;

            return new PaymentRequest($this->settings, $this->repository(), static function (string $code) use ($db, $prefix) {
                // Disabled currencies count too: MAD may be kept off the storefront and still hold a rate.
                $query = $db->query("SELECT `value` FROM `" . $prefix . "currency` WHERE `code` = '" . $db->escape($code) . "' LIMIT 1");

                return $query->num_rows ? (float) $query->row['value'] : null;
            });
        });
    }

    public function legacy(): Legacy
    {
        return $this->once('legacy', function () {
            return new Legacy($this->repository(), $this->orders, $this->payments(), $this->settings);
        });
    }

    public function manager(): Manager
    {
        return $this->once('manager', function () {
            return new Manager($this->settings, $this->repository(), $this->orders, $this->api(), $this->translate);
        });
    }

    public function callbacks(): CallbackHandler
    {
        return $this->once('callbacks', function () {
            return new CallbackHandler($this->settings, $this->repository(), $this->orders, $this->legacy(), $this->translate, $this->logger);
        });
    }

    public function checker(): PendingChecker
    {
        return $this->once('checker', function () {
            return new PendingChecker($this->settings, $this->repository(), $this->manager(), $this->orders, $this->translate);
        });
    }

    /** @return mixed */
    private function once(string $name, callable $build)
    {
        if (!isset($this->instances[$name])) {
            $this->instances[$name] = $build();
        }

        return $this->instances[$name];
    }
}
