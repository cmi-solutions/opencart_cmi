<?php
// Texts shared with the admin (payment history, order history comments)
include DIR_EXTENSION . 'cmi/system/library/cmi/i18n/en-gb.php';

// Checkout
$_['text_title'] = 'Credit card (CMI)';
$_['text_secure'] = 'You will be redirected to CMI\'s secure payment page to pay by card (Visa, Mastercard, Maestro, CMI).';
$_['text_testmode'] = 'Test mode: payments go to CMI\'s test platform and no card is charged.';
$_['text_redirecting'] = 'Redirecting to CMI\'s secure payment page…';
$_['button_confirm'] = 'Confirm order';
$_['error_session'] = 'Your session has expired. Please go through the checkout again.';
$_['error_unavailable'] = 'This payment method is not available.';
$_['error_generic'] = 'The payment could not be started. Please try again.';
$_['error_name'] = 'To pay by card with CMI, please enter your first and last name in Latin letters in your payment address (for example: Mohamed Alami).';
$_['error_currency'] = 'Card payment in %s is temporarily unavailable. Please choose another currency or contact the shop.';

// Result page
$_['text_home'] = 'Home';
$_['text_order_reference'] = 'Order #%s';
$_['text_contact'] = 'If you have a question, please contact us.';
$_['button_retry'] = 'Try again';
$_['button_refresh'] = 'Refresh';
$_['button_continue'] = 'Continue shopping';
$_['result_title_declined'] = 'Payment declined';
$_['result_text_declined'] = 'Your payment was declined by the bank, so your order was not placed and nothing was charged. You can try again, with the same card or another one.';
$_['result_title_cancelled'] = 'Payment cancelled';
$_['result_text_cancelled'] = 'You cancelled the payment, so your order was not placed. Your cart is kept: you can try again whenever you want.';
$_['result_title_confirming'] = 'Payment being confirmed';
$_['result_text_confirming'] = 'CMI accepted your payment and we are confirming it. This page refreshes in a few seconds; please do not pay again.';
$_['result_title_pending'] = 'Payment not received yet';
$_['result_text_pending'] = 'We have not received the result of your payment yet. If you paid, your order will be confirmed shortly and you will receive an e-mail; please do not pay again. If you did not pay, you can try again.';
$_['result_title_closed'] = 'Payment cancelled';
$_['result_text_closed'] = 'The payment of this order was cancelled or refunded.';
$_['result_title_unreadable'] = 'Payment result unavailable';
$_['result_text_unreadable'] = 'Your payment result could not be read. If you paid, your order will be updated shortly and you will receive an e-mail; otherwise please contact us.';
