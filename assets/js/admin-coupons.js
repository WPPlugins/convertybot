/**
 * ConvertyBot Admin Coupons Scripts
 * Extracted from templates/admin/coupons.php for WordPress compliance
 */
jQuery(document).ready(function($) {
    // Add new rule
    $('#add-coupon-rule, #add-first-rule').on('click', function() {
        clearForm();
        $('#modal-title').text(convertyBotAdmin.addCouponRuleText);
        $('#coupon-rule-modal').show();
    });

    // Close modal
    $('#close-modal, #cancel-rule').on('click', function() {
        $('#coupon-rule-modal').hide();
    });

    // Close modal on overlay click
    $('#coupon-rule-modal').on('click', function(e) {
        if (e.target === this) {
            $(this).hide();
        }
    });

    // Rule type change
    $('#rule-type').on('change', function() {
        const ruleType = $(this).val();
        $('#target-products-field, #target-categories-field').hide();

        // Disable the unused field so it's not submitted
        $('#target-ids, #target-category-ids').prop('disabled', true).val('');

        if (ruleType === 'product') {
            $('#target-products-field').show();
            $('#target-ids').prop('disabled', false);
            $('#target-category-ids').prop('disabled', true);
        } else if (ruleType === 'category') {
            $('#target-categories-field').show();
            $('#target-category-ids').prop('disabled', false);
            $('#target-ids').prop('disabled', true);
        }
    });

    // Toggle rule status - with event propagation stop to prevent conflicts
    $('.toggle-rule-status').on('change click', function(e) {
        e.stopPropagation();
        e.stopImmediatePropagation();

        // Only process on change event, not click
        if (e.type === 'click') {
            return;
        }

        const ruleId = $(this).data('rule-id');
        const isActive = $(this).is(':checked');

        console.log('Toggle status - Rule ID:', ruleId, 'Is Active:', isActive);

        $.ajax({
            url: ajaxurl,
            type: 'POST',
            data: {
                action: 'convertybot_toggle_coupon_rule',
                nonce: convertyBotAdmin.nonce,
                rule_id: ruleId,
                is_active: isActive ? 1 : 0
            },
            success: function(response) {
                console.log('Toggle response:', response);
                if (!response.success) {
                    alert('Failed to update rule status: ' + response.data);
                    // Revert toggle
                    $(`input[data-rule-id="${ruleId}"]`).prop('checked', !isActive);
                }
            },
            error: function(xhr, status, error) {
                console.error('Toggle error:', error);
                alert('Error toggling status: ' + error);
                // Revert toggle
                $(`input[data-rule-id="${ruleId}"]`).prop('checked', !isActive);
            }
        });
    });

    // Prevent toggle switch container from triggering other events
    $('.toggle-switch').on('click', function(e) {
        e.stopPropagation();
    });

    // Edit rule
    $('.edit-rule').on('click', function() {
        const ruleId = $(this).data('rule-id');

        // Load rule data and populate form
        $.ajax({
            url: ajaxurl,
            type: 'POST',
            data: {
                action: 'convertybot_get_coupon_rule',
                nonce: convertyBotAdmin.nonce,
                rule_id: ruleId
            },
            success: function(response) {
                if (response.success) {
                    populateForm(response.data);
                    $('#modal-title').text(convertyBotAdmin.editCouponRuleText);
                    $('#coupon-rule-modal').show();
                }
            }
        });
    });

    // Delete rule - using event delegation with processing flag to prevent double execution
    let deleteInProgress = false;

    $(document).off('click', '.delete-rule').on('click', '.delete-rule', function(e) {
        e.preventDefault();
        e.stopPropagation();
        e.stopImmediatePropagation();

        // Prevent double execution
        if (deleteInProgress) {
            return false;
        }

        const ruleId = $(this).data('rule-id');

        if (confirm(convertyBotAdmin.confirmDeleteRuleText)) {
            deleteInProgress = true;

            $.ajax({
                url: ajaxurl,
                type: 'POST',
                data: {
                    action: 'convertybot_delete_coupon_rule',
                    nonce: convertyBotAdmin.nonce,
                    rule_id: ruleId
                },
                success: function(response) {
                    if (response.success) {
                        location.reload();
                    } else {
                        alert('Failed to delete rule: ' + response.data);
                        deleteInProgress = false;
                    }
                },
                error: function() {
                    deleteInProgress = false;
                }
            });
        }

        return false;
    });

    // Save rule form
    $('#coupon-rule-form').on('submit', function(e) {
        e.preventDefault();

        const formData = $(this).serialize();
        const action = $('#rule-id').val() ? 'convertybot_update_coupon_rule' : 'convertybot_create_coupon_rule';
        const fullData = formData + '&action=' + action + '&nonce=' + convertyBotAdmin.nonce;

        $.ajax({
            url: ajaxurl,
            type: 'POST',
            data: fullData,
            success: function(response) {
                if (response.success) {
                    $('#coupon-rule-modal').hide();
                    location.reload();
                } else {
                    console.error('Failed to save rule:', response.data);
                    alert('Failed to save rule: ' + response.data);
                }
            },
            error: function(xhr, status, error) {
                console.error('AJAX ERROR:', {
                    status: status,
                    error: error,
                    response: xhr.responseText,
                    statusCode: xhr.status
                });
                alert('AJAX Error: ' + error);
            }
        });
    });

    function clearForm() {
        $('#coupon-rule-form')[0].reset();
        $('#rule-id').val('');
        $('#target-products-field, #target-categories-field').hide();
        clearSelectedItems();
    }

    function populateForm(data) {
        $('#rule-id').val(data.id);
        $('#rule-name').val(data.rule_name);
        $('#rule-type').val(data.rule_type).trigger('change');
        $('#discount-type').val(data.discount_type);
        $('#discount-value').val(data.discount_value);
        $('#max-discount').val(data.max_discount);
        $('#min-cart-amount').val(data.min_cart_amount);
        $('#usage-limit').val(data.usage_limit);
        $('#expiry-hours').val(data.expiry_hours);

        // Populate target IDs and selected items
        if (data.target_ids) {
            $('#target-ids, #target-category-ids').val(data.target_ids);
            loadSelectedItems(data.rule_type, data.target_ids);
        }

        // Populate eligibility conditions
        // Read from direct fields first, fallback to legacy conditions JSON
        if (data.min_engagement_score !== undefined) {
            // New format: direct fields in database
            $('#min-engagement-score').val(data.min_engagement_score || '');
            $('#min-time-spent').val(data.min_time_spent || '');
            $('#min-clicks').val(data.min_clicks || '');
            $('#min-messages').val(data.min_messages || '');
        } else if (data.conditions) {
            // Legacy format: conditions JSON
            try {
                const conditions = typeof data.conditions === 'string' ? JSON.parse(data.conditions) : data.conditions;
                $('#min-engagement-score').val(conditions.min_engagement_score || '');
                $('#min-time-spent').val(conditions.min_time_spent || '');
                $('#min-clicks').val(conditions.min_clicks || '');
                $('#min-messages').val(conditions.min_messages || '');
            } catch (e) {
                console.warn('Failed to parse conditions JSON:', e);
            }
        }
    }

    function clearSelectedItems() {
        $('#selected-products-preview, #selected-categories-preview').html('<div class="no-selection">' + convertyBotAdmin.noSelectionText + '</div>');
        $('#target-ids, #target-category-ids').val('');
        selectedProducts = [];
        selectedCategories = [];
    }

    function loadSelectedItems(ruleType, targetIds) {
        if (!targetIds) return;

        const ids = targetIds.split(',').map(id => parseInt(id.trim())).filter(id => !isNaN(id));
        if (ids.length === 0) return;

        if (ruleType === 'product') {
            selectedProducts = ids;
            loadSelectedProductsDisplay();
        } else if (ruleType === 'category') {
            selectedCategories = ids;
            loadSelectedCategoriesDisplay();
        }
    }

    // Visual picker variables
    let selectedProducts = [];
    let selectedCategories = [];
    let currentProductPage = 1;
    let totalProductPages = 1;
    let currentCategoryParent = 0;
    let categoryBreadcrumb = [{id: 0, name: convertyBotAdmin.allCategoriesText}];

    // Product picker handlers
    $('.open-product-picker').on('click', function() {
        const button = $(this);
        $('#product-picker-modal').show().data('returnFocus', button);
        loadProducts();
        populateProductCategoryFilter();

        // Focus management
        setTimeout(() => {
            $('#product-search').focus();
        }, 100);
    });

    $('#close-product-picker').on('click', function() {
        const modal = $('#product-picker-modal');
        const returnFocus = modal.data('returnFocus');
        modal.hide();
        if (returnFocus) {
            returnFocus.focus();
        }
    });

    $('#product-picker-modal').on('click keydown', function(e) {
        if ((e.type === 'click' && e.target === this) ||
            (e.type === 'keydown' && e.keyCode === 27)) { // Escape key
            $('#close-product-picker').trigger('click');
        }
    });

    // Category picker handlers
    $('.open-category-picker').on('click', function() {
        const button = $(this);
        $('#category-picker-modal').show().data('returnFocus', button);
        loadCategories();

        // Focus management
        setTimeout(() => {
            $('#category-search').focus();
        }, 100);
    });

    $('#close-category-picker').on('click', function() {
        const modal = $('#category-picker-modal');
        const returnFocus = modal.data('returnFocus');
        modal.hide();
        if (returnFocus) {
            returnFocus.focus();
        }
    });

    $('#category-picker-modal').on('click keydown', function(e) {
        if ((e.type === 'click' && e.target === this) ||
            (e.type === 'keydown' && e.keyCode === 27)) { // Escape key
            $('#close-category-picker').trigger('click');
        }
    });

    // Product search and filters
    let productSearchTimer;
    $('#product-search').on('input', function() {
        clearTimeout(productSearchTimer);
        productSearchTimer = setTimeout(() => {
            currentProductPage = 1;
            loadProducts();
        }, 500);
    });

    $('#product-category-filter, #product-stock-filter').on('change', function() {
        currentProductPage = 1;
        loadProducts();
    });

    // Category search
    let categorySearchTimer;
    $('#category-search').on('input', function() {
        clearTimeout(categorySearchTimer);
        categorySearchTimer = setTimeout(() => {
            loadCategories();
        }, 500);
    });

    // Pagination
    $('#prev-products').on('click', function() {
        if (currentProductPage > 1) {
            currentProductPage--;
            loadProducts();
        }
    });

    $('#next-products').on('click', function() {
        if (currentProductPage < totalProductPages) {
            currentProductPage++;
            loadProducts();
        }
    });

    // Selection handlers
    $('#clear-product-selection').on('click', function() {
        selectedProducts = [];
        $('.product-item').removeClass('selected');
        $('.product-checkbox').prop('checked', false);
        updateProductSelectionCount();
    });

    $('#clear-category-selection').on('click', function() {
        selectedCategories = [];
        $('.category-item').removeClass('selected');
        $('.category-checkbox').prop('checked', false);
        updateCategorySelectionCount();
    });

    $('#confirm-product-selection').on('click', function() {
        updateSelectedProductsDisplay();
        $('#product-picker-modal').hide();
    });

    $('#confirm-category-selection').on('click', function() {
        updateSelectedCategoriesDisplay();
        $('#category-picker-modal').hide();
    });

    // Load functions
    function loadProducts() {
        const search = $('#product-search').val();
        const category = $('#product-category-filter').val();
        const stockStatus = $('#product-stock-filter').val();

        $('#products-grid').html('<div class="loading-spinner"><span class="dashicons dashicons-update spin"></span>' + convertyBotAdmin.loadingProductsText + '</div>');

        $.ajax({
            url: ajaxurl,
            type: 'POST',
            data: {
                action: 'convertybot_search_products',
                nonce: convertyBotAdmin.nonce,
                search: search,
                category: category,
                stock_status: stockStatus,
                page: currentProductPage
            },
            success: function(response) {
                if (response.success) {
                    renderProducts(response.data);
                } else {
                    $('#products-grid').html('<div class="error">' + response.data + '</div>');
                }
            },
            error: function() {
                $('#products-grid').html('<div class="error">' + convertyBotAdmin.errorLoadingText + '</div>');
            }
        });
    }

    function renderProducts(data) {
        const productsHtml = data.products.map(product => {
            const isSelected = selectedProducts.includes(product.id);
            const stockStatusClass = product.stock_status || 'instock';

            return `
                <div class="product-item ${isSelected ? 'selected' : ''}" data-product-id="${product.id}">
                    <input type="checkbox" class="product-checkbox" ${isSelected ? 'checked' : ''}>
                    <img src="${product.image_url}" alt="${product.name}" class="product-image" loading="lazy">
                    <div class="product-name">${product.name}</div>
                    <div class="product-meta">SKU: ${product.sku || 'N/A'}</div>
                    <div class="product-price">${product.price}</div>
                    <div class="stock-status ${stockStatusClass}">${stockStatusClass}</div>
                </div>
            `;
        }).join('');

        $('#products-grid').html(productsHtml);

        // Update pagination
        totalProductPages = data.pages;
        currentProductPage = data.current_page;
        $('#current-page-products').text(currentProductPage);
        $('#total-pages-products').text(totalProductPages);
        $('#prev-products').prop('disabled', currentProductPage <= 1);
        $('#next-products').prop('disabled', currentProductPage >= totalProductPages);

        updateProductSelectionCount();

        // Add click and keyboard handlers
        $('.product-item').attr('tabindex', '0').attr('role', 'option').attr('aria-selected', 'false');
        $('.product-item.selected').attr('aria-selected', 'true');

        $('.product-item').on('click keydown', function(e) {
            if (e.type === 'keydown' && e.keyCode !== 13 && e.keyCode !== 32) {
                return; // Only handle Enter (13) and Space (32) keys
            }

            if (e.type === 'keydown') {
                e.preventDefault();
            }

            if (e.target.type !== 'checkbox') {
                const checkbox = $(this).find('.product-checkbox');
                checkbox.prop('checked', !checkbox.prop('checked')).trigger('change');
            }
        });

        $('.product-checkbox').on('change', function() {
            const productId = parseInt($(this).closest('.product-item').data('product-id'));
            const isChecked = $(this).prop('checked');
            const item = $(this).closest('.product-item');

            if (isChecked) {
                if (!selectedProducts.includes(productId)) {
                    selectedProducts.push(productId);
                }
                item.addClass('selected').attr('aria-selected', 'true');
            } else {
                selectedProducts = selectedProducts.filter(id => id !== productId);
                item.removeClass('selected').attr('aria-selected', 'false');
            }

            updateProductSelectionCount();
        });
    }

    function loadCategories() {
        const search = $('#category-search').val();

        $('#categories-grid').html('<div class="loading-spinner"><span class="dashicons dashicons-update spin"></span>' + convertyBotAdmin.loadingCategoriesText + '</div>');

        $.ajax({
            url: ajaxurl,
            type: 'POST',
            data: {
                action: 'convertybot_search_categories',
                nonce: convertyBotAdmin.nonce,
                search: search,
                parent: currentCategoryParent
            },
            success: function(response) {
                if (response.success) {
                    renderCategories(response.data);
                } else {
                    $('#categories-grid').html('<div class="error">' + response.data + '</div>');
                }
            },
            error: function() {
                $('#categories-grid').html('<div class="error">' + convertyBotAdmin.errorLoadingText + '</div>');
            }
        });
    }

    function renderCategories(data) {
        const categoriesHtml = data.categories.map(category => {
            const isSelected = selectedCategories.includes(category.id);
            const hasChildren = category.has_children;
            const imageUrl = category.image_url || 'data:image/svg+xml;base64,PHN2ZyB3aWR0aD0iODAiIGhlaWdodD0iODAiIHZpZXdCb3g9IjAgMCA4MCA4MCIgZmlsbD0ibm9uZSIgeG1sbnM9Imh0dHA6Ly93d3cudzMub3JnLzIwMDAvc3ZnIj48cmVjdCB3aWR0aD0iODAiIGhlaWdodD0iODAiIGZpbGw9IiNmNWY1ZjUiLz48cGF0aCBkPSJNMzAgMjVoMjB2MzBIMzBWMjV6IiBmaWxsPSIjZGRkIi8+PC9zdmc+';

            return `
                <div class="category-item ${isSelected ? 'selected' : ''} ${hasChildren ? 'has-children' : ''}" data-category-id="${category.id}">
                    <input type="checkbox" class="category-checkbox" ${isSelected ? 'checked' : ''}>
                    <img src="${imageUrl}" alt="${category.name}" class="category-image" loading="lazy">
                    <div class="category-name">${category.name}</div>
                    <div class="category-count">${category.count} products</div>
                </div>
            `;
        }).join('');

        $('#categories-grid').html(categoriesHtml);
        updateCategorySelectionCount();
        updateCategoryBreadcrumb();

        // Add click and keyboard handlers with accessibility
        $('.category-item').attr('tabindex', '0').attr('role', 'option').attr('aria-selected', 'false');
        $('.category-item.selected').attr('aria-selected', 'true');
        $('.category-item.has-children').attr('aria-label', function() {
            return $(this).find('.category-name').text() + ' - ' + (convertyBotAdmin.strings.press_enter_to_expand || 'Press Enter to expand');
        });

        $('.category-item').on('click keydown', function(e) {
            if (e.type === 'keydown' && e.keyCode !== 13 && e.keyCode !== 32) {
                return; // Only handle Enter (13) and Space (32) keys
            }

            if (e.type === 'keydown') {
                e.preventDefault();
            }

            if (e.target.type !== 'checkbox') {
                if ($(this).hasClass('has-children') && (!e.ctrlKey && !e.metaKey && e.keyCode !== 32)) {
                    // Navigate into subcategory (Enter key or regular click, but not Ctrl+click or Space)
                    const categoryId = parseInt($(this).data('category-id'));
                    const categoryName = $(this).find('.category-name').text();
                    navigateToCategory(categoryId, categoryName);
                } else {
                    // Toggle selection (Space key, Ctrl+click, or regular click on non-expandable items)
                    const checkbox = $(this).find('.category-checkbox');
                    checkbox.prop('checked', !checkbox.prop('checked')).trigger('change');
                }
            }
        });

        $('.category-checkbox').on('change', function() {
            const categoryId = parseInt($(this).closest('.category-item').data('category-id'));
            const isChecked = $(this).prop('checked');
            const item = $(this).closest('.category-item');

            if (isChecked) {
                if (!selectedCategories.includes(categoryId)) {
                    selectedCategories.push(categoryId);
                }
                item.addClass('selected').attr('aria-selected', 'true');
            } else {
                selectedCategories = selectedCategories.filter(id => id !== categoryId);
                item.removeClass('selected').attr('aria-selected', 'false');
            }

            updateCategorySelectionCount();
        });
    }

    function navigateToCategory(categoryId, categoryName) {
        currentCategoryParent = categoryId;
        if (categoryId > 0) {
            categoryBreadcrumb.push({id: categoryId, name: categoryName});
        }
        loadCategories();
    }

    function updateCategoryBreadcrumb() {
        const breadcrumbHtml = categoryBreadcrumb.map((item, index) => {
            const isLast = index === categoryBreadcrumb.length - 1;
            return `
                <button class="breadcrumb-item ${isLast ? 'active' : ''}" data-parent="${item.id}">
                    ${index === 0 ? '<span class="dashicons dashicons-admin-home"></span>' : ''}
                    ${item.name}
                </button>
            `;
        }).join('');

        $('#category-breadcrumb').html(breadcrumbHtml);

        // Add breadcrumb click handlers
        $('.breadcrumb-item').on('click', function() {
            const parentId = parseInt($(this).data('parent'));
            const clickedIndex = categoryBreadcrumb.findIndex(item => item.id === parentId);

            if (clickedIndex !== -1) {
                categoryBreadcrumb = categoryBreadcrumb.slice(0, clickedIndex + 1);
                currentCategoryParent = parentId;
                loadCategories();
            }
        });
    }

    function populateProductCategoryFilter() {
        $.ajax({
            url: ajaxurl,
            type: 'POST',
            data: {
                action: 'convertybot_search_categories',
                nonce: convertyBotAdmin.nonce,
                parent: 0
            },
            success: function(response) {
                if (response.success) {
                    const options = response.data.categories.map(category =>
                        `<option value="${category.id}">${category.name}</option>`
                    ).join('');
                    $('#product-category-filter').html('<option value="">' + convertyBotAdmin.allCategoriesText + '</option>' + options);
                }
            }
        });
    }

    function updateProductSelectionCount() {
        $('#selected-products-count').text(selectedProducts.length);
    }

    function updateCategorySelectionCount() {
        $('#selected-categories-count').text(selectedCategories.length);
    }

    function updateSelectedProductsDisplay() {
        $('#target-ids').val(selectedProducts.join(','));
        if (selectedProducts.length === 0) {
            $('#selected-products-preview').html('<div class="no-selection">' + convertyBotAdmin.noSelectionText + '</div>');
        } else {
            loadSelectedProductsDisplay();
        }
    }

    function updateSelectedCategoriesDisplay() {
        $('#target-category-ids').val(selectedCategories.join(','));
        if (selectedCategories.length === 0) {
            $('#selected-categories-preview').html('<div class="no-selection">' + convertyBotAdmin.noSelectionText + '</div>');
        } else {
            loadSelectedCategoriesDisplay();
        }
    }

    function loadSelectedProductsDisplay() {
        if (selectedProducts.length === 0) return;

        $.ajax({
            url: ajaxurl,
            type: 'POST',
            data: {
                action: 'convertybot_search_products',
                nonce: convertyBotAdmin.nonce,
                product_ids: selectedProducts.join(','),
                page: 1,
                per_page: 100
            },
            success: function(response) {
                if (response.success && response.data.products) {
                    renderSelectedItems(response.data.products, 'products');
                }
            }
        });
    }

    function loadSelectedCategoriesDisplay() {
        if (selectedCategories.length === 0) return;

        $.ajax({
            url: ajaxurl,
            type: 'POST',
            data: {
                action: 'convertybot_search_categories',
                nonce: convertyBotAdmin.nonce,
                category_ids: selectedCategories.join(',')
            },
            success: function(response) {
                if (response.success && response.data.categories) {
                    renderSelectedItems(response.data.categories, 'categories');
                }
            }
        });
    }

    function renderSelectedItems(items, type) {
        const isProduct = type === 'products';
        const containerId = isProduct ? '#selected-products-preview' : '#selected-categories-preview';

        const itemsHtml = items.map(item => {
            const imageUrl = isProduct ? item.image_url : (item.image_url || 'data:image/svg+xml;base64,PHN2ZyB3aWR0aD0iNDAiIGhlaWdodD0iNDAiIHZpZXdCb3g9IjAgMCA0MCA0MCIgZmlsbD0ibm9uZSIgeG1sbnM9Imh0dHA6Ly93d3cudzMub3JnLzIwMDAvc3ZnIj48cmVjdCB3aWR0aD0iNDAiIGhlaWdodD0iNDAiIGZpbGw9IiNmNWY1ZjUiLz48cGF0aCBkPSJNMTUgMTJoMTB2MTZIMTVWMTJ6IiBmaWxsPSIjZGRkIi8+PC9zdmc+');
            const meta = isProduct ? (item.sku ? `SKU: ${item.sku}` : item.price) : `${item.count || 0} products`;

            return `
                <div class="selected-item" data-item-id="${item.id}">
                    <img src="${imageUrl}" alt="${item.name}">
                    <div class="selected-item-info">
                        <div class="selected-item-name">${item.name}</div>
                        <div class="selected-item-meta">${meta}</div>
                    </div>
                    <button type="button" class="selected-item-remove" data-item-id="${item.id}">
                        <span class="dashicons dashicons-no-alt"></span>
                    </button>
                </div>
            `;
        }).join('');

        $(containerId).html(itemsHtml);

        // Add remove handlers
        $('.selected-item-remove').on('click', function() {
            const itemId = parseInt($(this).data('item-id'));
            if (isProduct) {
                selectedProducts = selectedProducts.filter(id => id !== itemId);
                updateSelectedProductsDisplay();
            } else {
                selectedCategories = selectedCategories.filter(id => id !== itemId);
                updateSelectedCategoriesDisplay();
            }
        });
    }
});
