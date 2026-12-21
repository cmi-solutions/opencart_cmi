# CMI payment extension for OpenCart

An OpenCart payment extension for [CMI](https://www.cmi.co.ma/) (Centre Monétique Interbancaire, Morocco). Customers pay by bank card on CMI's secure 3-D Secure page. With the Complete Kit, merchants can also confirm, void, refund and check payments from the OpenCart order page and the orders list.

## Which version do I need?

There is one package per OpenCart major version. Check your OpenCart version at the bottom of any admin page ("Version 3.0.x.y" or "Version 4.x.y.z"), then use the matching package. Each package only works on its own OpenCart version.

| Your OpenCart | PHP | Extension | Download | Code and documentation |
| --- | --- | --- | --- | --- |
| **4.x** (4.0.2.0 to 4.1.x) | 8.0 or later | 2.0.0 | Release **[CMI 2.0.0 for OpenCart 4](https://github.com/cmi-solutions/opencart_cmi/releases/tag/v2.0.0-opencart4)**: file `cmi.ocmod.zip` (keep this exact name) | branch [`version_4`](https://github.com/cmi-solutions/opencart_cmi/tree/version_4) |
| **3.0.x** (3.0.2.0 to 3.0.5.x) | 7.1 or later | 2.0.0 | Release **[CMI 2.0.0 for OpenCart 3.0](https://github.com/cmi-solutions/opencart_cmi/releases/tag/v2.0.0-opencart3)**: file `cmi_opencart3_v2.0.0.ocmod.zip` | branch [`version_3`](https://github.com/cmi-solutions/opencart_cmi/tree/version_3) |
| 2.x and older | | not available | | |

All releases: **[Releases](https://github.com/cmi-solutions/opencart_cmi/releases)**. Newer versions are released under the same naming: `vX.Y.Z-opencart4`, `vX.Y.Z-opencart3`. In a release, download the `.ocmod.zip` file under **Assets**; don't download **Source code (zip)** or **Source code (tar.gz)**: they contain the whole project, not an installable package.

## Install or update

- **OpenCart 4:** **Extensions > Installer**, upload `cmi.ocmod.zip` and install it, then install **CMI** in **Extensions > Extensions > Payments** and enter your settings. To update, read the [README of version_4](https://github.com/cmi-solutions/opencart_cmi/blob/version_4/README.md#installation) first: OpenCart 4's Installer only removes a package that is not in use.
- **OpenCart 3:** **Extensions > Installer**, upload `cmi_opencart3_v2.0.0.ocmod.zip`, then install **CMI** in **Extensions > Extensions > Payments** and enter your settings. To update from 1.x or an earlier 2.x, upload the new package the same way, without uninstalling the old one: the settings are kept. Read the [changelog](https://github.com/cmi-solutions/opencart_cmi/blob/version_3/CHANGELOG.md) first: version 2.0.0 changes how some things work.

Then test a payment, a confirmation and a refund on CMI's test platform. The settings, order statuses, payment management and uninstallation are described in the README of each version ([4.x](https://github.com/cmi-solutions/opencart_cmi/blob/version_4/README.md), [3.0.x](https://github.com/cmi-solutions/opencart_cmi/blob/version_3/README.md)).

## Features (2.0.0)

- Secure hosted payment on CMI's 3-D Secure page; automatic capture, or pre-authorization confirmed later.
- Test and production platforms, with test mode shown at checkout, on orders and in the admin.
- Confirm, void, refund (full or partial) and check payments with the Complete Kit, from a **CMI** tab on the order page or the **CMI** column of **Sales > Orders**, after checking with CMI that the payment belongs to the order.
- CMI calls the shop after each payment (server callback); every result is checked: signature, amount and currency.
- Payments in MAD; orders in other currencies converted with OpenCart's rates or your own rate per currency, and refunded with the rate applied at payment.
- Sync with the CMI back office, automatic checks of payments left without a result, "Try again" for customers.
- Title and description at checkout per language, setup warnings, GDPR exports and deletions (OpenCart 4).
- English and French; CMI's payment page in French, English or Arabic.
- Security audited (2026-12-21): see the Security section of each README.

## Older versions

Version 1.x was distributed as a zip kit for OpenCart 3 and is no longer maintained. Version 2.0.0 replaces it and keeps its settings.

## License

[GNU General Public License v3.0](LICENSE), like OpenCart.
