<?php
/**
 * CMI payment extension for OpenCart: loads the extension's library (namespace Cmi), shared
 * with the OpenCart 3 version of the extension.
 *
 * @license GPL-3.0-or-later
 */
if (!defined('CMI_LIBRARY_LOADED')) {
    define('CMI_LIBRARY_LOADED', true);
    spl_autoload_register(static function ($class) {
        if (strpos($class, 'Cmi\\') === 0) {
            $file = __DIR__ . '/' . strtolower(substr($class, 4)) . '.php';
            if (is_file($file)) {
                require $file;
            }
        }
    });
}
