<?php
/**
 * Product Sync class
 */

// Prevent direct access
if (!defined('ABSPATH')) {
    exit;
}

class ConvertyBot_Product_Sync {
    
    private static $instance = null;
    
    /**
     * Get single instance
     */
    public static function get_instance() {
        if (null === self::$instance) {
            self::$instance = new self();
        }
        return self::$instance;
    }
    
    /**
     * Constructor
     */
    private function __construct() {
        // Force SSL verification bypass for our backend API calls
        add_filter('http_request_args', array($this, 'bypass_ssl_verification'), 10, 2);

        // Hook into product save events
        add_action('woocommerce_new_product', array($this, 'sync_product'), 10, 1);
        add_action('woocommerce_update_product', array($this, 'sync_product'), 10, 1);
        add_action('before_delete_post', array($this, 'delete_product_from_ai'), 10, 1);
        // v2.4.7 — trashed / unpublished products leave the assistant's catalogue, re-published ones come back.
        add_action('transition_post_status', array($this, 'handle_product_status_transition'), 10, 3);

        // ✅ Hook into stock change events (not always triggered by woocommerce_update_product)
        add_action('woocommerce_product_set_stock', array($this, 'sync_product_stock'), 10, 1);
        add_action('woocommerce_variation_set_stock', array($this, 'sync_variation_stock'), 10, 1);

        // ✅ Hook into stock status changes
        add_action('woocommerce_product_set_stock_status', array($this, 'sync_product_stock_status'), 10, 3);

        // Hook into review events
        add_action('comment_post', array($this, 'sync_product_review'), 10, 2);
        add_action('wp_set_comment_status', array($this, 'handle_review_status_change'), 10, 2);

        // Schedule periodic sync
        add_action('convertybot_sync_products', array($this, 'sync_all_products'));

        if (!wp_next_scheduled('convertybot_sync_products')) {
            wp_schedule_event(time(), 'weekly', 'convertybot_sync_products');
        }

        // AJAX handlers
        add_action('wp_ajax_convertybot_manual_sync', array($this, 'ajax_manual_sync'));
        add_action('wp_ajax_convertybot_sync_single_product', array($this, 'ajax_sync_single_product'));
    }

    /**
     * ✅ FIX: Rate-limit sync calls to prevent duplicate API requests
     * Multiple hooks may fire for the same product change
     */
    private function should_sync_product($product_id) {
        $transient_key = 'convertybot_sync_' . $product_id;

        // Check if we've synced this product in the last 5 seconds
        if (get_transient($transient_key)) {
            return false;
        }

        // Set transient to prevent duplicate syncs
        set_transient($transient_key, true, 5);
        return true;
    }

    /**
     * ✅ Sync product when stock quantity changes
     * This hook fires when stock is manually set or changed via orders
     */
    public function sync_product_stock($product) {
        if (!$product || !is_a($product, 'WC_Product')) {
            return;
        }

        $product_id = $product->get_id();

        // ✅ FIX: Rate-limit to prevent duplicate syncs
        if (!$this->should_sync_product($product_id)) {
            return;
        }

        // Sync the product with updated stock info
        $this->sync_product($product_id);
    }

    /**
     * ✅ Sync variation when its stock changes
     */
    public function sync_variation_stock($variation) {
        if (!$variation || !is_a($variation, 'WC_Product_Variation')) {
            return;
        }

        $variation_id = $variation->get_id();
        $parent_id = $variation->get_parent_id();

        // ✅ FIX: Rate-limit to prevent duplicate syncs
        if ($parent_id && !$this->should_sync_product($parent_id)) {
            return;
        }

        // Sync the parent product to update variation stock info
        if ($parent_id) {
            $this->sync_product($parent_id);
        }
    }

    /**
     * ✅ Sync product when stock status changes (in_stock, out_of_stock, onbackorder)
     */
    public function sync_product_stock_status($product_id, $stock_status, $product) {
        // ✅ FIX: Rate-limit to prevent duplicate syncs
        if (!$this->should_sync_product($product_id)) {
            return;
        }

        // Sync the product with updated stock status
        $this->sync_product($product_id);
    }

