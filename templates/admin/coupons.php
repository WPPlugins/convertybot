<?php
/**
 * Coupon Rules Management Template
 */

// Prevent direct access
if (!defined('ABSPATH')) {
    exit;
}

$coupon_manager = ConvertyBot_Coupon_Manager::get_instance();
// Show ALL rules (both active and inactive) in admin panel
$coupon_rules = $coupon_manager->get_coupon_rules(false);
$coupon_stats = $coupon_manager->get_coupon_stats(30);
?>

<div class="wrap convertybot-coupons">
    <h1>
        <?php esc_html_e('ConvertyBot Coupon Rules', 'convertybot'); ?>
        <button class="page-title-action" id="add-coupon-rule">
            <?php esc_html_e('Add New Rule', 'convertybot'); ?>
        </button>
    </h1>

    <!-- Coupon Statistics -->
    <div class="coupon-stats">
        <div class="stat-card">
            <div class="stat-icon">
                <span class="dashicons dashicons-tickets"></span>
            </div>
            <div class="stat-content">
                <h3><?php echo number_format($coupon_stats->total_generated ?? 0); ?></h3>
                <p><?php esc_html_e('Coupons Generated', 'convertybot'); ?></p>
            </div>
        </div>

        <div class="stat-card">
            <div class="stat-icon">
                <span class="dashicons dashicons-yes"></span>
            </div>
            <div class="stat-content">
                <h3><?php echo number_format($coupon_stats->total_used ?? 0); ?></h3>
                <p><?php esc_html_e('Coupons Used', 'convertybot'); ?></p>
            </div>
        </div>

        <div class="stat-card">
            <div class="stat-icon">
                <span class="dashicons dashicons-chart-line"></span>
            </div>
            <div class="stat-content">
                <h3><?php echo $coupon_stats->total_generated > 0 ? number_format(($coupon_stats->total_used / $coupon_stats->total_generated) * 100, 1) : '0'; ?>%</h3>
                <p><?php esc_html_e('Usage Rate', 'convertybot'); ?></p>
            </div>
        </div>

        <div class="stat-card">
            <div class="stat-icon discount-icon">
                <span class="dashicons dashicons-money-alt"></span>
            </div>
            <div class="stat-content">
                <h3>$<?php echo number_format($coupon_stats->total_discount_given ?? 0, 2); ?></h3>
                <p><?php esc_html_e('Total Discounts Given', 'convertybot'); ?></p>
            </div>
        </div>

        <div class="stat-card revenue-card">
            <div class="stat-icon revenue-icon">
                <span class="dashicons dashicons-cart"></span>
            </div>
            <div class="stat-content">
                <h3>$<?php echo number_format($coupon_stats->ai_generated_revenue ?? 0, 2); ?></h3>
                <p><?php esc_html_e('AI-Generated Revenue', 'convertybot'); ?></p>
                <small class="stat-subtitle"><?php esc_html_e('Orders with AI coupons', 'convertybot'); ?></small>
            </div>
        </div>
    </div>

    <!-- Coupon Rules Table -->
    <div class="coupon-rules-table">
        <?php if (!empty($coupon_rules)): ?>
            <table class="wp-list-table widefat fixed striped">
                <thead>
                    <tr>
                        <th class="manage-column column-name"><?php esc_html_e('Rule Name', 'convertybot'); ?></th>
                        <th class="manage-column column-type"><?php esc_html_e('Type', 'convertybot'); ?></th>
                        <th class="manage-column column-discount"><?php esc_html_e('Discount', 'convertybot'); ?></th>
                        <th class="manage-column column-conditions"><?php esc_html_e('Conditions', 'convertybot'); ?></th>
                        <th class="manage-column column-expiry"><?php esc_html_e('Expiry', 'convertybot'); ?></th>
                        <th class="manage-column column-status"><?php esc_html_e('Status', 'convertybot'); ?></th>
                        <th class="manage-column column-actions"><?php esc_html_e('Actions', 'convertybot'); ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($coupon_rules as $rule): ?>
                        <tr>
                            <td class="column-name">
                                <strong><?php echo esc_html($rule->rule_name); ?></strong>
                                <div class="rule-meta">
                                    <small>ID: <?php echo esc_html($rule->id); ?></small>
                                </div>
                            </td>
                            <td class="column-type">
                                <span class="rule-type-badge rule-type-<?php echo esc_attr($rule->rule_type); ?>">
                                    <?php echo esc_html(ucfirst($rule->rule_type)); ?>
                                </span>
                            </td>
                            <td class="column-discount">
                                <?php if ($rule->discount_type === 'percentage'): ?>
                                    <?php echo number_format($rule->discount_value); ?>%
                                <?php else: ?>
                                    $<?php echo number_format($rule->discount_value, 2); ?>
                                <?php endif; ?>

                                <?php if ($rule->max_discount): ?>
                                    <br><small><?php esc_html_e('Max:', 'convertybot'); ?> $<?php echo number_format($rule->max_discount, 2); ?></small>
                                <?php endif; ?>

                                <?php if ($rule->min_cart_amount > 0): ?>
                                    <br><small><?php esc_html_e('Min:', 'convertybot'); ?> $<?php echo number_format($rule->min_cart_amount, 2); ?></small>
                                <?php endif; ?>
                            </td>
                            <td class="column-conditions">
                                <?php
                                // ✅ FIX: Read from JSON field OR individual columns
                                $conditions = $rule->conditions ? json_decode($rule->conditions, true) : array();

                                // If conditions JSON is empty, build from individual columns
                                if (empty($conditions)) {
                                    if (!empty($rule->min_engagement_score)) {
                                        $conditions['min_engagement_score'] = $rule->min_engagement_score;
                                    }
                                    if (!empty($rule->min_time_spent)) {
                                        $conditions['min_time_spent'] = $rule->min_time_spent;
                                    }
                                    if (!empty($rule->min_clicks)) {
                                        $conditions['min_clicks'] = $rule->min_clicks;
                                    }
                                    if (!empty($rule->min_messages)) {
                                        $conditions['min_messages'] = $rule->min_messages;
                                    }
                                }

                                if (!empty($conditions)):
                                ?>
                                    <ul class="conditions-list">
                                        <?php foreach ($conditions as $key => $value): ?>
                                            <li>
                                                <?php
                                                switch ($key) {
                                                    case 'min_engagement_score':
                                                        /* translators: %d: minimum engagement score value */
                                                        echo esc_html(sprintf(__('Min engagement: %d', 'convertybot'), intval($value)));
                                                        break;
                                                    case 'min_time_spent':
                                                        /* translators: %d: minimum time spent in seconds */
                                                        echo esc_html(sprintf(__('Min time: %ds', 'convertybot'), intval($value)));
                                                        break;
                                                    case 'min_clicks':
                                                        /* translators: %d: minimum number of clicks */
                                                        echo esc_html(sprintf(__('Min clicks: %d', 'convertybot'), intval($value)));
                                                        break;
                                                    case 'min_messages':
                                                        /* translators: %d: minimum number of messages */
                                                        echo esc_html(sprintf(__('Min messages: %d', 'convertybot'), intval($value)));
                                                        break;
                                                    default:
                                                        /* translators: %1$s: condition name, %2$s: condition value */
                                                        echo esc_html(sprintf(__('%1$s: %2$s', 'convertybot'), sanitize_text_field($key), sanitize_text_field($value)));
                                                }
                                                ?>
                                            </li>
                                        <?php endforeach; ?>
                                    </ul>
                                <?php else: ?>
                                    <span class="no-conditions"><?php esc_html_e('No conditions', 'convertybot'); ?></span>
                                <?php endif; ?>
                            </td>
                            <td class="column-expiry">
                                <?php echo esc_html($rule->expiry_hours); ?>h
                                <?php
                                /* translators: %d: usage limit number */
                                ?>
                                <br><small><?php echo esc_html(sprintf(__('Limit: %d uses', 'convertybot'), intval($rule->usage_limit))); ?></small>
                            </td>
                            <td class="column-status">
                                <label class="toggle-switch">
                                    <input type="checkbox"
                                           class="toggle-rule-status"
                                           data-rule-id="<?php echo esc_attr($rule->id); ?>"
                                           <?php checked($rule->is_active, 1); ?>>
                                    <span class="toggle-slider"></span>
                                </label>
                            </td>
                            <td class="column-actions">
                                <div class="row-actions">
                                    <span class="edit">
                                        <button class="button-link edit-rule" data-rule-id="<?php echo esc_attr($rule->id); ?>">
                                            <?php esc_html_e('Edit', 'convertybot'); ?>
                                        </button>
                                    </span>
                                    <span class="delete">
                                        <button class="button-link delete-rule" data-rule-id="<?php echo esc_attr($rule->id); ?>">
                                            <?php esc_html_e('Delete', 'convertybot'); ?>
                                        </button>
                                    </span>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php else: ?>
            <div class="no-rules">
                <div class="no-rules-icon">
                    <span class="dashicons dashicons-tickets"></span>
                </div>
                <h3><?php esc_html_e('No coupon rules configured', 'convertybot'); ?></h3>
                <p><?php esc_html_e('Create your first coupon rule to start generating dynamic discounts for engaged customers.', 'convertybot'); ?></p>
                <button class="button button-primary" id="add-first-rule">
                    <?php esc_html_e('Add Your First Rule', 'convertybot'); ?>
                </button>
            </div>
        <?php endif; ?>
    </div>
