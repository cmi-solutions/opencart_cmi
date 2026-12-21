# Changelog

## 2.0.0

First version for **OpenCart 4** (4.0.2.x to 4.1.x; tested on 4.0.2.3 with PHP 8.1 and 4.1.0.4 with PHP 8.3). It needs PHP 8.0 or later. It is the OpenCart 4 port of the CMI extension 2.0.0 for OpenCart 3 (branch `version_3`), with the same features.

### Installation

- Upload `cmi.ocmod.zip` with **Extensions > Installer** (keep that file name), install it there, then install **CMI** in **Extensions > Payments**. See the README.
- New installations start on CMI's test platform.

### New

- **Manage payments from OpenCart (Complete Kit):** confirm, void, refund (full or partial) and check a payment at CMI, from a **CMI** tab on the order page or from a **CMI** column in **Sales > Orders**.
- **Safety checks before every action:** before confirming, voiding or refunding, the extension checks with CMI that the payment belongs to the order, so it never acts on another website's payment.
- **Stays in sync with the CMI back office:** **Check CMI** brings the order up to date with what was done in the CMI back office.
- **Automatic checks (Complete Kit)** of payments left without a result (about 15 minutes, 1 hour and 6 hours after the customer left for CMI), and of automatic captures (5 minutes after the payment). They run when **Sales > Orders** is opened, every hour with OpenCart's cron, and from a cron address shown in the settings.
- **Payments in MAD** with OpenCart's rates, or your own rate per currency. CMI's page shows the order's amount in its currency next to the amount in MAD. Refunds use the rate applied at payment.
- **Order number known by CMI:** orders are sent as a prefix followed by the order number (for example `OC7F3A-125`); a second attempt for the same order gets `-1`, `-2`…
- **Old pre-authorization warning** before confirming a pre-authorization older than 5 days.
- **Result page for customers:** payment declined, cancelled, or still being confirmed, with **Try again** (the cart is kept).
- **Customer cancel on CMI's page** is applied only when CMI shows no payment.
- **Test and production platforms:** an **Environment** setting fills in CMI's addresses; new installations start in test mode, shown at checkout, in the settings and on every order.
- **Order statuses** for each step: captured, pre-authorized (a new **Pre-authorized (CMI)** status), voided and refunded.
- **Card payment on CMI's 3-D Secure page**, automatic or manual capture.
- **Payment history** of each order (callbacks, actions, checks) in the CMI tab.
- **Title and description at checkout per language, minimum order total and geo zone.**
- **Setup warnings** on the settings page: CMI not offered yet, Complete Kit without API credentials, storefront without HTTPS.
- **Security:** audited on 2026-12-21. CMI's addresses must be on `cmi.co.ma` (or a host added to `CMI_EXTRA_HOSTS`), an approval needs `Response` "Approved" as well as code 00, and each signed status change from the admin is accepted once. See the README's Security section.
- **English and French** (admin and storefront).
- **Delete CMI data on uninstall:** an optional setting.
- **GDPR:** CMI payments in customers' GDPR exports; card details removed when OpenCart deletes a customer.
- **OpenCart 4 cron job** `cmi_payment` (hourly) and an event for the orders list column, both removed at uninstall.