    /**
     * Smart SSL verification for backend API calls
     * Automatically bypasses SSL for IP addresses (dev/staging)
     * Enables SSL verification for domain names (production)
     */
    public function bypass_ssl_verification($args, $url) {
        // Get backend API URL
        $api_url = convertybot()->get_api_url();

        // Only modify SSL settings for our backend API
        if (strpos($url, $api_url) !== false) {
            // Check if backend URL uses IP address or domain name
            if (preg_match('/https?:\/\/(\d{1,3}\.\d{1,3}\.\d{1,3}\.\d{1,3})/', $api_url)) {
                // IP address detected (development/staging) - bypass SSL verification
                $args['sslverify'] = false;
            } else {
                // Domain name detected (production) - verify SSL certificate
                $args['sslverify'] = true;
            }
            $args['timeout'] = 120;
        }

        return $args;
    }
    
    /**
     * Sync single product to AI backend
     */
    public function sync_product($product_id) {
        $product = wc_get_product($product_id);

        if (!$product) {
            return false;
        }
        if ($product->is_type('variation')) {
            $product = wc_get_product($product->get_parent_id());
            if (!$product) {
                return false;
            }
        }
        // v2.4.7 — the backend stores every imported product as published: a product that is not published
        // (draft, pending, private, trash) is removed from the assistant's catalogue instead.
        if ('publish' !== $product->get_status()) {
            return $this->send_to_ai_backend('delete_product', array('product_id' => $product->get_id()));
        }

        // v2.4.7 — sent through /products/import, the endpoint the full sync uses. The backend has no
        // /products/sync_product route (it always answered 404), so edits never reached the assistant.
        return $this->send_to_ai_backend('import', $this->import_payload(array($this->get_product_data($product))));
    }

    /**
     * Body of a /products/import call: the products, compressed, and the shop id (v2.4.7).
     *
     * @param array $products Product data arrays from get_product_data().
     * @return array
     */
    private function import_payload($products) {
        return array(
            'products' => base64_encode(gzcompress(wp_json_encode($products), 9)),
            'compressed' => true,
            'shopId' => $this->get_site_id()
        );
    }
    
    /**
     * v2.4.7 — keeps the assistant's catalogue in step with publishing: a product that leaves "publish"
     * (bin, draft, pending, private) is removed, one that becomes published is sent.
     *
     * @param string  $new_status New post status.
     * @param string  $old_status Old post status.
     * @param WP_Post $post       Post.
     */
    public function handle_product_status_transition($new_status, $old_status, $post) {
        if (!$post || 'product' !== $post->post_type || $new_status === $old_status) {
            return;
        }
        if ('publish' === $old_status) {
            $this->send_to_ai_backend('delete_product', array('product_id' => (int) $post->ID));
        } elseif ('publish' === $new_status) {
            $this->sync_product((int) $post->ID);
        }
    }

    /**
     * Delete product from AI backend
     */
    public function delete_product_from_ai($post_id) {
        if (get_post_type($post_id) !== 'product') {
            return;
        }
        
        $this->send_to_ai_backend('delete_product', array('product_id' => $post_id));
    }
    
    /**
     * Sync product review
     */
    public function sync_product_review($comment_id, $approved) {
        $comment = get_comment($comment_id);
        
        if (!$comment || $comment->comment_type !== 'review') {
            return;
        }
        
        if ($approved !== 1 && $approved !== '1') {
            return; // Only sync approved reviews
        }
        
        $product_id = $comment->comment_post_ID;
        $product = wc_get_product($product_id);
        
        if (!$product) {
            return;
        }
        
        // v2.4.7 — the product data carries its approved reviews, so re-send the product
        // (the backend has no /products/sync_review route).
        $this->sync_product($product_id);
    }
    
    /**
     * Handle review status changes
     */
    public function handle_review_status_change($comment_id, $status) {
        $comment = get_comment($comment_id);
        
        if (!$comment || $comment->comment_type !== 'review') {
            return;
        }
        
        // v2.4.7 — re-send the product with its current approved reviews
        // (the backend has no /products/update_review_status route).
        $this->sync_product((int) $comment->comment_post_ID);
    }
    
