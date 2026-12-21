# Changelog

## 2.0.0

A major update, rewritten from version 1.2. Some things now work differently: please read **Before you update** and **Changes to how the extension works** before installing it.

### Before you update

- This package is for **OpenCart 3.0.x** (tested on 3.0.3.2 with PHP 7.3 and 3.0.5.1 with PHP 8.3). It needs PHP 7.1 or later. For OpenCart 4, use the `cmi.ocmod.zip` package (branch `version_4`).
- Upload the new package over the old one with **Extensions > Installer**. Don't uninstall version 1.x first: OpenCart would delete your settings.
- Your settings are kept. Shops that entered API credentials in version 1.2 get the Complete Kit.
- After updating, test a payment (and with the Complete Kit a confirmation and a refund) on CMI's test platform.

### New

- **Manage payments from OpenCart (Complete Kit):** confirm, void, refund (full or partial) and check a payment at CMI, from a **CMI** tab on the order page or from a **CMI** column in **Sales > Orders**.
- **Safety checks before every action:** before confirming, voiding or refunding, the extension checks with CMI that the payment belongs to the order, so it never acts on another website's payment.
- **Stays in sync with the CMI back office:** **Check CMI** brings the order up to date with what was done in the CMI back office.
- **Automatic checks (Complete Kit)** of payments left without a result (about 15 minutes, 1 hour and 6 hours after the customer left for CMI), and of automatic captures (5 minutes after the payment). They run when **Sales > Orders** is opened and from a cron address shown in the settings.
- **Currencies:** your own rate per currency can take precedence over OpenCart's rate. CMI's page shows the order's amount in its currency next to the amount in MAD. Refunds use the rate applied at payment.
- **Order number known by CMI:** orders are sent as a prefix followed by the order number (for example `OC7F3A-125`); a second attempt for the same order gets `-1`, `-2`…
- **Old pre-authorization warning** before confirming a pre-authorization older than 5 days.
- **Result page for customers:** payment declined, cancelled, or still being confirmed, with **Try again** (the cart is kept).
- **Customer cancel on CMI's page** is applied only when CMI shows no payment.
- **Test and production platforms:** an **Environment** setting fills in CMI's addresses; new installations start in test mode, shown at checkout, in the settings and on every order.
- **Order statuses** for each step: captured, pre-authorized (a new **Pre-authorized (CMI)** status), voided and refunded.
- **Payment history** of each order (callbacks, actions, checks) in the CMI tab.
- **Title and description at checkout per language, minimum order total and geo zone.**
- **Setup warnings** on the settings page: CMI not offered yet, Complete Kit without API credentials, storefront without HTTPS.
- **Security:** audited on 2026-12-21. CMI's addresses must be on `cmi.co.ma` (or a host added to `CMI_EXTRA_HOSTS`), an approval needs `Response` "Approved" as well as code 00, and each signed status change from the admin is accepted once. See the README's Security section.
- **Upgrading from 1.x:** if your payment page or API address is not on `cmi.co.ma`, the settings page asks you to correct it (or to add its host to `CMI_EXTRA_HOSTS`) at the next save.
- **French translation** of the admin and the storefront.
- **Delete CMI data on uninstall:** an optional setting.

### Changes to how the extension works

| Change | What you may need to do |
| --- | --- |
| The settings page has tabs and new settings (kit, environment, statuses, currencies). The store key and API password are no longer shown | Check the settings after the update |
| In **Manual** confirmation, a paid order gets the **Pre-authorized (CMI)** status instead of the "paid" status; stock is taken when you confirm the payment | Confirm pre-authorized payments (Complete Kit) or capture them in the CMI back office, then click **Check CMI** |
| Orders are sent to CMI as `<prefix><order number>` instead of the order number alone. Orders paid with version 1.x keep their old number and can be managed like the others | If several websites share one CMI account, give each one its own prefix |
| The 1.2 **Callback mode** setting is gone. CMI always calls the callback address server to server, and the customer comes back to the shop through its own address | Nothing: customers still sent back to the callback address are handled |
| CMI is not offered for a currency without a rate to MAD | Add MAD in **System > Localisation > Currencies**, or enter a rate in the **Currencies** tab |

### Removed

- The `cmitpl.twig` templates of version 1.x (deleted at the update).

## 1.2

- **Callback mode** setting (Standard or API), API credentials and automatic redirect.

## 1.0

- First version: payment on CMI's hosted page.
