/*
 * CMI payment extension for OpenCart 4: "Confirm order" asks the shop for the signed payment
 * form, then posts it to CMI's secure payment page.
 */
(function ($) {
    'use strict';

    $(document).off('click.cmi', '#cmi-payment #button-confirm').on('click.cmi', '#cmi-payment #button-confirm', function () {
        var button = $(this);
        var error = $('#cmi-error');

        error.hide().text('');
        button.prop('disabled', true).addClass('disabled');

        function reset(message) {
            error.text(message || button.data('error')).show();
            button.prop('disabled', false).removeClass('disabled');
        }

        $.ajax({
            url: button.data('send'),
            type: 'post',
            dataType: 'json',
            cache: false
        }).done(function (json) {
            if (json.redirect) {
                window.location = json.redirect;
                return;
            }
            if (json.error || !json.action || !json.fields) {
                reset(json.error);
                return;
            }
            var form = $('<form method="post" accept-charset="UTF-8" style="display: none;"></form>').attr('action', json.action);
            $.each(json.fields, function (name, value) {
                form.append($('<input type="hidden"/>').attr('name', name).val(value));
            });
            $('body').append(form);
            form.trigger('submit');
        }).fail(function () {
            reset();
        });
    });
}(jQuery));