</div>

<!-- Coupon Rule Modal -->
<div id="coupon-rule-modal" class="modal-overlay" style="display: none;">
    <div class="modal-content">
        <div class="modal-header">
            <h2 id="modal-title"><?php esc_html_e('Add Coupon Rule', 'convertybot'); ?></h2>
            <button class="modal-close" id="close-modal">
                <span class="dashicons dashicons-no-alt"></span>
            </button>
        </div>

        <form id="coupon-rule-form">
            <input type="hidden" id="rule-id" name="rule_id" value="">

            <div class="form-section">
                <h3><?php esc_html_e('Basic Information', 'convertybot'); ?></h3>

                <div class="form-field">
                    <label for="rule-name"><?php esc_html_e('Rule Name', 'convertybot'); ?> <span class="required">*</span></label>
                    <input type="text" id="rule-name" name="rule_name" required>
                    <p class="description"><?php esc_html_e('A descriptive name for this coupon rule.', 'convertybot'); ?></p>
                </div>

                <div class="form-field">
                    <label for="rule-type"><?php esc_html_e('Rule Type', 'convertybot'); ?></label>
                    <select id="rule-type" name="rule_type">
                        <option value="cart_total"><?php esc_html_e('Cart Total', 'convertybot'); ?></option>
                        <option value="product"><?php esc_html_e('Specific Products', 'convertybot'); ?></option>
                        <option value="category"><?php esc_html_e('Product Categories', 'convertybot'); ?></option>
                    </select>
                    <p class="description"><?php esc_html_e('What type of discount this rule applies to.', 'convertybot'); ?></p>
                </div>

                <div class="form-field" id="target-products-field" style="display: none;">
                    <label><?php esc_html_e('Select Products', 'convertybot'); ?></label>
                    <div class="visual-picker-container">
                        <button type="button" class="button button-secondary open-product-picker">
                            <span class="dashicons dashicons-images-alt2"></span>
                            <?php esc_html_e('Choose Products', 'convertybot'); ?>
                        </button>
                        <div class="selected-items-preview" id="selected-products-preview">
                            <div class="no-selection"><?php esc_html_e('No products selected', 'convertybot'); ?></div>
                        </div>
                    </div>
                    <input type="hidden" id="target-ids" name="target_ids" value="">
                </div>

                <div class="form-field" id="target-categories-field" style="display: none;">
                    <label><?php esc_html_e('Select Categories', 'convertybot'); ?></label>
                    <div class="visual-picker-container">
                        <button type="button" class="button button-secondary open-category-picker">
                            <span class="dashicons dashicons-category"></span>
                            <?php esc_html_e('Choose Categories', 'convertybot'); ?>
                        </button>
                        <div class="selected-items-preview" id="selected-categories-preview">
                            <div class="no-selection"><?php esc_html_e('No categories selected', 'convertybot'); ?></div>
                        </div>
                    </div>
                    <input type="hidden" id="target-category-ids" name="target_ids" value="">
                </div>
            </div>

            <div class="form-section">
                <h3><?php esc_html_e('Discount Settings', 'convertybot'); ?></h3>

                <div class="form-row">
                    <div class="form-field">
                        <label for="discount-type"><?php esc_html_e('Discount Type', 'convertybot'); ?></label>
                        <select id="discount-type" name="discount_type">
                            <option value="percentage"><?php esc_html_e('Percentage', 'convertybot'); ?></option>
                            <option value="fixed"><?php esc_html_e('Fixed Amount', 'convertybot'); ?></option>
                        </select>
                    </div>

                    <div class="form-field">
                        <label for="discount-value"><?php esc_html_e('Discount Value', 'convertybot'); ?> <span class="required">*</span></label>
                        <input type="number" id="discount-value" name="discount_value" min="0" step="0.01" required>
                    </div>
                </div>

                <div class="form-row">
                    <div class="form-field">
                        <label for="max-discount"><?php esc_html_e('Maximum Discount', 'convertybot'); ?></label>
                        <input type="number" id="max-discount" name="max_discount" min="0" step="0.01">
                        <p class="description"><?php esc_html_e('Maximum discount amount (for percentage discounts).', 'convertybot'); ?></p>
                    </div>

                    <div class="form-field">
                        <label for="min-cart-amount"><?php esc_html_e('Minimum Cart Amount', 'convertybot'); ?></label>
                        <input type="number" id="min-cart-amount" name="min_cart_amount" min="0" step="0.01" value="0">
                    </div>
                </div>
            </div>

            <div class="form-section">
                <h3><?php esc_html_e('Usage Limits', 'convertybot'); ?></h3>

                <div class="form-row">
                    <div class="form-field">
                        <label for="usage-limit"><?php esc_html_e('Usage Limit per Coupon', 'convertybot'); ?></label>
                        <input type="number" id="usage-limit" name="usage_limit" min="1" value="1">
                    </div>

                    <div class="form-field">
                        <label for="expiry-hours"><?php esc_html_e('Expiry Hours', 'convertybot'); ?></label>
                        <input type="number" id="expiry-hours" name="expiry_hours" min="1" value="24">
                    </div>
                </div>
            </div>

            <div class="form-section">
                <h3><?php esc_html_e('Eligibility Conditions', 'convertybot'); ?></h3>
                <p class="section-description"><?php esc_html_e('Set conditions that users must meet to receive this coupon.', 'convertybot'); ?></p>

                <div class="form-row">
                    <div class="form-field">
                        <label for="min-engagement-score"><?php esc_html_e('Minimum Engagement Score', 'convertybot'); ?></label>
                        <input type="number" id="min-engagement-score" name="min_engagement_score" min="0" max="100">
                        <p class="description"><?php esc_html_e('0-100, based on time spent, clicks, and interaction.', 'convertybot'); ?></p>
                    </div>

                    <div class="form-field">
                        <label for="min-time-spent"><?php esc_html_e('Minimum Time Spent (seconds)', 'convertybot'); ?></label>
                        <input type="number" id="min-time-spent" name="min_time_spent" min="0">
                    </div>
                </div>

                <div class="form-row">
                    <div class="form-field">
                        <label for="min-clicks"><?php esc_html_e('Minimum Clicks', 'convertybot'); ?></label>
                        <input type="number" id="min-clicks" name="min_clicks" min="0">
                    </div>

                    <div class="form-field">
                        <label for="min-messages"><?php esc_html_e('Minimum Messages', 'convertybot'); ?></label>
                        <input type="number" id="min-messages" name="min_messages" min="0">
                    </div>
                </div>
            </div>

            <div class="modal-actions">
                <button type="button" class="button button-secondary" id="cancel-rule">
                    <?php esc_html_e('Cancel', 'convertybot'); ?>
                </button>
                <button type="submit" class="button button-primary">
                    <?php esc_html_e('Save Rule', 'convertybot'); ?>
                </button>
            </div>
        </form>
    </div>
