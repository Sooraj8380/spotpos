window.SpotShop = (function () {
    'use strict';

    const MAX_ITEM_QUANTITY = 50;

    // Clear any previously cached order history / customer profile from older versions
    try {
        localStorage.removeItem('spotpos_my_orders_v1');
        localStorage.removeItem('spotpos_customer_profile_v1');
    } catch (e) {
        // Ignore
    }

    function cartStorageKey(eventCode) {
        const clean = (eventCode || '').trim();
        return clean ? `spotpos_cart_${clean}` : 'spotpos_cart_general';
    }

    function readCart(eventCode) {
        try {
            const raw = localStorage.getItem(cartStorageKey(eventCode));
            const parsed = raw ? JSON.parse(raw) : {};
            return parsed && typeof parsed === 'object' ? parsed : {};
        } catch (e) {
            return {};
        }
    }

    function writeCart(eventCode, cart) {
        try {
            localStorage.setItem(cartStorageKey(eventCode), JSON.stringify(cart || {}));
        } catch (e) {
            // Ignore storage quota errors
        }
    }

    function clearCart(eventCode) {
        try {
            localStorage.removeItem(cartStorageKey(eventCode));
        } catch (e) {
            // Ignore
        }
    }

    function getCartItemCount(cart) {
        return Object.values(cart || {}).reduce((sum, qty) => sum + Math.max(0, Number(qty) || 0), 0);
    }

    function setItemQuantity(eventCode, productId, quantity) {
        const cart = readCart(eventCode);
        const key = String(productId);
        const qty = Math.max(0, Math.min(MAX_ITEM_QUANTITY, parseInt(quantity, 10) || 0));

        if (qty <= 0) {
            delete cart[key];
        } else {
            cart[key] = qty;
        }

        writeCart(eventCode, cart);
        return cart;
    }

    function roundMoney(value) {
        return Math.round((Number(value) + Number.EPSILON) * 100) / 100;
    }

    /**
     * Exact match with App\Services\OrderPricingService::calculateCart()
     */
    function calculateCartSummary(cart, productsById) {
        let subtotal = 0;
        let totalDiscount = 0;
        let totalGst = 0;
        let totalQty = 0;
        const items = [];

        Object.entries(cart || {}).forEach(([productId, rawQty]) => {
            const qty = Math.max(0, parseInt(rawQty, 10) || 0);
            const product = productsById[String(productId)];
            if (!product || qty <= 0) {
                return;
            }

            const lineBase = roundMoney(Number(product.price) * qty);
            const lineDiscount = roundMoney(lineBase * (Number(product.discount_percentage) / 100));
            const taxable = roundMoney(Math.max(0, lineBase - lineDiscount));
            const lineGst = roundMoney(taxable * (Number(product.gst_percentage) / 100));
            const lineTotal = roundMoney(taxable + lineGst);

            subtotal = roundMoney(subtotal + lineBase);
            totalDiscount = roundMoney(totalDiscount + lineDiscount);
            totalGst = roundMoney(totalGst + lineGst);
            totalQty += qty;

            items.push({
                product,
                quantity: qty,
                line_base: lineBase,
                line_discount: lineDiscount,
                line_gst: lineGst,
                line_total: lineTotal,
            });
        });

        const grandTotal = roundMoney(Math.max(0, subtotal - totalDiscount + totalGst));

        return {
            items,
            total_products: totalQty,
            subtotal,
            discount_amount: totalDiscount,
            gst_amount: totalGst,
            total_amount: grandTotal,
        };
    }

    function formatMoney(amount, currencySymbol) {
        const symbol = currencySymbol || '₹';
        const num = Number(amount) || 0;
        return `${symbol}${num.toFixed(2)}`;
    }

    function escapeHtml(str) {
        return String(str ?? '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#039;');
    }

    return {
        readCart,
        writeCart,
        clearCart,
        getCartItemCount,
        setItemQuantity,
        calculateCartSummary,
        formatMoney,
        escapeHtml,
    };
})();
