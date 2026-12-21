<?php
// Texts shared with the storefront (payment history, order history comments, action results)
include DIR_EXTENSION . 'cmi/system/library/cmi/i18n/en-gb.php';

// Heading
$_['heading_title'] = 'CMI';

// Extension list
$_['text_cmi'] = '<a href="https://www.cmi.co.ma" target="_blank" rel="noopener"><img src="view/image/payment/cmi.png" alt="CMI" title="CMI" style="border: 1px solid #EEEEEE;" /></a>';
$_['text_extension'] = 'Extensions';
$_['text_success'] = 'Success: the CMI settings are saved.';
$_['text_edit'] = 'Edit CMI';

// Tabs
$_['tab_general'] = 'General';
$_['tab_connection'] = 'CMI connection';
$_['tab_payment'] = 'Payment';
$_['tab_statuses'] = 'Order statuses';
$_['tab_currencies'] = 'Currencies';
$_['tab_advanced'] = 'Advanced';

// Entries
$_['entry_status'] = 'Status';
$_['entry_title'] = 'Title at checkout';
$_['entry_environment'] = 'Environment';
$_['entry_merchant_id'] = 'Client ID (merchant ID)';
$_['entry_secret'] = 'Store key';
$_['entry_gateway'] = 'Payment page URL';
$_['entry_kit'] = 'CMI kit';
$_['entry_apigateway'] = 'API URL';
$_['entry_usernameapi'] = 'API username';
$_['entry_passwordapi'] = 'API password';
$_['entry_modeconfirm'] = 'Confirmation of payments';
$_['entry_autoredirect'] = 'Back to the shop automatically';
$_['entry_language'] = 'Language of CMI\'s payment page';
$_['entry_prefix'] = 'OrderId prefix';
$_['entry_order_status'] = 'Payment captured';
$_['entry_preauth_status'] = 'Payment pre-authorized';
$_['entry_void_status'] = 'Pre-authorization voided';
$_['entry_refund_status'] = 'Payment fully refunded';
$_['entry_total'] = 'Minimum order total';
$_['entry_geo_zone'] = 'Geo zone';
$_['entry_sort_order'] = 'Sort order';
$_['entry_delete_data'] = 'Delete CMI data on uninstall';
$_['entry_callback_url'] = 'Callback URL';
$_['entry_cron_url'] = 'Automatic checks (cron)';

// Help
$_['help_title'] = 'Name of the payment method shown to customers. Leave empty for "Credit card (CMI)".';
$_['help_environment'] = 'Test: CMI\'s test platform, no card is charged. Production: real payments.';
$_['help_merchant_id'] = 'The client ID given by CMI.';
$_['help_secret'] = 'The store key set in the CMI back office. It is never shown here: leave empty to keep the saved key.';
$_['help_gateway'] = 'Leave empty to use CMI\'s address for the chosen environment.';
$_['help_kit'] = 'Standard Kit: payments are managed in the CMI back office. Complete Kit: Confirm, Void, Refund and Check CMI from OpenCart, and automatic checks, with the API access given by CMI.';
$_['help_api'] = 'Complete Kit only. Leave the URL empty to use CMI\'s API address for the chosen environment. The password is never shown: leave empty to keep the saved one.';
$_['help_modeconfirm'] = 'Automatic: CMI captures the payment right away. Manual: the payment is only pre-authorized, and you capture it with Confirm (Complete Kit) or in the CMI back office, for example once the goods are available.';
$_['help_autoredirect'] = 'Bring the customer back to the shop as soon as the payment is done, without a click on CMI\'s page.';
$_['help_prefix'] = 'Put before the order number in the OrderId sent to CMI (for example OC7F3A-125), so that each website using the same CMI account has its own OrderIds. Letters, digits, - and _ only.';
$_['help_order_status'] = 'Status of an order whose payment is captured.';
$_['help_preauth_status'] = 'Status of an order whose payment is pre-authorized and waits to be confirmed. Do not use a status of the shop\'s "processing" or "complete" lists: OpenCart would take the stock before the payment is captured.';
$_['help_void_status'] = 'Status of an order whose pre-authorization is voided.';
$_['help_refund_status'] = 'Status of an order that is fully refunded. A partial refund keeps the status.';
$_['help_total'] = 'The order total the order must reach before CMI is offered. Leave empty for none.';
$_['help_delete_data'] = 'When the extension is uninstalled, also delete the CMI payment records and the "Pre-authorized (CMI)" status. Leave unticked to keep them for a reinstall or an update.';
$_['help_callback_url'] = 'Sent with each payment; nothing to set in the CMI back office. The storefront must be reachable by CMI on this address.';
$_['help_cron_url'] = 'Complete Kit: checks with CMI the payments still waiting (15 min, 1 h and 6 h after the customer left for CMI) and that automatic captures were made. The checks also run when the orders list is opened; for regular checks, call this address every 10 minutes, for example with:';
$_['help_rates'] = 'CMI charges in Moroccan dirhams (MAD). An order in another currency is converted with OpenCart\'s currency rates (System > Localisation > Currencies; MAD must exist there, it can stay disabled). To use another rate for a currency, enter the value of 1 MAD in that currency; leave empty to use OpenCart\'s rate.';
$_['help_rates_example'] = 'Example: 1 MAD = 0.092 EUR, enter 0.092 for EUR.';

