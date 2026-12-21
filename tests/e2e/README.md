# Test bench

Two OpenCart 3 shops and a mock of CMI, to test the extension end to end without CMI credentials:

| Service | Address | |
| --- | --- | --- |
| `oc303` | http://localhost:8301 (admin: `/admin`) | OpenCart 3.0.3.2, PHP 7.3 |
| `oc305` | http://localhost:8302 (admin: `/admin`) | OpenCart 3.0.5.1, PHP 8.3 |
| `cmi-app` | http://localhost:8390/fim/est3Dgate | mock payment page (Approve / Decline / Cancel) |
| `cmi` | https://cmi.test/fim/api (inside the network) | mock XML API, HTTPS with a local CA the shops trust |

Admin login: `admin` / `Test-admin-2026` (test values of this bench only).

The mock signs callbacks with the extension's own signature code and keeps its transactions in a file inside its container, so captures, voids, refunds and status queries behave like CMI's. Never deploy it.

## Use

```
cd tests/e2e
docker compose up -d          # first start installs both shops (a few minutes)
./run.sh                      # copy upload/ into oc305, configure, run every scenario
./run.sh all                  # both shops
./run.sh oc303 manual currency                       # some scenarios
CMI_PACKAGE=../../dist/cmi_opencart3_v2.0.0.ocmod.zip ./run.sh all   # test the built package
./upgrade.sh oc305 1.2        # upgrade test from 1.2 (or 1.0); reinstalls the shop
docker compose down -v        # remove everything
```

`harness.php` installs the extension if needed, sets it up against the mock (Complete Kit, automatic confirmation), makes sure MAD and EUR exist (1 USD = 10 MAD = 0.92 EUR), lets the demo shop ship to Morocco and disables e-mails.

`run.sh` and `package.sh` add `define("CMI_EXTRA_HOSTS", "cmi.test");` to the shops' `config.php` files, so the mock's address is accepted as a CMI address, and send the shops' e-mails to `/tmp/cmi-mail.log` (read by the `gdpr` scenario).

`upgrade.sh` installs version 1.0 or 1.2 from `legacy/`, writes its settings and a paid order, copies 2.0 over it, and checks the settings, statuses, tables, event, removed files and the 1.x order (`upgrade-check.php`).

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
| `gdpr` | a GDPR export e-mail lists the customer's CMI payments; deleting the customer removes their card details (OpenCart 4 only: OpenCart 3.0 has no GDPR tools) |
| `audit` | attack tests: non-CMI payment page / API addresses refused, `Response` "Declined" with code 00 not paid, CMI text printed escaped, a view-only admin cannot act or change settings, actions without POST / session refused, signed status change forged, expired or replayed: refused, no customer data in the logs |
| `uninstall` | records kept, event (and cron job) removed, reinstall restores them once |