    /**
     * Sync all products to AI backend
     */
    public function sync_all_products($batch_size = 500) {
        $total_products = wp_count_posts('product')->publish;
        $batches = ceil($total_products / $batch_size);
        
        $success_count = 0;
        $error_count = 0;
        
        for ($batch = 0; $batch < $batches; $batch++) {
            $offset = $batch * $batch_size;
            
            $products = wc_get_products(array(
                'limit' => $batch_size,
                'offset' => $offset,
                'status' => 'publish',
                'orderby' => 'id',
                'order' => 'ASC'
            ));
            
            if (empty($products)) {
                break;
            }
            
            $batch_data = array();
            
            foreach ($products as $product) {
                $batch_data[] = $this->get_product_data($product);
            }
            
            // Prepare data for import endpoint
            // Backend expects: {products: <base64 encoded compressed data>, compressed: true, shopId: string}
            $compressed_data = base64_encode(gzcompress(json_encode($batch_data), 9));

            $import_data = array(
                'products' => $compressed_data,
                'compressed' => true,
                'shopId' => $this->get_site_id()
            );

            $result = $this->send_to_ai_backend('import', $import_data, null);
            
            if ($result) {
                $success_count += count($batch_data);
            } else {
                $error_count += count($batch_data);
            }
            
            // Small delay between batches to prevent overwhelming the server
            sleep(1);
        }
        
        // Update sync status
        update_option('convertybot_last_sync', array(
            'timestamp' => time(),
            'success_count' => $success_count,
            'error_count' => $error_count,
            'total_products' => $total_products
        ));
        
        return array(
            'success' => $success_count,
            'errors' => $error_count,
            'total' => $total_products
        );
    }
    
    /**
     * Get comprehensive product data
     */
    private function get_product_data($product) {
        $product_id = $product->get_id();
        
        $data = array(
            'id' => $product_id,
            'name' => $product->get_name(),
            'description' => $product->get_description(),
            'short_description' => $product->get_short_description(),
            'sku' => $product->get_sku(),
            'price' => $product->get_price(),
            'regular_price' => $product->get_regular_price(),
            'sale_price' => $product->get_sale_price(),
            'currency' => get_woocommerce_currency(),
            'stock_status' => $product->get_stock_status(),
            'stock_quantity' => $product->get_stock_quantity(),
            'manage_stock' => $product->get_manage_stock(),
            'weight' => $product->get_weight(),
            'dimensions' => array(
                'length' => $product->get_length(),
                'width' => $product->get_width(),
                'height' => $product->get_height()
            ),
            'status' => $product->get_status(),
            'featured' => $product->get_featured(),
            'catalog_visibility' => $product->get_catalog_visibility(),
            'date_created' => $product->get_date_created() ? $product->get_date_created()->format('Y-m-d H:i:s') : null,
            'date_modified' => $product->get_date_modified() ? $product->get_date_modified()->format('Y-m-d H:i:s') : null,
            'permalink' => get_permalink($product_id),
            'type' => $product->get_type(),
            'virtual' => $product->get_virtual(),
            'downloadable' => $product->get_downloadable(),
            'sold_individually' => $product->get_sold_individually(),
            'purchase_note' => $product->get_purchase_note(),
            'categories' => $this->get_product_categories($product_id),
            'tags' => $this->get_product_tags($product_id),
            'attributes' => $this->get_product_attributes($product),
            'images' => $this->get_product_images($product),
            'reviews' => $this->get_product_reviews($product_id),
            'rating' => array(
                'average' => $product->get_average_rating(),
                'count' => $product->get_review_count()
            ),
            'meta_data' => $this->get_product_meta($product_id),
            'related_products' => $this->get_related_products($product_id),
            'cross_sell_ids' => $product->get_cross_sell_ids(),
            'upsell_ids' => $product->get_upsell_ids()
        );
        
        // Handle variable products
        if ($product->is_type('variable')) {
            $data['variations'] = $this->get_product_variations($product);
        }
        
        // Handle grouped products
        if ($product->is_type('grouped')) {
            $data['grouped_products'] = $product->get_children();
        }
        
        return $data;
    }
    
    /**
     * Get product categories
     */
    private function get_product_categories($product_id) {
        $categories = get_the_terms($product_id, 'product_cat');
        if (!$categories) {
            return array();
        }
        
        $category_data = array();
        foreach ($categories as $category) {
            $category_data[] = array(
                'id' => $category->term_id,
                'name' => $category->name,
                'slug' => $category->slug,
                'description' => $category->description,
                'parent' => $category->parent,
                'count' => $category->count
            );
        }
        
        return $category_data;
    }
    
    /**
     * Get product tags
     */
    private function get_product_tags($product_id) {
        $tags = get_the_terms($product_id, 'product_tag');
        if (!$tags) {
            return array();
        }
        
        $tag_data = array();
        foreach ($tags as $tag) {
            $tag_data[] = array(
                'id' => $tag->term_id,
                'name' => $tag->name,
                'slug' => $tag->slug,
                'description' => $tag->description
            );
        }
        
        return $tag_data;
    }
    
