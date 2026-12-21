<?php
/**
 * CMI payment extension for OpenCart.
 *
 * @author  CMI
 * @license GPL-3.0-or-later
 */

namespace Cmi;

/** Outcome of a merchant action: success, a language key and its values, a short code. */
final class ActionResult
{
    /** @var bool */
    public $success;
    /** @var string */
    public $key;
    /** @var array<string, scalar> */
    public $params;
    /** @var string */
    public $code;

    public function __construct(bool $success, string $key, array $params = array(), string $code = '')
    {
        $this->success = $success;
        $this->key = $key;
        $this->params = $params;
        $this->code = $code;
    }

    public static function ok(string $key, array $params = array(), string $code = ''): self
    {
        return new self(true, $key, $params, $code);
    }

    public static function error(string $key, array $params = array(), string $code = ''): self
    {
        return new self(false, $key, $params, $code !== '' ? $code : 'error');
    }
}