// Choices
$_['text_env_test'] = 'Test';
$_['text_env_production'] = 'Production';
$_['text_kit_standard'] = 'Standard Kit';
$_['text_kit_complete'] = 'Complete Kit';
$_['text_automatic'] = 'Automatic';
$_['text_manual'] = 'Manual';
$_['text_language_auto'] = 'Language of the shop';
$_['text_language_fr'] = 'French';
$_['text_language_en'] = 'English';
$_['text_language_ar'] = 'Arabic';
$_['text_keep_status'] = '--- Keep the status ---';
$_['text_secret_saved'] = 'Saved (leave empty to keep it)';
$_['text_show'] = 'Show';
$_['text_no_rate'] = 'no rate';
$_['text_currency_disabled'] = 'disabled';
$_['text_no_currencies'] = 'The shop has no currency other than MAD.';
$_['text_mad_missing'] = 'The currency MAD (Moroccan dirham) does not exist in System > Localisation > Currencies. Add it (it can stay disabled) or enter a rate below for each currency, otherwise CMI is not offered.';
$_['text_test_warning'] = 'Test mode: payments go to CMI\'s test platform.';

// Columns
$_['column_currency'] = 'Currency';
$_['column_rate'] = 'Value of 1 MAD';
$_['column_opencart_rate'] = 'OpenCart rate';
$_['column_cmi'] = 'CMI';
$_['column_date'] = 'Date';
$_['column_message'] = 'Message';