    /**
     * Get product attributes
     */
    private function get_product_attributes($product) {
        $attributes = $product->get_attributes();
        $attribute_data = array();
        
        foreach ($attributes as $attribute) {
            $attribute_info = array(
                'name' => $attribute->get_name(),
                'visible' => $attribute->get_visible(),
                'variation' => $attribute->get_variation(),
                'options' => array()
            );
            
            if ($attribute->is_taxonomy()) {
                $terms = get_terms(array(
                    'taxonomy' => $attribute->get_name(),
                    'hide_empty' => false,
                    'include' => $attribute->get_options()
                ));
                
                foreach ($terms as $term) {
                    $attribute_info['options'][] = array(
                        'id' => $term->term_id,
                        'name' => $term->name,
                        'slug' => $term->slug
                    );
                }
            } else {
                $attribute_info['options'] = $attribute->get_options();
            }
            
            $attribute_data[] = $attribute_info;
        }
        
        return $attribute_data;
    }
    
    /**
     * Get product images
     */
    private function get_product_images($product) {
        $image_data = array();
        
        // Main image
        $image_id = $product->get_image_id();
        if ($image_id) {
            $image_data[] = array(
                'id' => $image_id,
                'url' => wp_get_attachment_url($image_id),
                'alt' => get_post_meta($image_id, '_wp_attachment_image_alt', true),
                'type' => 'main'
            );
        }
        
        // Gallery images
        $gallery_ids = $product->get_gallery_image_ids();
        foreach ($gallery_ids as $gallery_id) {
            $image_data[] = array(
                'id' => $gallery_id,
                'url' => wp_get_attachment_url($gallery_id),
                'alt' => get_post_meta($gallery_id, '_wp_attachment_image_alt', true),
                'type' => 'gallery'
            );
        }
        
        return $image_data;
    }
    
    /**
     * Get product reviews
     */
    private function get_product_reviews($product_id, $limit = 100) {
        $reviews = get_comments(array(
            'post_id' => $product_id,
            'comment_type' => 'review',
            'comment_approved' => 1,
            'number' => $limit,
            'orderby' => 'comment_date',
            'order' => 'DESC'
        ));
        
        $review_data = array();
        foreach ($reviews as $review) {
            $rating = get_comment_meta($review->comment_ID, 'rating', true);
            
            $review_data[] = array(
                'id' => $review->comment_ID,
                'author' => $review->comment_author,
                'author_email' => $review->comment_author_email,
                'content' => $review->comment_content,
                'rating' => $rating ? intval($rating) : 0,
                'date' => $review->comment_date,
                'verified' => get_comment_meta($review->comment_ID, 'verified', true) == 1
            );
        }
        
        return $review_data;
    }
    
    /**
     * Get product meta data
     */
    private function get_product_meta($product_id) {
        $meta_keys = array(
            '_product_version',
            '_wc_average_rating',
            '_wc_rating_count',
            '_wc_review_count',
            '_total_sales',
            '_tax_status',
            '_tax_class',
            '_download_limit',
            '_download_expiry',
            '_product_image_gallery',
            '_thumbnail_id'
        );
        
        $meta_data = array();
        foreach ($meta_keys as $key) {
            $value = get_post_meta($product_id, $key, true);
            if ($value !== '') {
                $meta_data[$key] = $value;
            }
        }
        
        return $meta_data;
    }
    
    /**
     * Get related products
     */
    private function get_related_products($product_id, $limit = 10) {
        // Use the correct WooCommerce function
        $related = wc_get_related_products($product_id, $limit);
        return array_map('intval', $related);
    }
    
    /**
     * Get product variations
     */
    private function get_product_variations($product) {
        $variations = $product->get_children();
        $variation_data = array();
        
        foreach ($variations as $variation_id) {
            $variation = wc_get_product($variation_id);
            if (!$variation) {
                continue;
            }
            
            $variation_data[] = array(
                'id' => $variation_id,
                'sku' => $variation->get_sku(),
                'price' => $variation->get_price(),
                'regular_price' => $variation->get_regular_price(),
                'sale_price' => $variation->get_sale_price(),
                'stock_status' => $variation->get_stock_status(),
                'stock_quantity' => $variation->get_stock_quantity(),
                'weight' => $variation->get_weight(),
                'dimensions' => array(
                    'length' => $variation->get_length(),
                    'width' => $variation->get_width(),
                    'height' => $variation->get_height()
                ),
                'attributes' => $variation->get_variation_attributes(),
                'image_id' => $variation->get_image_id()
            );
        }
        
        return $variation_data;
    }
    