</div>

<!-- Product Picker Modal -->
<div id="product-picker-modal" class="modal-overlay picker-modal" style="display: none;" role="dialog" aria-labelledby="product-picker-title" aria-modal="true">
    <div class="modal-content picker-modal-content">
        <div class="modal-header">
            <h2 id="product-picker-title"><?php esc_html_e('Select Products', 'convertybot'); ?></h2>
            <button class="modal-close" id="close-product-picker" aria-label="<?php esc_attr_e('Close product picker', 'convertybot'); ?>">
                <span class="dashicons dashicons-no-alt"></span>
            </button>
        </div>

        <div class="picker-search-filters">
            <div class="search-container">
                <input type="text" id="product-search" placeholder="<?php esc_attr_e('Search products...', 'convertybot'); ?>">
                <span class="dashicons dashicons-search search-icon"></span>
            </div>
            <div class="filters-container">
                <select id="product-category-filter">
                    <option value=""><?php esc_html_e('All Categories', 'convertybot'); ?></option>
                </select>
                <select id="product-stock-filter">
                    <option value=""><?php esc_html_e('All Stock Status', 'convertybot'); ?></option>
                    <option value="instock"><?php esc_html_e('In Stock', 'convertybot'); ?></option>
                    <option value="outofstock"><?php esc_html_e('Out of Stock', 'convertybot'); ?></option>
                    <option value="onbackorder"><?php esc_html_e('On Backorder', 'convertybot'); ?></option>
                </select>
            </div>
        </div>

        <div class="picker-content">
            <div class="products-grid" id="products-grid" role="listbox" aria-label="<?php esc_attr_e('Product selection', 'convertybot'); ?>" aria-multiselectable="true">
                <div class="loading-spinner">
                    <span class="dashicons dashicons-update spin"></span>
                    <?php esc_html_e('Loading products...', 'convertybot'); ?>
                </div>
            </div>
        </div>

        <div class="picker-pagination">
            <button id="prev-products" class="button" disabled>
                <span class="dashicons dashicons-arrow-left-alt2"></span>
                <?php esc_html_e('Previous', 'convertybot'); ?>
            </button>
            <span class="pagination-info">
                <span id="current-page-products">1</span> / <span id="total-pages-products">1</span>
            </span>
            <button id="next-products" class="button" disabled>
                <?php esc_html_e('Next', 'convertybot'); ?>
                <span class="dashicons dashicons-arrow-right-alt2"></span>
            </button>
        </div>

        <div class="picker-footer">
            <div class="selected-count">
                <span id="selected-products-count">0</span> <?php esc_html_e('products selected', 'convertybot'); ?>
            </div>
            <div class="picker-actions">
                <button type="button" class="button button-secondary" id="clear-product-selection">
                    <?php esc_html_e('Clear All', 'convertybot'); ?>
                </button>
                <button type="button" class="button button-primary" id="confirm-product-selection">
                    <?php esc_html_e('Apply Selection', 'convertybot'); ?>
                </button>
            </div>
        </div>
    </div>
