<?php
/**
 * Add to cart from the chat product cards (since 2.4.5).
 *
 * The chat receives products from the ConvertyBot backend; this class maps them back to the
 * WooCommerce product and adds simple, purchasable, in-stock products to the visitor's cart.
 *
 * @package ConvertyBot
 */

if (!defined('ABSPATH')) {
    exit;
}

class ConvertyBot_Chat_Cart {

    /**
     * WooCommerce product ID from the backend product data.
     *
     * Backend ids look like "shop_<hash>_458": the number after the last underscore is the
     * WooCommerce ID. Otherwise the product URL is resolved.
     *
     * @param string $backend_id Product id as sent by the backend.
     * @param string $url        Product permalink as sent by the backend.
     * @return int Product ID, or 0 when it cannot be found.
     */
    public static function product_id_from($backend_id, $url) {
        $backend_id = (string) $backend_id;
        $last       = substr($backend_id, (int) strrpos('_' . $backend_id, '_'));
        if ('' !== $last && ctype_digit($last)) {
            return (int) $last;
        }
        if ('' !== (string) $url) {
            return (int) url_to_postid((string) $url);
        }
        return 0;
    }

    /**
     * A request value as a string; arrays and other types (malformed requests) become ''.
     *
     * @param mixed $value Raw (unslashed) request value.
     * @return string
     */
    public static function request_string($value) {
        return is_string($value) ? $value : '';
    }

    /**
     * What the chat card can offer for a product, without touching the cart.
     *
     * @param int $product_id WooCommerce product ID.
     * @return array 'status' is addable | needs_options (with 'url') | out_of_stock | not_found | error.
     */
    public static function status($product_id) {
        if (!function_exists('wc_get_product')) {
            return array('status' => 'error');
        }
        $product = $product_id ? wc_get_product($product_id) : null;
        if (!$product || 'publish' !== $product->get_status()) {
            return array('status' => 'not_found');
        }
        if (!$product->is_in_stock()) {
            return array('status' => 'out_of_stock');
        }
        if (!$product->is_type('simple') || !$product->is_purchasable()) {
            return array('status' => 'needs_options', 'url' => $product->get_permalink(), 'price_html' => self::price_html($product));
        }
        return array('status' => 'addable', 'price_html' => self::price_html($product));
    }

    /**
     * The shop's own price for the chat card (v2.4.6). The ConvertyBot backend sends 0 for products with
     * options, so the card shows this instead: "From 12,00 €" for a variable product whose prices differ.
     *
     * @param WC_Product $product Product.
     * @return string Price HTML, or '' when the shop shows no price.
     */
    public static function price_html($product) {
        if ($product->is_type('variable')) {
            $min = $product->get_variation_price('min', true);
            $max = $product->get_variation_price('max', true);
            if ('' === $min || null === $min) {
                return '';
            }
            /* translators: %s: lowest price of a product with options, e.g. "12,00 €" */
            return $min !== $max ? sprintf(__('From %s', 'convertybot'), wc_price($min)) : wc_price($min);
        }
        return (string) $product->get_price_html();
    }

    /**
     * Adds one unit of a product to the current visitor's cart.
     *
     * @param int $product_id WooCommerce product ID.
     * @return array 'status' is added | needs_options | out_of_stock | not_found | error.
     */
    public static function add($product_id) {
        $status = self::status($product_id);
        if ('addable' !== $status['status']) {
            return $status;
        }
        $product = wc_get_product($product_id);

        if (null === WC()->cart && function_exists('wc_load_cart')) {
            wc_load_cart();
        }
        if (!WC()->cart) {
            return array('status' => 'error', 'message' => __('This product could not be added to your cart.', 'convertybot'));
        }

        // Keep the visitor's other pending notices; only read the ones this add produces.
        $saved_notices = WC()->session ? WC()->session->get('wc_notices', array()) : array();
        wc_clear_notices();

        // Same checks as WooCommerce's own add to cart (required add-on fields, min/max rules, B2B…).
        $passed = apply_filters('woocommerce_add_to_cart_validation', true, $product->get_id(), 1);
        $added  = $passed && WC()->cart->add_to_cart($product->get_id(), 1);
        $errors = self::notice_texts();

        if (WC()->session) {
            WC()->session->set('wc_notices', $saved_notices);
        }
        if (!$added) {
            return array(
                'status'  => 'error',
                'message' => $errors ? $errors[0] : __('This product could not be added to your cart.', 'convertybot'),
            );
        }

        // Tracking plugins (pixels, GA4) listen to this, as for WooCommerce's own AJAX add to cart.
        do_action('woocommerce_ajax_added_to_cart', $product->get_id());

        return array(
            'status'     => 'added',
            'cart_count' => WC()->cart->get_cart_contents_count(),
            'cart_url'   => wc_get_cart_url(),
            'fragments'  => self::fragments(),
            'cart_hash'  => WC()->cart->get_cart_hash(),
        );
    }

    /**
     * Plain-text error notices queued by WooCommerce or other plugins during this add.
     *
     * @return string[]
     */
    private static function notice_texts() {
        $texts = array();
        foreach ((array) wc_get_notices('error') as $notice) {
            $html = is_array($notice) && isset($notice['notice']) ? $notice['notice'] : (string) $notice;
            $text = trim(wp_strip_all_tags(html_entity_decode($html, ENT_QUOTES, 'UTF-8')));
            if ('' !== $text) {
                $texts[] = $text;
            }
        }
        return $texts;
    }

    /**
     * Cart fragments, the same ones WooCommerce sends after its own AJAX add to cart,
     * so the theme's header cart and mini-cart refresh.
     *
     * @return array
     */
    private static function fragments() {
        ob_start();
        woocommerce_mini_cart();
        $mini_cart = ob_get_clean();
        return apply_filters(
            'woocommerce_add_to_cart_fragments',
            array('div.widget_shopping_cart_content' => '<div class="widget_shopping_cart_content">' . $mini_cart . '</div>')
        );
    }
}