// Order tab
$_['text_no_transaction'] = 'No CMI payment was recorded for this order.';
$_['text_oid'] = 'CMI OrderId';
$_['text_state'] = 'Payment';
$_['text_amount'] = 'Amount charged';
$_['text_refunded'] = 'Refunded';
$_['text_remaining'] = 'Remaining';
$_['text_rate'] = 'Rate';
$_['text_card'] = 'Card';
$_['text_transid'] = 'TransId';
$_['text_authcode'] = 'AuthCode';
$_['text_cmi_state'] = 'State on CMI';
$_['text_preauth_date'] = 'Pre-authorized on';
$_['text_kit'] = 'Kit';
$_['text_environment'] = 'Environment';
$_['text_attempts'] = 'Payment attempts';
$_['text_history'] = 'CMI payment history';
$_['text_standard_note'] = 'Standard Kit: confirm, void and refund this payment in the CMI back office.';
$_['text_api_missing'] = 'Complete Kit: enter the API username and password in the CMI settings to use the CMI actions.';
$_['text_legacy'] = 'Paid with version 1.x of the extension: the amount charged was not recorded.';
$_['text_legacy_short'] = 'version 1.x';
$_['text_capture_check'] = 'CMI\'s capture will be checked automatically in a few minutes.';
$_['text_partly_refunded'] = 'partly refunded';
$_['text_preauth_warning'] = 'This payment was pre-authorized %s days ago. A pre-authorization only lasts a limited time (usually 7 days, set by the card\'s bank): after it, the capture may be refused. Confirm anyway?';
$_['text_confirm_confirm'] = 'Capture this payment on CMI?';
$_['text_confirm_void'] = 'Void this pre-authorization on CMI? The customer will not be charged. This cannot be undone.';
$_['text_confirm_refund'] = 'Refund this amount to the customer\'s card on CMI? This cannot be undone.';
$_['text_refund_title'] = 'Refund on CMI';
$_['text_working'] = 'Please wait…';
$_['entry_refund_amount'] = 'Amount';
$_['entry_refund_reason'] = 'Reason (optional)';
$_['help_refund_amount'] = 'Leave empty to refund the remaining balance.';

// Buttons
$_['button_confirm'] = 'Confirm';
$_['button_void'] = 'Void';
$_['button_refund'] = 'Refund';
$_['button_check'] = 'Check CMI';
$_['button_close'] = 'Close';

// Errors
$_['error_permission'] = 'Warning: you do not have permission to modify the CMI payment!';
$_['error_form'] = 'Warning: please check the form for errors.';
$_['error_required'] = 'Required.';
$_['error_secret_sks'] = 'The store key must not contain "SKS". Set another key in the CMI back office and enter it here.';
$_['error_https'] = 'The address must start with https://.';
$_['error_cmi_host'] = 'Only CMI\'s addresses (on cmi.co.ma) are accepted. To use another address given by CMI, add its host to CMI_EXTRA_HOSTS in OpenCart\'s config.php files (see the README).';
$_['error_api_url_gateway'] = 'This is the payment page address, not the API address (which ends with /fim/api).';
$_['error_prefix'] = 'Letters, digits, - and _ only, 20 characters at most.';
$_['error_same_status'] = 'Use a status other than the "Payment captured" status.';
$_['error_rate'] = 'Invalid rate for %s.';
$_['error_no_transaction'] = 'No CMI payment was found for this order.';
$_['error_action'] = 'Unknown action.';
$_['error_request'] = 'The request failed. Please reload the page and try again.';
$_['warning_direct_status'] = 'The shop could not reach its storefront, so the order status was changed without OpenCart\'s storefront steps (stock, e-mails). Check the storefront address in config.php; details are in the cmi.log error log.';

// OpenCart 4
$_['help_cron_url_oc4'] = 'Complete Kit: checks with CMI the payments still waiting (15 min, 1 h and 6 h after the customer left for CMI) and that automatic captures were made. The checks run when the orders list is opened and every hour with OpenCart\'s cron (System > Maintenance > Cron Jobs, "cmi_payment"). For checks every 10 minutes, call this address from the server\'s cron, for example with:';

// Description at checkout
$_['entry_description'] = 'Description at checkout';
$_['help_description'] = 'Optional text shown to customers who choose CMI, before they confirm the order. Plain text.';

// Settings warnings
$_['warning_not_offered'] = 'CMI is not offered at checkout yet: enter the %s (CMI connection tab).';
$_['warning_api_missing'] = 'Complete Kit without its API credentials (missing: %s). Until they are entered, the extension works like the Standard Kit: no Confirm, Void, Refund or Check CMI, and no automatic checks.';
$_['warning_no_https'] = 'The storefront does not use HTTPS. Use HTTPS before taking real payments: CMI sends the payment result to the shop, and customers come back to it from CMI\'s page.';
$_['text_and'] = ' and ';
