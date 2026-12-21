<?php
/**
 * CMI payment extension for OpenCart: texts shared by the storefront and the admin
 * (payment history, order history comments, results of the CMI actions).
 *
 * Included by the extension's language files; "%name%" are replaced by values.
 */

// Payment states
$_['state_none'] = 'not started';
$_['state_initiated'] = 'awaiting payment';
$_['state_failed'] = 'declined';
$_['state_client_cancelled'] = 'cancelled by the customer';
$_['state_voided'] = 'voided';
$_['state_pre_confirmation_required'] = 'pre-authorized, to confirm';
$_['state_confirmed'] = 'captured';
$_['state_refunded'] = 'refunded';

// Words
$_['text_na'] = 'n/a';
$_['text_captured'] = 'captured';
$_['text_settled'] = 'settled';
$_['text_declined'] = 'declined';
$_['text_an_approval'] = 'an approval';
$_['text_a_failure'] = 'a failure';

// Payment history
$_['log_sent'] = 'Customer sent to CMI\'s payment page (OrderId %oid%, %amount% %currency%%order_amount%).';
$_['log_legacy_created'] = 'Payment started with version 1.x of the extension (OrderId %oid%).';
$_['log_callback_captured'] = 'CMI callback: payment approved and captured (TransId: %transid%).';
$_['log_callback_preauthorized'] = 'CMI callback: payment pre-authorized (TransId: %transid%). Confirm it (Confirm in the CMI actions) to capture the funds; do not ship before.';
$_['log_callback_preauthorized_standard'] = 'CMI callback: payment pre-authorized (TransId: %transid%). Confirm it in the CMI back office to capture the funds; do not ship before.';
$_['log_callback_declined'] = 'CMI callback: payment declined (%error%, ProcReturnCode %code%).';
$_['log_callback_ignored'] = 'CMI callback ignored: it reports %result% (ProcReturnCode %code%) but the payment is already %state%.';
$_['log_callback_wrong_currency'] = 'CMI approved the payment in currency %currency%, not in the currency sent (%sent%). The payment was not accepted; check it in the CMI back office.';
$_['log_callback_wrong_amount'] = 'The amount approved by CMI (%amount%) is not the amount sent (%sent%). The payment was not accepted; check it in the CMI back office.';
$_['log_callback_after_cancel'] = 'CMI approved a payment for this order after it was cancelled. It was not captured: void it with Void in the CMI actions, or in the CMI back office (TransId: %transid%).';
$_['log_callback_double_payment'] = 'CMI approved a second payment for this order, which is already paid with OrderId %other%. It was not captured: void it with Void in the CMI actions, or in the CMI back office (TransId: %transid%).';
$_['log_return_declined'] = 'Payment declined on CMI\'s page (%error%, ProcReturnCode %code%).';
$_['log_return_not_captured'] = 'Payment approved on CMI (TransId: %transid%), but CMI\'s callback did not reach the shop, so CMI did not capture it: it is only pre-authorized. Confirm it (Confirm in the CMI actions) to capture the funds.';
$_['log_return_not_captured_standard'] = 'Payment approved on CMI (TransId: %transid%), but CMI\'s callback did not reach the shop, so CMI did not capture it: it is only pre-authorized. Capture it in the CMI back office.';
$_['log_confirmed'] = 'Pre-authorization confirmed and captured on CMI (TransId: %transid%).';
$_['log_voided'] = 'Pre-authorization voided on CMI (TransId: %transid%).';
$_['log_refunded'] = 'Refund of %amount% %currency%%order_amount% made on CMI (TransId: %transid%). Refunded in total: %refunded% of %total% %currency%.%reason%';
$_['log_refund_reason'] = 'Reason: %reason%';
$_['log_check_not_found'] = 'Check CMI: no transaction found on CMI for this order (the customer did not pay).';
$_['log_check_voided'] = 'Check CMI: the payment is voided on CMI (TransId: %transid%).';
$_['log_check_refunded'] = 'Check CMI: the payment is fully refunded on CMI (TransId: %transid%).';
$_['log_check_partly_refunded'] = 'Check CMI: the payment is partly refunded on CMI (%refunded% of %total% %currency%).';
$_['log_check_preauthorized'] = 'Check CMI: the payment is pre-authorized on CMI (AuthCode: %authcode%, TransId: %transid%). Confirm it to capture the funds; do not ship before.';
$_['log_check_captured'] = 'Check CMI: the payment is %label% on CMI (AuthCode: %authcode%, TransId: %transid%). The order can be shipped.';
$_['log_check_unknown_state'] = 'Check CMI: CMI did not report the payment state. Nothing was changed; please check the CMI back office.';
$_['log_check_declined'] = 'Check CMI: the payment was declined (ProcReturnCode: %code%, %error%).';
$_['log_check_pending_bank'] = 'Check CMI: the payment waits for the bank\'s confirmation (PN).';
$_['log_check_in_progress'] = 'Check CMI: the payment is in progress on CMI (NW).';
$_['log_check_reversal'] = 'Check CMI: CMI reports a reversal is required (R).';
$_['log_check_unexpected'] = 'Check CMI: unexpected answer from CMI (%answer%).';
$_['log_check_backoffice_refund'] = 'Check CMI: a refund of %amount% %currency% made in the CMI back office was recorded.';
$_['log_capture_failed'] = 'CMI did not capture the payment of OrderId %oid% (it is still pre-authorized on CMI): the order is back to "Pre-authorized". Confirm or void it from the CMI actions.';
$_['log_auto_unreachable'] = 'Automatic check: CMI could not be reached (%error%).';
$_['log_customer_cancelled'] = 'The customer clicked Cancel on CMI\'s payment page.';
$_['log_customer_cancel_refused'] = 'The customer clicked Cancel on CMI\'s payment page, but CMI shows a payment for this order, or its status could not be checked (%status%). Nothing was changed.';