</div>

<!-- Category Picker Modal -->
<div id="category-picker-modal" class="modal-overlay picker-modal" style="display: none;" role="dialog" aria-labelledby="category-picker-title" aria-modal="true">
    <div class="modal-content picker-modal-content">
        <div class="modal-header">
            <h2 id="category-picker-title"><?php esc_html_e('Select Categories', 'convertybot'); ?></h2>
            <button class="modal-close" id="close-category-picker" aria-label="<?php esc_attr_e('Close category picker', 'convertybot'); ?>">
                <span class="dashicons dashicons-no-alt"></span>
            </button>
        </div>

        <div class="picker-search-filters">
            <div class="search-container">
                <input type="text" id="category-search" placeholder="<?php esc_attr_e('Search categories...', 'convertybot'); ?>">
                <span class="dashicons dashicons-search search-icon"></span>
            </div>
            <div class="breadcrumb-container">
                <div class="category-breadcrumb" id="category-breadcrumb">
                    <button class="breadcrumb-item active" data-parent="0">
                        <span class="dashicons dashicons-admin-home"></span>
                        <?php esc_html_e('All Categories', 'convertybot'); ?>
                    </button>
                </div>
            </div>
        </div>

        <div class="picker-content">
            <div class="categories-grid" id="categories-grid" role="listbox" aria-label="<?php esc_attr_e('Category selection', 'convertybot'); ?>" aria-multiselectable="true">
                <div class="loading-spinner">
                    <span class="dashicons dashicons-update spin"></span>
                    <?php esc_html_e('Loading categories...', 'convertybot'); ?>
                </div>
            </div>
        </div>

        <div class="picker-footer">
            <div class="selected-count">
                <span id="selected-categories-count">0</span> <?php esc_html_e('categories selected', 'convertybot'); ?>
            </div>
            <div class="picker-actions">
                <button type="button" class="button button-secondary" id="clear-category-selection">
                    <?php esc_html_e('Clear All', 'convertybot'); ?>
                </button>
                <button type="button" class="button button-primary" id="confirm-category-selection">
                    <?php esc_html_e('Apply Selection', 'convertybot'); ?>
                </button>
            </div>
        </div>
    </div>
</div>

<?php
// Styles are loaded via admin-coupons.css in class-admin.php enqueue
?>

<?php /* Inline styles removed - now loaded via wp_enqueue_style('convertybot-admin-coupons') */ ?>
<?php /* Inline scripts removed - now loaded via wp_enqueue_script('convertybot-admin-coupons') */ ?>
