<?php
/**
 * OpenCart 4: installs the package as a merchant does, with Extensions > Installer (upload,
 * then Install), after removing the copy the bench deployed.
 * Usage (in a shop container): php /cmi-tests/install-package.php /tmp/cmi.ocmod.zip
 */

require __DIR__ . '/lib.php';

$scenario = 'package';
$zip = $argv[1] ?? '';
if (!$OC4 || !is_file($zip)) {
    fwrite(STDERR, "Usage: php install-package.php cmi.ocmod.zip (OpenCart 4)\n");
    exit(2);
}
echo "== package\n";
$admin = new Admin();
if (one("SELECT `extension_id` FROM `" . DB_PREFIX . "extension` WHERE `type` = 'payment' AND `code` = 'cmi'")) {
    $admin->extension('uninstall');
}
q("DELETE FROM `" . DB_PREFIX . "extension_install` WHERE `code` = 'cmi'");
q("DELETE FROM `" . DB_PREFIX . "extension_path` WHERE `path` LIKE 'cmi/%'");
@unlink(DIR_STORAGE . 'marketplace/cmi.ocmod.zip');
exec('rm -rf ' . escapeshellarg(DIR_EXTENSION . 'cmi'));

$upload = $admin->client->post($admin->url('marketplace/installer.upload'), array('file' => new CURLFile($zip, 'application/zip', 'cmi.ocmod.zip')));
$json = json_decode($upload['body'], true);
check('package uploaded', !empty($json['success']), $upload['body']);
$install = one("SELECT `extension_install_id`, `version` FROM `" . DB_PREFIX . "extension_install` WHERE `code` = 'cmi'");
check('installer read install.json', $install && $install['version'] === '2.0.0', $install);
$url = $admin->url('marketplace/installer.install', array('extension_install_id' => (int) ($install['extension_install_id'] ?? 0)));
for ($step = 0; $step < 20 && $url !== ''; $step++) {
    $answer = json_decode($admin->client->get($url)['body'], true);
    if (!is_array($answer) || !empty($answer['error'])) {
        check('installer step ' . $step, false, $answer);
        break;
    }
    $url = isset($answer['next']) ? str_replace('&amp;', '&', $answer['next']) : '';
}
check('files extracted to extension/cmi/', is_file(DIR_EXTENSION . 'cmi/admin/controller/payment/cmi.php') && is_file(DIR_EXTENSION . 'cmi/system/library/cmi/protocol.php'));
check('CMI listed in Extensions > Payments', strpos(html_entity_decode($admin->get('extension/payment')['body']), 'extension=cmi&code=cmi') !== false);
$answer = $admin->extension('install');
check('CMI installed', strpos($answer['body'], '"success"') !== false, $answer['body']);

echo sprintf("\nPackage on OpenCart %s: %d checks passed, %d failed.\n", (string) getenv('OC_VERSION'), $passed, count($failures));
foreach ($failures as $failure) {
    echo '  FAIL: ' . $failure . "\n";
}
exit($failures ? 1 : 0);