    /**
     * Send data to AI backend
     */
    private function send_to_ai_backend($action, $data = null, $compressed_data = null) {
        $options = get_option('convertybot_options', array());
        $api_url = convertybot()->get_api_url();

        if (empty($options['api_key'])) {
            return false;
        }

        // Decrypt the API key (same as tracking class)
        $encrypted_api_key = $options['api_key'];
        $api_key = $this->decrypt_api_key($encrypted_api_key);

        if (empty($api_key)) {
            return false;
        }

        $endpoint = $api_url . '/products/' . $action;

        $headers = array(
            'X-API-Key' => $api_key,  // Use decrypted API key
            'Content-Type' => 'application/json'
        );

        // Always send JSON (data may contain base64 compressed products)
        $body = wp_json_encode($data);

        $response = wp_remote_post($endpoint, array(
            'headers' => $headers,
            'body' => $body,
            'timeout' => 120,
            'sslverify' => false  // Allow self-signed certificates
        ));
        
        if (is_wp_error($response)) {
            return false;
        }
        
        $status_code = wp_remote_retrieve_response_code($response);
        
        return $status_code === 200;
    }
    
    /**
     * AJAX: Manual sync
     */
    public function ajax_manual_sync() {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('Permission denied.', 'convertybot'));
        }

        if (!isset($_POST['nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['nonce'])), 'convertybot_admin_nonce')) {
            wp_die(esc_html__('Security check failed.', 'convertybot'));
        }

        $result = $this->sync_all_products();

        wp_send_json_success(array(
            'message' => sprintf(
                // translators: %1$d: number of successfully synced products, %2$d: number of errors.
                esc_html__( 'Sync completed. %1$d products synced successfully, %2$d errors.', 'convertybot' ),
                $result['success'],
                $result['errors']
            ),
            'stats' => $result
        ));
    }
    
    /**
     * AJAX: Sync single product
     */
    public function ajax_sync_single_product() {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('Permission denied.', 'convertybot'));
        }

        if (!isset($_POST['nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['nonce'])), 'convertybot_admin_nonce')) {
            wp_die(esc_html__('Security check failed.', 'convertybot'));
        }

        $product_id = isset($_POST['product_id']) ? intval($_POST['product_id']) : 0;

        if (!$product_id) {
            wp_send_json_error(esc_html__('Invalid product ID.', 'convertybot'));
        }

        $result = $this->sync_product($product_id);

        if ($result) {
            wp_send_json_success(esc_html__('Product synced successfully.', 'convertybot'));
        } else {
            wp_send_json_error(esc_html__('Failed to sync product.', 'convertybot'));
        }
    }
    
    /**
     * Get sync status
     */
    public function get_sync_status() {
        return get_option('convertybot_last_sync', array(
            'timestamp' => 0,
            'success_count' => 0,
            'error_count' => 0,
            'total_products' => 0
        ));
    }

    /**
     * Get site ID for multi-tenant isolation
     */
    private function get_site_id() {
        // Use the site URL as site ID
        $site_url = get_site_url();
        $parsed = wp_parse_url($site_url);
        return $parsed['host'] . (isset($parsed['path']) ? $parsed['path'] : '');
    }

    /**
     * Decrypt API key using WordPress salt (same as tracking class)
     */
    private function decrypt_api_key($encrypted_api_key) {
        if (empty($encrypted_api_key)) {
            return $encrypted_api_key;
        }

        // Check if it looks like encrypted data
        if (strpos($encrypted_api_key, 'sk_live_') === 0) {
            // Already decrypted
            return $encrypted_api_key;
        }

        try {
            $key = wp_salt('auth');
            $method = 'AES-256-CBC';

            // Decode base64
            $data = base64_decode($encrypted_api_key);
            if ($data === false) {
                return $encrypted_api_key; // Return as-is if decode fails
            }

            // Extract IV and encrypted data
            $iv_length = openssl_cipher_iv_length($method);
            $iv = substr($data, 0, $iv_length);
            $encrypted = substr($data, $iv_length);

            // Decrypt
            $decrypted = openssl_decrypt($encrypted, $method, $key, 0, $iv);

            return $decrypted !== false ? $decrypted : $encrypted_api_key;

        } catch (Exception $e) {
            return $encrypted_api_key; // Return as-is if decryption fails
        }
    }
}