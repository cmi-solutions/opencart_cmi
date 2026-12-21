# CMI payment extension for OpenCart 4

An OpenCart payment extension for [CMI](https://www.cmi.co.ma/) (Centre Monétique Interbancaire, Morocco). Customers pay by card on CMI's secure hosted page. With the Complete Kit, merchants can also confirm, void, refund and check payments from the OpenCart order page.

## Which package do I need?

| Your OpenCart | Branch | File to install |
| --- | --- | --- |
| 3.0.x (3.0.2.0 to 3.0.5.x) | `version_3` | `cmi_opencart3_v2.0.0.ocmod.zip` |
| 4.0.2.x to 4.1.x | `version_4` | `cmi.ocmod.zip` |

This branch is the **OpenCart 4** package. It needs PHP 8.0 or later (as OpenCart 4 itself).

## Features

- **Secure hosted payment:** customers enter their card details on CMI's 3-D Secure page, never on your shop.
- **Test and production platforms:** one setting switches between CMI's test platform and real payments. In test mode, the checkout, the settings page and every order show it.
- **Automatic or manual capture:** capture the payment as soon as the customer pays, or only pre-authorize it and confirm it later.
- **Manage payments from OpenCart (Complete Kit):** confirm, void, refund (full or partial) and check a payment at CMI. Use the **CMI** tab of the order page, or the buttons in the **CMI** column of **Sales > Orders**.
- **Payments in MAD:** orders in another currency are converted to MAD with OpenCart's exchange rates, or with your own rate per currency. Refunds use the rate applied at payment.
- **Order number known by CMI:** each order is sent as a prefix followed by its order number (for example `OC7F3A-125`). It is shown on the order page and in the orders list, with the payment's state.
- **Safe with several websites:** if one CMI account is used by several websites, the extension never acts on another website's payment.
- **Stays in sync with the CMI back office:** **Check CMI** brings the order up to date with a confirmation, void or refund made in the CMI back office.
- **Automatic checks (Complete Kit):** payments left without a result are checked with CMI about 15 minutes, 1 hour and 6 hours after the customer left for CMI, and automatic captures are checked 5 minutes after the payment.
- **Old pre-authorization warning:** before confirming a pre-authorization older than 5 days, you're advised to inform the customer, to reduce the risk of chargebacks.
- **"Try again"** for customers whose payment was declined or cancelled: their cart is kept. (An unpaid order is never shown in the customer's account: OpenCart keeps it hidden until it is paid, so there is no "Pay again" there.)
- **Setup warnings** on the settings page: CMI not offered yet (connection details missing), Complete Kit without its API credentials, storefront without HTTPS.
- **GDPR:** a customer's data export (**Customers > GDPR**, approved) lists their CMI payments; when OpenCart deletes a customer, the card details of their CMI payments are removed (the payments themselves stay for accounting).
- **English and French** (admin and storefront); CMI's payment page in French, English or Arabic.

## Installation

1. In the admin, go to **Extensions > Installer**, click **Upload** and choose `cmi.ocmod.zip`. Keep that file name: OpenCart 4 names the extension after it. Don't unzip the file.
2. In the list below, click the green **Install** button of **CMI**.
3. Go to **Extensions > Extensions**, choose **Payments**, and click the green **Install** button of **CMI**.
4. Click the blue **Edit** button and enter your settings (see below).

The extension adds no OCMOD modification. It registers an event (the **CMI** column of the orders list) and an hourly cron job (`cmi_payment`, **System > Maintenance > Cron Jobs**).

To **update** to a newer version, either:

- **keep your settings:** unzip the new package and copy its content over the shop's `extension/cmi/` folder (FTP or your host's file manager). The extension completes its settings and tables at the next page that uses it; or
- **use the Installer:** OpenCart 4 only removes a package that is not in use, so first uninstall CMI in **Extensions > Payments** (this deletes the settings, credentials included: note them first; the payment history is kept), then in **Extensions > Installer** uninstall and delete the old package, upload and install the new one, install CMI in **Extensions > Payments** again and re-enter the settings.

## Configuration

**Extensions > Extensions > Payments > CMI > Edit.** A new installation starts on CMI's **test** platform: see [Test mode](#test-mode) before taking real orders.

### General

| Setting | |
| --- | --- |
| Status | Offers CMI at checkout. |
| Title at checkout | Name of the payment method, per language. Empty: "Credit card (CMI)". |
| Description at checkout | Optional text under the payment method, per language (plain text, line breaks kept). |
| Minimum order total | CMI is only offered from this order total. |
| Geo zone | CMI is only offered for this zone's addresses. |

### CMI connection

| Setting | |
| --- | --- |
| Environment | **Test** (no real payment) or **Production** (real payments). |
| Client ID (merchant ID) | Provided by CMI, for example `600XXXXXX`. |
| Store key | The secret key set in your CMI merchant center. It must not contain the word "SKS". Once saved, it is never shown again: leave the field empty to keep it. |
| Payment page URL | Empty: CMI's address for the chosen environment (`https://testpayment.cmi.co.ma/fim/est3Dgate` or `https://payment.cmi.co.ma/fim/est3Dgate`). Fill it in only if CMI gives you another address. Only addresses on `cmi.co.ma` are accepted (see [Security](#security)). |
| CMI kit | **Standard Kit:** customers pay on CMI's page; you manage payments in the CMI back office. **Complete Kit:** you can also confirm, void, refund and check payments from OpenCart, and payments left without a result are checked automatically. It needs the API credentials provided by CMI. |
| API URL, API username, API password | Complete Kit. Provided by CMI. Empty URL: CMI's API for the chosen environment (`…/fim/api`, not the payment page URL). |
| Callback URL | The address CMI calls after each payment. It is sent with every payment: nothing to enter at CMI. |

### Payment

| Setting | |
| --- | --- |
| Confirmation of payments | **Automatic:** the payment is captured as soon as the customer pays. **Manual:** the payment is only pre-authorized; you confirm it later (Complete Kit) or in the CMI back office. |
| Back to the shop automatically | Sends customers back to the shop as soon as they have paid. |
| Language of CMI's payment page | The customer's language, or always French, English or Arabic. |
| OrderId prefix | Generated at installation. Orders appear in the CMI back office as this prefix followed by the order number. If several websites use the same CMI account, give each one a different prefix. |

### Order statuses

| Setting | Default |
| --- | --- |
| Payment captured | Processing |
| Payment pre-authorized | **Pre-authorized (CMI)**, created by the extension |
| Pre-authorization voided | Voided |
| Payment fully refunded | Refunded |

As usual in OpenCart, an order stays a "missing order" (status 0, not shown in **Sales > Orders**) until CMI gives the payment's result. A declined or cancelled payment leaves it missing, and the customer can try again.

### Currencies

CMI charges in MAD. For an order in another currency, the amount is converted with OpenCart's rates (**System > Localisation > Currencies**). MAD must exist there; it may be disabled for customers. A rate entered in this tab ("1 MAD = … of the currency") takes precedence over OpenCart's rate. CMI is not offered for a currency that has no rate.

CMI's page shows both amounts: the amount in MAD and the order's amount in its currency.

### Advanced

| Setting | |
| --- | --- |
| Automatic checks (cron) | Complete Kit. The checks run when **Sales > Orders** is opened and every hour with OpenCart's cron job `cmi_payment`. For checks every 10 minutes, have your server call the address shown (the line to copy into your crontab is shown). OpenCart's cron needs to be called by your server: on OpenCart 4.1.0.x use the web address shown in **System > Maintenance > Cron Jobs** (`wget …`), as OpenCart's own command-line `cron.php` fails on that version. |
| Delete CMI data on uninstall | Off by default. See [Uninstallation](#uninstallation). |

## Managing payments (Complete Kit)

- **Order page, CMI tab:** the payment's state, amounts, card, CMI's TransId and AuthCode, the payment attempts, and the history of everything CMI and the extension did. Buttons: **Confirm**, **Void**, **Refund** (an amount, or empty for the remaining balance) and **Check CMI**.
- **Sales > Orders, CMI column:** the payment's state and OrderId, and the same actions as small buttons (refunds in a window).

Each action changes the order's status through OpenCart's order history, so stock, e-mails and reports follow. Stock is taken when the payment is captured.

## Test mode

1. Ask CMI for **test credentials** (Client ID, store key and, for the Complete Kit, API credentials) and the **test cards** to use with them.
2. Choose **Environment: Test**, enter the test credentials and save. The checkout and every order then show a test-mode notice.
3. Pay test orders with the test cards: an approved payment, a declined payment, and a **Cancel** on CMI's page. With the Complete Kit, try **Confirm**, **Void**, **Refund** and **Check CMI**.

   CMI's test platform must reach your shop's callback URL. On a shop it cannot reach (such as `localhost`), use **Check CMI** to update orders after paying.
4. When everything works, choose **Environment: Production**, enter your production credentials, and save.

> [!WARNING]
> Orders paid in test mode were not really paid. Cancel or delete them before opening the shop.

## Addresses used by CMI

| Address | Used for |
| --- | --- |
| `https://<your-shop>/index.php?route=extension/cmi/payment/cmi.callback` | CMI's callback (server to server) |
| `https://<your-shop>/index.php?route=extension/cmi/payment/cmi.back` | The customer's return from CMI's page |
| `https://<your-shop>/index.php?route=extension/cmi/payment/cmi.cancel` | The **Cancel** link of CMI's page |
| `https://<your-shop>/index.php?route=extension/cmi/payment/cmi.cron&key=…` | The automatic checks (full address in the settings) |

On its way back from CMI, the customer goes through a short page of your shop that forwards them to the result: OpenCart 4's session cookie is not sent on a redirect coming from another site.

Your shop must use HTTPS in production. A firewall or "maintenance mode" must let CMI's servers reach the callback address.

## Security

The extension was audited on 2026-12-21 (code review and attack tests; report: `opencart_cmi_security_audit_2026-12-21.md`). In short:

- **Payments:** every callback must carry CMI's signature (store key, SHA-512); the order number, amount and currency are checked against the order; an approval needs `ProcReturnCode` 00 and `Response` "Approved"; a replayed callback changes nothing. Customers' return to the shop never marks an order paid by itself.
- **Admin actions** (confirm, void, refund, check) need OpenCart's **modify** permission for the CMI extension, a POST and the admin's session. Before acting, the extension checks with CMI that the payment belongs to the order.
- **Addresses:** the payment page and API addresses must be on `cmi.co.ma` (https). If CMI gives you an address on another domain, add its host to both `config.php` files of OpenCart (the shop's and the admin's): `define('CMI_EXTRA_HOSTS', 'host.example');` (several: comma separated).
- **Secrets:** the store key and API password are never shown again once saved; card numbers are kept masked (`**** 1111`); logs hold no customer data.
- **Not in the extension:** rate limiting of the shop's public addresses. Use your web server or firewall for that.

## Uninstallation

**Extensions > Extensions > Payments > CMI > Uninstall.** OpenCart deletes the extension's settings, credentials included, and the extension removes its event and cron job. By default it keeps:

- the CMI payment history of your orders (the `cmi_transaction` and `cmi_transaction_log` tables);
- the **Pre-authorized (CMI)** order status, still used by your orders.

To delete them too, tick **Delete CMI data on uninstall** (Advanced tab) and save before uninstalling. This cannot be undone. Orders themselves always stay in OpenCart. To remove the files, then uninstall and delete **CMI** in **Extensions > Installer**.

## Support

- **Your CMI merchant account** (credentials, test cards, store key): contact CMI through [www.cmi.co.ma](https://www.cmi.co.ma/).
- **The extension:** send your OpenCart, PHP and extension versions and the CMI lines of **System > Maintenance > Error Logs** and of `cmi.log` (in OpenCart's `storage/logs` folder). Never send your store key or API password.

## License

Released under the [GNU General Public License v3.0 or later](LICENSE), like OpenCart itself.

## Development

```
php tests/run-tests.php
python build.py
```

The first command runs the unit tests (signature, API, payment states, ownership, amounts and currencies). The second builds `dist/cmi.ocmod.zip` (the content of `upload/` at the root of the zip).

`tests/e2e` holds a Docker test bench with OpenCart 4.0.2.3 and 4.1.0.4 and a mock of CMI; see [tests/e2e/README.md](tests/e2e/README.md).
