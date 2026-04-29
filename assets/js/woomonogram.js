(function (config) {
    'use strict';

    if (!config) return;

    var input = document.getElementById(config.inputId);
    var panel = document.querySelector(config.panelSelector);
    var wrap = document.querySelector(config.wrapSelector);

    if (wrap) {
        var form = wrap.closest('form.cart');
        if (form) form.classList.add(config.formClass);
    }

    function togglePositionPanel() {
        if (!panel || !input) return;
        var hasInitials = input.value.trim().length > 0;
        panel.hidden = !hasInitials;
        panel.setAttribute('aria-hidden', hasInitials ? 'false' : 'true');
    }

    if (input) {
        var allowedRegex = new RegExp('[^' + config.allowedChars + ']', 'g');
        input.addEventListener('input', function () {
            var pos = this.selectionStart;
            this.value = this.value.toUpperCase().replace(allowedRegex, '');
            this.setSelectionRange(pos, pos);
            togglePositionPanel();
        });
        togglePositionPanel();
    }

    document.querySelectorAll(config.optionSelector).forEach(function (el) {
        el.addEventListener('click', function () {
            document.querySelectorAll(config.optionSelector).forEach(function (e) {
                e.classList.remove(config.activeClass);
            });
            this.classList.add(config.activeClass);
            var radio = this.querySelector('input[type=radio]');
            if (radio) radio.checked = true;
        });
    });

    document.body.addEventListener('click', function (event) {
        var link = event.target.closest('.woomonogram-remove-monogram');
        if (!link) return;

        event.preventDefault();

        var cartItemKey = link.getAttribute('data-cart-item-key');
        var nonce = link.getAttribute('data-nonce');

        if (!cartItemKey || !nonce) return;

        link.style.pointerEvents = 'none';
        link.style.opacity = '0.5';

        var formData = new FormData();
        formData.append('cart_item_key', cartItemKey);
        formData.append('nonce', nonce);

        var ajaxUrl = config.ajaxEndpoint ||
            (typeof wc_cart_params !== 'undefined' && wc_cart_params.wc_ajax_url
                ? wc_cart_params.wc_ajax_url.toString().replace('%%endpoint%%', 'woomonogram_remove_monogram')
                : (typeof wc_add_to_cart_params !== 'undefined' && wc_add_to_cart_params.wc_ajax_url
                    ? wc_add_to_cart_params.wc_ajax_url.toString().replace('%%endpoint%%', 'woomonogram_remove_monogram')
                    : '/?wc-ajax=woomonogram_remove_monogram'));

        fetch(ajaxUrl, {
            method: 'POST',
            credentials: 'same-origin',
            body: formData
        })
            .then(function (response) {
                return response.json();
            })
            .then(function (data) {
                if (window.jQuery && data && data.fragments) {
                    window.jQuery.each(data.fragments, function (key, value) {
                        window.jQuery(key).replaceWith(value);
                    });
                    window.jQuery(document.body).trigger('wc_fragments_refreshed');
                    window.jQuery(document.body).trigger('wc_update_cart');
                } else {
                    window.location.reload();
                }
            })
            .catch(function () {
                link.style.pointerEvents = '';
                link.style.opacity = '';
                window.location.reload();
            });
    });
})(window.wooMonogram);
