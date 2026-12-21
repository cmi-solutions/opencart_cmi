<?php
/**
 * CMI payment extension for OpenCart 4: what differs from OpenCart 3.
 *
 * @license GPL-3.0-or-later
 */
namespace Cmi;

class Platform
{
    /**
     * Events: trigger => action. OpenCart 4.0.2.x names model events "route/method", 4.1
     * "route.method": both are registered, only one fires.
     */
    const EVENTS = array(
        'admin/view/sale/order_list/after' => 'extension/cmi/payment/cmi.eventOrderList',
        // GDPR: the customer's CMI payments in the data export, card data removed with the customer.
        'admin/model/customer/gdpr/editStatus/before' => 'extension/cmi/payment/cmi.eventGdprStatus',
        'admin/model/customer/gdpr.editStatus/before' => 'extension/cmi/payment/cmi.eventGdprStatus',
        'admin/view/mail/gdpr_export/after' => 'extension/cmi/payment/cmi.eventGdprExport',
        'catalog/model/account/customer/deleteCustomer/before' => 'extension/cmi/payment/cmi.eventGdprDelete',
        'catalog/model/account/customer.deleteCustomer/before' => 'extension/cmi/payment/cmi.eventGdprDelete',
    );

    /** OpenCart's cron job that runs the automatic checks (System > Maintenance > Cron Jobs). */
    const CRON_CODE = 'cmi_payment';
    const CRON_ACTION = 'extension/cmi/payment/cmi.scheduled';
}
