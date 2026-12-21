/*
 * CMI payment extension for OpenCart: the CMI actions of the order page and of the orders list.
 * License: GPL-3.0-or-later
 */
(function ($) {
  'use strict';

  if (!$ || window.CMI_ADMIN_LOADED) {
    return;
  }
  window.CMI_ADMIN_LOADED = true;

  function escapeHtml(value) {
    return String(value === undefined || value === null ? '' : value)
      .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;')
      .replace(/"/g, '&quot;').replace(/'/g, '&#39;');
  }

  function post(url, data) {
    return $.ajax({ url: url, type: 'post', dataType: 'json', data: data, cache: false });
  }

  /** Asks CMI's pre-authorization age before Confirm: an old one may be refused by the bank. */
  function confirmQuestion(url, orderId, question) {
    var deferred = $.Deferred();
    post(url, { order_id: orderId, cmi_action: 'preauth_info' }).done(function (json) {
      deferred.resolve(json && json.message ? json.message : question);
    }).fail(function () {
      deferred.resolve(question);
    });
    return deferred.promise();
  }

  function ask(url, orderId, action, question) {
    if (action === 'confirm') {
      return confirmQuestion(url, orderId, question).then(function (text) {
        return window.confirm(text);
      });
    }
    return $.Deferred().resolve(!question || window.confirm(question)).promise();
  }

  function userToken() {
    var match = /[?&]user_token=([^&#]+)/.exec(window.location.search);
    return match ? decodeURIComponent(match[1]) : '';
  }

  // ── Order page ────────────────────────────────────────────────────────────

  function panelMessage($panel, type, text, warning) {
    var html = '';
    if (text) {
      html += '<div class="alert alert-' + type + ' alert-dismissible"><button type="button" class="close" data-dismiss="alert">&times;</button>' + escapeHtml(text) + '</div>';
    }
    if (warning) {
      html += '<div class="alert alert-warning">' + escapeHtml(warning) + '</div>';
    }
    $panel.find('.cmi-message').first().html(html);
  }

  function reloadHistory(orderId) {
    var $history = $('#history');
    var token = userToken();
    if ($history.length && token) {
      $history.load('index.php?route=sale/order/history&user_token=' + encodeURIComponent(token) + '&order_id=' + encodeURIComponent(orderId));
    }
  }

  $(document).on('click', '.cmi-panel [data-cmi-action]', function (event) {
    event.preventDefault();
    var $button = $(this);
    var $panel = $button.closest('.cmi-panel');
    var url = $panel.attr('data-action-url');
    var orderId = $panel.attr('data-order-id');
    var action = $button.attr('data-cmi-action');
    var $texts = $panel.find('.cmi-texts');
    var data = { order_id: orderId, cmi_action: action };
    if (action === 'refund') {
      data.amount = $panel.find('[data-cmi-field="amount"]').val() || '';
      data.reason = $panel.find('[data-cmi-field="reason"]').val() || '';
    }
    ask(url, orderId, action, $button.attr('data-cmi-question')).then(function (yes) {
      if (!yes) {
        return;
      }
      var $buttons = $panel.find('[data-cmi-action]');
      $buttons.prop('disabled', true);
      panelMessage($panel, 'info', $texts.attr('data-working'));
      post(url, data).done(function (json) {
        var $new = $panel;
        if (json.panel) {
          $new = $(json.panel);
          $panel.replaceWith($new);
        } else {
          $buttons.prop('disabled', false);
        }
        panelMessage($new, json.success ? 'success' : 'danger', json.message, json.warning);
        if (json.success && action !== 'preauth_info') {
          reloadHistory(orderId);
        }
      }).fail(function () {
        $buttons.prop('disabled', false);
        panelMessage($panel, 'danger', $texts.attr('data-error'));
      });
    });
  });

  // ── Orders list ───────────────────────────────────────────────────────────

  var LIST = window.CMI_LIST;
  if (!LIST || !LIST.rows) {
    return;
  }
  var T = LIST.text || {};
  var ICONS = { confirm: 'fa-check', void: 'fa-ban', refund: 'fa-undo', check: 'fa-refresh' };
  var CLASSES = { confirm: 'btn-success', void: 'btn-danger', refund: 'btn-warning', check: 'btn-default' };
  var LABELS = { confirm: T.button_confirm, void: T.button_void, refund: T.button_refund, check: T.button_check };
  var QUESTIONS = { confirm: T.text_confirm_confirm, void: T.text_confirm_void };

  function cellHtml(row) {
    var html = '<span class="label label-' + escapeHtml(row.class || 'default') + '">' + escapeHtml(row.label) + '</span>';
    html += '<div class="cmi-oid"><small class="text-muted">' + escapeHtml(row.oid) + '</small></div>';
    if (row.actions && row.actions.length) {
      html += '<div class="btn-group cmi-list-actions">';
      for (var i = 0; i < row.actions.length; i++) {
        var action = row.actions[i];
        html += '<button type="button" class="btn btn-xs ' + CLASSES[action] + '" data-cmi-list-action="' + action + '" data-order-id="' + escapeHtml(row.order_id) + '" title="' + escapeHtml(LABELS[action]) + '" data-toggle="tooltip"><i class="fa ' + ICONS[action] + '"></i></button>';
      }
      html += '</div>';
    }
    return html;
  }

  function addColumn() {
    var $table = $('#form-order table').first();
    if (!$table.length || $table.data('cmi-column')) {
      return;
    }
    $table.data('cmi-column', true);
    $table.find('thead tr').each(function () {
      $(this).children('td, th').last().before('<td class="text-left cmi-column">' + escapeHtml(T.column_cmi) + '</td>');
    });
    $table.find('tbody tr').each(function () {
      var $row = $(this);
      var $cells = $row.children('td');
      if ($cells.length === 1 && $cells.attr('colspan')) {
        $cells.attr('colspan', parseInt($cells.attr('colspan'), 10) + 1);
        return;
      }
      var orderId = $row.find('input[name="selected[]"]').val();
      var row = orderId ? LIST.rows[orderId] : null;
      $cells.last().before('<td class="text-left cmi-column">' + (row ? cellHtml(row) : '') + '</td>');
    });
    if ($.fn.tooltip) {
      $table.find('.cmi-list-actions [data-toggle="tooltip"]').tooltip({ container: 'body' });
    }
  }

  var $modal = null;

  function refundModal(row) {
    if (!$modal) {
      $modal = $(
        '<div class="modal fade" id="cmi-refund-modal" tabindex="-1" role="dialog"><div class="modal-dialog" role="document"><div class="modal-content">' +
        '<div class="modal-header"><button type="button" class="close" data-dismiss="modal">&times;</button><h4 class="modal-title">' + escapeHtml(T.text_refund_title) + '</h4></div>' +
        '<div class="modal-body"><div class="cmi-modal-message"></div>' +
        '<div class="form-group"><label for="cmi-modal-amount">' + escapeHtml(T.entry_refund_amount) + ' <span class="cmi-modal-currency"></span></label><input type="text" class="form-control" id="cmi-modal-amount" inputmode="decimal" /><p class="help-block">' + escapeHtml(T.help_refund_amount) + ' <span class="cmi-modal-remaining"></span></p></div>' +
        '<div class="form-group"><label for="cmi-modal-reason">' + escapeHtml(T.entry_refund_reason) + '</label><input type="text" class="form-control" id="cmi-modal-reason" maxlength="255" /></div>' +
        '</div><div class="modal-footer"><button type="button" class="btn btn-default" data-dismiss="modal">' + escapeHtml(T.button_close) + '</button><button type="button" class="btn btn-warning cmi-modal-submit"><i class="fa fa-undo"></i> ' + escapeHtml(T.button_refund) + '</button></div>' +
        '</div></div></div>'
      ).appendTo('body');
    }
    $modal.find('.cmi-modal-message').empty();
    $modal.find('#cmi-modal-amount').val('').attr('placeholder', row.remaining || '');
    $modal.find('#cmi-modal-reason').val('');
    $modal.find('.cmi-modal-currency').text(row.currency ? '(' + row.currency + ')' : '');
    $modal.find('.cmi-modal-remaining').text(row.remaining ? (T.text_remaining + ': ' + row.remaining + ' ' + (row.currency || '')) : '');
    $modal.find('.cmi-modal-submit').prop('disabled', false).off('click').on('click', function () {
      var $submit = $(this);
      if (T.text_confirm_refund && !window.confirm(T.text_confirm_refund)) {
        return;
      }
      $submit.prop('disabled', true);
      $modal.find('.cmi-modal-message').html('<div class="alert alert-info">' + escapeHtml(T.text_working) + '</div>');
      post(LIST.actionUrl, {
        order_id: row.order_id,
        cmi_action: 'refund',
        amount: $modal.find('#cmi-modal-amount').val() || '',
        reason: $modal.find('#cmi-modal-reason').val() || ''
      }).done(function (json) {
        if (json.success) {
          $modal.modal('hide');
          finish(json);
        } else {
          $submit.prop('disabled', false);
          $modal.find('.cmi-modal-message').html('<div class="alert alert-danger">' + escapeHtml(json.message) + '</div>');
        }
      }).fail(function () {
        $submit.prop('disabled', false);
        $modal.find('.cmi-modal-message').html('<div class="alert alert-danger">' + escapeHtml(T.error_request) + '</div>');
      });
    });
    $modal.modal('show');
  }

  function finish(json) {
    var text = json.message || '';
    if (json.warning) {
      text += '\n\n' + json.warning;
    }
    if (text) {
      window.alert(text);
    }
    if (json.success) {
      window.location.reload();
    }
  }

  $(document).on('click', '[data-cmi-list-action]', function (event) {
    event.preventDefault();
    var $button = $(this);
    var action = $button.attr('data-cmi-list-action');
    var row = LIST.rows[$button.attr('data-order-id')];
    if (!row) {
      return;
    }
    if ($.fn.tooltip) {
      $button.tooltip('hide');
    }
    if (action === 'refund') {
      refundModal(row);
      return;
    }
    ask(LIST.actionUrl, row.order_id, action, QUESTIONS[action]).then(function (yes) {
      if (!yes) {
        return;
      }
      var $group = $button.closest('.cmi-list-actions').find('button').prop('disabled', true);
      $button.find('i').attr('class', 'fa fa-spinner fa-spin');
      post(LIST.actionUrl, { order_id: row.order_id, cmi_action: action }).done(function (json) {
        $group.prop('disabled', false);
        $button.find('i').attr('class', 'fa ' + ICONS[action]);
        finish(json);
      }).fail(function () {
        $group.prop('disabled', false);
        $button.find('i').attr('class', 'fa ' + ICONS[action]);
        window.alert(T.error_request);
      });
    });
  });

  $(addColumn);
})(window.jQuery);
