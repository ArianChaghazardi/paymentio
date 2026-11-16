/**
 * Paymentio Frontend Checkout JavaScript
 *
 * @package Paymentio
 * @author Arian Chaghazardi
 */

jQuery(document).ready(function ($) {
    'use strict';

    function setActiveBadge($card) {
        if (!$card || !$card.length) {
            return;
        }
        $('.paymentio-badge-card').removeClass('active');
        $card.addClass('active');

        var $radio = $card.find('input[type="radio"]');
        if ($radio.length) {
            if (!$radio.prop('checked')) {
                $radio.prop('checked', true);
            }
            var val = $radio.val();
            if (val) {
                sessionStorage.setItem('paymentio_selected_subgateway', val);
            }
        }
    }

    function restoreSelectedSubgateway() {
        var saved = sessionStorage.getItem('paymentio_selected_subgateway');
        var $target = null;
        if (saved) {
            $target = $('.paymentio-badge-card input[type="radio"][value="' + saved + '"]').closest('.paymentio-badge-card');
        }
        if (!$target || !$target.length) {
            var $checked = $('.paymentio-badge-card input[type="radio"]:checked');
            if ($checked.length) {
                $target = $checked.closest('.paymentio-badge-card');
            } else {
                $target = $('.paymentio-badge-card').first();
            }
        }
        if ($target && $target.length) {
            setActiveBadge($target);
        }
    }

    $(document).on('click', '.paymentio-badge-card', function (e) {
        var $card = $(this);
        setActiveBadge($card);
        var $radio = $card.find('input[type="radio"]');
        $radio.trigger('change');
    });

    $(document).on('change', '.paymentio-badge-card input[type="radio"]', function () {
        var $card = $(this).closest('.paymentio-badge-card');
        setActiveBadge($card);
    });

    $(document.body).on('updated_checkout', function () {
        restoreSelectedSubgateway();
    });

    restoreSelectedSubgateway();
});
