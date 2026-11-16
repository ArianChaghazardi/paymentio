/**
 * Paymentio Frontend Checkout JavaScript
 *
 * @package Paymentio
 * @author Arian Chaghazardi
 */

(function ($) {
    'use strict';

    /**
     * Unblock stuck checkout when navigating back (bfcache / history traversal)
     */
    function unblockStuckCheckout() {
        var $form = $('form.checkout, form#order_review, .woocommerce-checkout');
        if ($form.length) {
            $form.removeClass('processing');
            $form.removeData('blockUI.isBlocked');
            if (typeof $form.unblock === 'function') {
                $form.unblock();
            }
        }

        // Remove leftover blockUI overlays
        $('.blockUI, .blockOverlay, .blockMsg, .blockElement').remove();

        // Re-enable place order button
        $('#place_order, .woocommerce-checkout button[type="submit"]')
            .prop('disabled', false)
            .removeClass('disabled')
            .css({
                'pointer-events': '',
                'opacity': ''
            });

        // Restore selected subgateway badge state
        restoreSelectedSubgateway();

        // Let WooCommerce re-sync fragments and nonces
        $(document.body).trigger('update_checkout');
    }

    /**
     * Set active badge card and sync radio input
     */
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

    /**
     * Restore selected subgateway from sessionStorage or default checked radio
     */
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

    // 1. Listen for browser back/forward cache navigation (bfcache)
    window.addEventListener('pageshow', function (event) {
        if (event.persisted) {
            unblockStuckCheckout();
        } else {
            setTimeout(function () {
                if (window.jQuery && window.jQuery.active === 0) {
                    var $ = window.jQuery;
                    if ($('form.checkout').hasClass('processing') || $('.blockUI').length > 0) {
                        unblockStuckCheckout();
                    }
                }
            }, 150);
        }
    });

    // 2. Listen for tab focus or visibility change
    document.addEventListener('visibilitychange', function () {
        if (document.visibilityState === 'visible') {
            setTimeout(function () {
                if (window.jQuery && window.jQuery.active === 0) {
                    var $ = window.jQuery;
                    if ($('form.checkout').hasClass('processing') || $('.blockUI').length > 0) {
                        unblockStuckCheckout();
                    }
                }
            }, 200);
        }
    });

    // 3. Document ready handlers
    $(document).ready(function () {
        restoreSelectedSubgateway();

        // Safety watchdog: if user clicks place_order and no AJAX is active after 9s
        $(document).on('click', '#place_order', function () {
            window._paymentio_checkout_clicked = Date.now();
            setTimeout(function () {
                if (window._paymentio_checkout_clicked && (Date.now() - window._paymentio_checkout_clicked >= 9000)) {
                    if (window.jQuery && window.jQuery.active === 0) {
                        var $ = window.jQuery;
                        if ($('form.checkout').hasClass('processing') || $('.blockUI').length > 0) {
                            unblockStuckCheckout();
                        }
                    }
                }
            }, 10000);
        });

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

        $(document.body).on('updated_checkout checkout_error', function () {
            restoreSelectedSubgateway();
        });
    });

})(jQuery);
