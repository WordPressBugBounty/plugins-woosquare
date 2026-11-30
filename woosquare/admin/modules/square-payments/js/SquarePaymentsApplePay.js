(function($) {
    'use strict';
    const Apay_appId = squareapplepay_params.application_id;
    const Apay_location_id = squareapplepay_params.lid;

    function parseMoneyAmount(rawValue) {
        if (!rawValue) {
            return null;
        }
        var numeric = parseFloat(rawValue.toString().replace(/[^\d.-]/g, ''));
        if (!isFinite(numeric)) {
            return null;
        }
        return numeric.toFixed(2);
    }

    function getApplePayCheckoutBranch() {
        if (jQuery('form.wc-block-checkout__form').length > 0) {
            return 'block_checkout';
        }
        if (jQuery('form.checkout.woocommerce-checkout').length > 0) {
            return 'classic_checkout';
        }
        if (jQuery('body').hasClass('single-product')) {
            return 'single_product';
        }
        if (jQuery('body').hasClass('woocommerce-cart')) {
            return 'cart';
        }
        return 'unknown';
    }

    function getApplePayTotalAmount() {
        var total_price = null;
        var branch = getApplePayCheckoutBranch();

        if (branch === 'block_checkout' || branch === 'cart') {
            var footerTotal = document.querySelector('.wc-block-components-totals-footer-item .wc-block-formatted-money-amount');
            total_price = parseMoneyAmount(footerTotal ? footerTotal.textContent : '') || parseMoneyAmount(squareapplepay_params.order_total);
        } else if (branch === 'classic_checkout') {
            var classicTotal = document.querySelector('#order_review tr.order-total .woocommerce-Price-amount');
            total_price = parseMoneyAmount(classicTotal ? classicTotal.textContent : '') || parseMoneyAmount(squareapplepay_params.order_total);
        } else if (branch === 'single_product') {
            if (jQuery('.variations_form').length > 0) {
                var variation_price_element = jQuery('.woocommerce-variation-price ins .woocommerce-Price-amount bdi');
                if (variation_price_element.length > 0) {
                    total_price = parseMoneyAmount(variation_price_element.first().text());
                } else {
                    total_price = parseMoneyAmount(jQuery('.woocommerce-variation-price .woocommerce-Price-amount bdi').first().text());
                }
                if (total_price !== null) {
                    total_price = (parseFloat(total_price) * (parseFloat(jQuery('.qty').val()) || 1)).toFixed(2);
                }
            } else {
                total_price = ((parseFloat(squareapplepay_params.get_price) || 0) * (parseFloat(jQuery('.qty').val()) || 1)).toFixed(2);
            }
        }

        return total_price;
    }

    var applePayInstance = null;
    var applePayPaymentRequest = null;
    var applePayLastAmount = null;
    var applePayRefreshing = false;
    var applePayRefreshPending = false;
    var applePayTokenizing = false;
    var applePayInitTimer = null;

    function isApplePaySelected() {
        var id = 'square_apple_pay' + squareapplepay_params.sandbox;
        if (jQuery("input[name=radio-control-wc-payment-method-options]:checked").val() === id) {
            return true;
        }
        return jQuery('.woocommerce-checkout-payment .input-radio:checked').val() === id;
    }

    function bindApplePayClickHandler() {
        var applePayButton = document.getElementById('apple-pay-button');
        if (!applePayButton || applePayButton.dataset.woosquareApayBound === '1') {
            return;
        }
        applePayButton.dataset.woosquareApayBound = '1';
        applePayButton.addEventListener('click', async function(event) {
            event.preventDefault();
            if (applePayTokenizing || !applePayInstance) {
                return;
            }
            applePayTokenizing = true;
            try {
                await tokenize(applePayInstance);
            } catch (e) {
                // Square surfaces tokenization errors to the shopper.
            } finally {
                applePayTokenizing = false;
            }
        });
    }

    function scheduleInitializeApplePay(payments, delayMs) {
        clearTimeout(applePayInitTimer);
        applePayInitTimer = setTimeout(function() {
            var expressPage = jQuery('body').hasClass('single-product') || jQuery('body').hasClass('woocommerce-cart');
            if (isApplePaySelected() || expressPage) {
                initializeApplePay(payments);
            }
        }, delayMs || 300);
    }

    function express_checkout_init_apple(payments) {
        var style = 'style="-apple-pay-button-style:' + squareapplepay_params.ewallet_button_color + ';"'

        $('#apple-pay-button').remove();
        applePayInstance = null;
        applePayPaymentRequest = null;
        applePayLastAmount = null;
        $('.apple-pay-button-psingle-product').html('<div id="apple-pay-button" ' + style + ' class="apple-pay-button-single-product"></div>');
        $('.wc-block-cart__payment-options.wp-block-woocommerce-cart-express-payment-block').after('<div id="apple-pay-button" ' + style + ' class="apple-pay-button-single-product"></div>');
        scheduleInitializeApplePay(payments, 500);
    }

    async function tokenize(paymentMethod) {
        const tokenResult = await paymentMethod.tokenize();
        if (tokenResult.status === 'OK') {
            showLoader();
            // Check if we are on the single product page or cart page
            if ($('body').hasClass('single-product') || $('body').hasClass('woocommerce-cart')) {
                var product_id = jQuery('.single_add_to_cart_button').val(); // Get product ID
                var variation_id = jQuery('input[name="variation_id"]').val(); // Get the selected variation ID
                var quantity = jQuery('.qty').val() || 1; // Get quantity or default to 1

                // Ensure variation_id is available (for variable products)
                if (variation_id) {
                    var product_id = jQuery('input[name="product_id"]').val(); // Get the main product ID
                }
               

                // Make the AJAX request to create the order and process payment
                jQuery.ajax({
                    url: '/wp-admin/admin-ajax.php',
                    method: 'POST',
                    data: {
                        action: 'create_order_and_process_payment',
                        square_nonce: tokenResult.token, // Square token
                        product_id: product_id,
                        variation_id: variation_id, // Pass the variation ID
                        quantity: quantity,
                        _payid: 'square_apple_pay'+squareapplepay_params.sandbox,
                        square_pay_nonce: squareapplepay_params.square_pay_nonce, // Pass the security nonce
                    },
                success: function(response) {
                    if (response.success) {
                        hideLoader();
                        window.location.href = response.data.redirect_url;
                    } else {
                        hideLoader();
                    }
                },
                error: function(err) {
                    hideLoader();
                }
                });
            } else {
                var $form = jQuery('form.woocommerce-checkout, form.wc-block-checkout__form, form#order_review');
                var selectedPay = jQuery("input[name=radio-control-wc-payment-method-options]:checked").val();
                $form.find('.square-nonce').remove();
                $form.append('<input type="hidden" class="square-nonce" name="square_nonce" value="' + tokenResult.token + '" />');
                if (selectedPay == 'square_apple_pay' + squareapplepay_params.sandbox) {
                    jQuery(".wc-block-components-checkout-place-order-button").trigger("click");
                } else {
                    $form.submit();
                }
                hideLoader();
            }

        } else if (String(tokenResult.status || '').toUpperCase() === 'CANCEL') {
            return;
        } else {
            let errorMessage = tokenResult.status;
            if (tokenResult.errors) {
                errorMessage += tokenResult.errors;
            }
            throw new Error(errorMessage);
        }
    }


    async function initializeApplePay(payments) {
        if (applePayTokenizing || !document.getElementById('apple-pay-button')) {
            return;
        }

        var total = getApplePayTotalAmount();
        if (total === null) {
            return;
        }
        total = total.toString().replace(/,/g, '');

        if (applePayInstance && applePayPaymentRequest && typeof applePayPaymentRequest.update === 'function') {
            if (applePayLastAmount !== total) {
                applePayPaymentRequest.update({
                    total: {
                        amount: total,
                        label: 'Total'
                    }
                });
                applePayLastAmount = total;
            }
            bindApplePayClickHandler();
            return;
        }

        if (applePayRefreshing) {
            applePayRefreshPending = true;
            return;
        }
        applePayRefreshing = true;
        try {
            applePayPaymentRequest = payments.paymentRequest({
                countryCode: squareapplepay_params.country_code,
                currencyCode: squareapplepay_params.currency_code,
                total: {
                    amount: total,
                    label: 'Total'
                }
            });
            applePayInstance = await payments.applePay(applePayPaymentRequest);
            applePayLastAmount = total;
            bindApplePayClickHandler();
        } catch (e) {
            applePayInstance = null;
            applePayPaymentRequest = null;
            applePayLastAmount = null;
        } finally {
            applePayRefreshing = false;
            if (applePayRefreshPending) {
                applePayRefreshPending = false;
                initializeApplePay(payments);
            }
        }
    }

    function showLoader() {
        $('body').block({
            message: null, // Use default spinner
            overlayCSS: {
                background: '#fff',
                opacity: 0.6
            }
        });
    }

    // Function to hide loader
    function hideLoader() {
        $('body').unblock(); // Unblock the loader
    }

    // Helper method for displaying the Payment Status on the screen.
    // status is either SUCCESS or FAILURE;
    function displayPaymentResults(status) {
        const statusContainer = document.getElementById(
            'payment-status-container'
        );
        if (status === 'SUCCESS') {
            statusContainer.classList.remove('is-failure');
            statusContainer.classList.add('is-success');
        } else {
            statusContainer.classList.remove('is-success');
            statusContainer.classList.add('is-failure');
        }

        statusContainer.style.visibility = 'visible';
    }

    document.addEventListener('DOMContentLoaded', async function() {
        if (!window.Square) {
            throw new Error('Square.js failed to load properly');
        }
        const payments = window.Square.payments(Apay_appId, Apay_location_id);

        scheduleInitializeApplePay(payments, 500);

        jQuery(document.body).on('updated_checkout', function() {
            scheduleInitializeApplePay(payments, 300);
        });

        jQuery(document.body).on('change', 'input[name=radio-control-wc-payment-method-options], .woocommerce-checkout-payment .input-radio', function() {
            scheduleInitializeApplePay(payments, 300);
        });

        // Check if we are on the single product page
        if ($('body').hasClass('single-product') || $('body').hasClass('woocommerce-cart')) {
            if (!$('#apple-pay-button').length) {
                $('.single_add_to_cart_button').after('<div id="apple-pay-button"></div>');
            }

            scheduleInitializeApplePay(payments, 500);

            // Flag to prevent multiple executions of the same event
            let isEventTriggered = false;

            // Function to handle the quantity change
            function handleQuantityChange() {
                var oldValueapl = $(this).data('oldValueaplcart');
                var newValueapl = $(this).val();

            // Only execute if the new value differs from the old value
            if (newValueapl !== oldValueapl && !isEventTriggered) {
                isEventTriggered = true; // Set the flag to true to prevent further executions

                // Clear any previously set timeouts to avoid multiple inits
                    clearTimeout(window.expressCheckoutTimeoutapple);

                // Reinitialize the Apple Pay button after a delay (800ms)
                window.expressCheckoutTimeoutapple = setTimeout(function() {
                    express_checkout_init_apple(payments);

                    isEventTriggered = false; // Reset the flag after the event is processed
                }, 800);
                }
            }

            // Store the old value when the input is focused
            $('body').on('focus', '.wc-block-components-quantity-selector__input', function() {
                $(this).data('oldValueaplcart', $(this).val());
            });

            // Set up a MutationObserver to watch for changes in the DOM
            let observerTimeout = null;
            var observer = new MutationObserver(function(mutations) {
                mutations.forEach(function(mutation) {
                    // Clear previous observer timeout if any
                    clearTimeout(observerTimeout);

                    observerTimeout = setTimeout(function() {
                        if (mutation.addedNodes.length) {
                            $(mutation.addedNodes).each(function() {
                                if (typeof this.textContent === 'string' && this.textContent.match(/Quantity/)) {
                                    setTimeout(function() {
                                        express_checkout_init_apple(payments);
                                    }, 1000); // Shortened timeout for express checkout

                                    // Reattach the event listener to the input field, only if not already attached
                                    $('.wc-block-components-quantity-selector__input').each(function() {
                                        if (!$(this).data('event-attached')) {
                                            $(this).data('event-attached', true);
                                            $(this).off('input change').on('input change', handleQuantityChange);
                                        }
                                    });
                                }
                            });
                        }
                    }, 300); // Debounced the mutation to 300ms
                });
            });

            // Start observing changes to the body
            observer.observe(document.body, {
                childList: true,
                subtree: true
            });

            // Initial binding for quantity input (in case the element is already present)
            $('.wc-block-components-quantity-selector__input').on('input change', function(event) {
                // Ensure the event is triggered only if the user is interacting with the quantity input
                var $input = $(event.target);
                var oldValueapl = $input.data('oldValueaplcart');
                var newValueapl = $input.val();

                // Only trigger the event if the value has actually changed
                if (newValueapl !== oldValueapl) {
                    handleQuantityChange.call(this);
                }
            });

            // To ensure we're catching updates even if the input is added later
            setInterval(function() {
                $('.wc-block-components-quantity-selector__input').each(function() {
                    if (!$(this).data('event-attached')) {
                        $(this).data('event-attached', true);
                        $(this).on('input change', function(event) {
                            var $input = $(event.target);
                            var oldValueapl = $input.data('oldValueaplcart');
                            var newValueapl = $input.val();

                            // Only trigger the event if the value has actually changed
                            if (newValueapl !== oldValueapl) {
                                handleQuantityChange.call(this);
                            }
                        });
                    }
                });
            }, 2000); // Checks every 2 seconds (reduced from 4 seconds)

            $('body').on('focus', '.qty', function() {
                $(this).data('oldValueapl', $(this).val());
            });

            jQuery('.qty').prop('disabled', true);
            $('body').on('keyup paste input', '.qty', function() {
                var oldValueapl = $(this).data('oldValueapl');
                var newValueapl = $(this).val();
                if (newValueapl !== oldValueapl) {
                    // Clear any previously set timeouts to avoid multiple inits
                    clearTimeout(window.expressCheckoutTimeoutapple);

                    // Reinitialize the Apple Pay button after a delay (500ms)
                    window.expressCheckoutTimeoutapple = setTimeout(function() {
                        express_checkout_init_apple(payments);
                    }, 500);
                }
            });

            // Reinitialize Apple Pay when a variation is selected/changed
            $('form.variations_form').on('woocommerce_variation_has_changed', function() {
                setTimeout(function() {
                    express_checkout_init_apple(payments);
                }, 500);
            });
        }



    });
}(jQuery));