<?php
/**
 * CMI payment extension for OpenCart.
 *
 * @author  CMI
 * @license GPL-3.0-or-later
 */

namespace Cmi;

/** A CMI API call that could not be made or answered something unreadable. */
class ApiException extends \RuntimeException
{
    /** @var string */
    private $reason;

    public function __construct(string $reason, string $message)
    {
        parent::__construct($message);
        $this->reason = $reason;
    }

    /** Short machine-readable reason, e.g. "not_configured", "http_error", "html_response". */
    public function getReason(): string
    {
        return $this->reason;
    }
}