// Results of the CMI actions
$_['msg_already_confirmed'] = 'This payment is already confirmed.';
$_['msg_already_cancelled'] = 'This payment is already cancelled.';
$_['msg_not_preauthorized'] = 'Only a pre-authorized CMI payment can be confirmed.';
$_['msg_void_not_preauthorized'] = 'Only a pre-authorized CMI payment can be voided. A confirmed payment must be refunded.';
$_['msg_refund_not_captured'] = 'Only a confirmed CMI payment can be refunded. A pre-authorization must be voided.';
$_['msg_refund_amount_unknown'] = 'The amount charged by CMI was not recorded for this older order, so the refund cannot be calculated. Please refund it from the CMI back office.';
$_['msg_refund_invalid'] = 'Invalid refund amount.';
$_['msg_refund_exceeded'] = 'The refund (%amount% %currency%) is more than the remaining balance (%remaining% %currency%).';
$_['msg_refund_out_of_sync'] = 'CMI shows %cmi% %currency% already refunded, but only %recorded% %currency% is recorded here: a refund was probably made in the CMI back office. Click Check CMI to update the order, then refund the remaining balance.';
$_['msg_confirm_refused'] = 'CMI refused to confirm the payment.%error%';
$_['msg_void_refused'] = 'CMI refused to void the payment.%error%';
$_['msg_refund_refused'] = 'CMI refused the refund.%error%';
$_['msg_api_not_configured'] = 'The CMI API is not configured (Complete Kit with API URL, username and password).';
$_['msg_api_unreachable'] = 'The CMI API could not be reached, nothing was changed: %error%';
$_['msg_check_failed'] = 'Could not check the payment with CMI: %error%';
$_['msg_check_not_found'] = 'No transaction found on CMI: the customer did not pay.';
$_['msg_verification_failed'] = 'Could not verify the payment with CMI, so nothing was sent: %error%';
$_['msg_oid_not_found'] = 'OrderId %oid% was not found in the CMI back office. Nothing was sent to CMI.';
$_['msg_oid_unverified'] = 'The CMI transaction of OrderId %oid% cannot be matched to this order (no payment confirmation or amount was recorded). Nothing was sent to CMI; please manage it from the CMI back office.';
$_['msg_oid_foreign'] = 'OrderId %oid% exists in the CMI back office but belongs to another payment, not to this order. Nothing was sent to CMI.';
$_['msg_guard_not_preauthorized'] = 'CMI shows no active pre-authorization for this order, so it cannot be confirmed or voided.%updated%';
$_['msg_guard_already_captured'] = 'This payment is already captured on CMI. Refund it instead.%updated%';
$_['msg_guard_not_captured'] = 'This payment is not captured on CMI, so it cannot be refunded. Void the pre-authorization instead.%updated%';
$_['msg_guard_voided'] = 'This payment is already voided on CMI.%updated%';
$_['msg_guard_unknown_state'] = 'CMI did not report the payment state, so nothing was sent. Please check the order in the CMI back office.%updated%';
$_['msg_order_updated_to_match'] = 'The order was updated to match CMI.';
$_['msg_in_progress'] = 'Another operation is in progress on this payment. Please try again in a moment.';

// GDPR export (OpenCart 4)
$_['gdpr_heading'] = 'Card payments (CMI)';
$_['gdpr_intro'] = 'The card payments of your orders, as recorded by the shop. Only the last 4 digits of the card are kept.';
$_['gdpr_order'] = 'Order';
$_['gdpr_oid'] = 'CMI OrderId';
$_['gdpr_state'] = 'State';
$_['gdpr_amount'] = 'Amount charged';
$_['gdpr_amount_order'] = 'Order amount';
$_['gdpr_refunded'] = 'Refunded';
$_['gdpr_card'] = 'Card';
$_['gdpr_date'] = 'Date';
