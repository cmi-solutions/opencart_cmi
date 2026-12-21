# Test bench

Two OpenCart 4 shops and a mock of CMI, to test the extension end to end without CMI credentials:

| Service | Address | |
| --- | --- | --- |
| `oc402` | http://localhost:8402 (admin: `/admin`) | OpenCart 4.0.2.3, PHP 8.1 |
| `oc410` | http://localhost:8410 (admin: `/admin`) | OpenCart 4.1.0.4, PHP 8.3 |
| `cmi-app` | http://localhost:8391/fim/est3Dgate | mock payment page (Approve / Decline / Cancel) |
| `cmi` | https://cmi.test/fim/api (inside the network) | mock XML API, HTTPS with a local CA the shops trust |

Admin login: `admin` / `Test-admin-2026` (test values of this bench only).

The mock signs callbacks with the extension's own signature code and keeps its transactions in a file inside its container, so captures, voids, refunds and status queries behave like CMI's. Never deploy it.

## Use

```
cd tests/e2e
docker compose up -d          # first start installs both shops (a few minutes)
./run.sh                      # copy upload/ into oc410's extension/cmi/, configure, run every scenario
./run.sh all                  # both shops
./run.sh oc402 manual currency          # some scenarios
python ../../build.py && ./package.sh all   # install dist/cmi.ocmod.zip with Extensions > Installer, then run every scenario
docker compose down -v        # remove everything
```

`harness.php` installs the extension if needed, sets it up against the mock (Complete Kit, automatic confirmation), makes sure MAD and EUR exist, lets the demo shop ship to Morocco, disables e-mails and OpenCart's daily currency update.

`run.sh` and `package.sh` add `define("CMI_EXTRA_HOSTS", "cmi.test");` to the shops' `config.php` files, so the mock's address is accepted as a CMI address, and send the shops' e-mails to `/tmp/cmi-mail.log` (read by the `gdpr` scenario).

`install-package.php` (run by `package.sh`) removes the deployed copy, uploads the package with **Extensions > Installer**, runs its install steps, and installs CMI from **Extensions > Payments**, as a merchant would.

## Scenarios (`harness.php`)

| Scenario | Checks |
| --- | --- |
| `settings` | settings page, store key and API password never printed, empty fields keep them, a store key with "SKS" and an `http://` payment page refused, escaped title |
| `automatic` | order not placed before payment, signed form, OrderId = prefix + order number, amount converted to MAD, `ACTION=POSTAUTH`, order paid, repeated / tampered / unsigned callbacks, partial then full refund |
| `manual` | pre-authorization, warning after 5 days (CMI's date), Confirm, stock taken at capture, second Confirm, Void |
| `decline` | declined payment, result page with "Try again", second attempt (`-1`) paid, late approval of another attempt not captured |
| `cancel` | Cancel on CMI's page, unsigned cancel link ignored, cancel refused when CMI has a payment |
| `lost` | callback never received: the customer's return waits, then Check CMI finds the payment |
| `capture` | automatic capture not made by CMI: back to pre-authorized |
| `pending` | checks of payments left waiting, wrong cron key refused |
| `currency` | EUR order converted with OpenCart's rates, manual rate taking precedence, rate frozen at payment, refund in MAD, no MAD rate: CMI not offered |
| `foreign` | another website's transaction under the same OrderId is never confirmed, refunded or voided; Check CMI reports it as a problem |
| `standard` | Standard Kit: no checks, actions refused, tab pointing to the CMI back office |
| `checkout-texts` | title and description per language at checkout, printed escaped, kept through saves |
| `warnings` | settings page warnings: CMI not offered, Complete Kit without API credentials, storefront without HTTPS |
| `gdpr` | a GDPR export e-mail lists the customer's CMI payments; deleting the customer (OpenCart's GDPR cron) removes their card details |
| `audit` | attack tests: non-CMI payment page / API addresses refused, `Response` "Declined" with code 00 not paid, CMI text printed escaped, a view-only admin cannot act or change settings, actions without POST / session refused, signed status change forged, expired or replayed: refused, no customer data in the logs |
| `uninstall` | records kept, event (and cron job) removed, reinstall restores them once |
