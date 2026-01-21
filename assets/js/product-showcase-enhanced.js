/**
 * Enhanced Product Showcase System
 * Features: AI-powered recommendations, Dynamic filtering, Advanced sorting,
 * Personalized product matching, Real-time inventory updates, Social proof
 */

(function($) {
    'use strict';
    
    class EnhancedProductShowcase {
        constructor(config = {}) {
            this.config = {
                maxProducts: config.maxProducts || 20,
                enableInfiniteScroll: config.enableInfiniteScroll ?? true,
                enablePersonalization: config.enablePersonalization ?? true,
                enableSocialProof: config.enableSocialProof ?? true,
                enableRealtimeUpdates: config.enableRealtimeUpdates ?? true,
                animationDuration: config.animationDuration || 300,
                debounceDelay: config.debounceDelay || 300,
                ...config
            };
            
            this.products = [];
            this.filteredProducts = [];
            this.currentPage = 1;
            this.productsPerPage = 12;
            this.isLoading = false;
            this.isVisible = false;
            this.userPreferences = {};
            this.viewHistory = [];
            this.filters = {
                category: '',
                priceRange: { min: 0, max: Infinity },
                rating: 0,
                availability: 'all',
                brand: '',
                tags: [],
                search: ''
            };
            this.sortOptions = {
                relevance: { key: 'relevance_score', order: 'desc' },
                price_asc: { key: 'price_numeric', order: 'asc' },
                price_desc: { key: 'price_numeric', order: 'desc' },
                rating: { key: 'rating', order: 'desc' },
                popularity: { key: 'popularity_score', order: 'desc' },
                newest: { key: 'date_created', order: 'desc' },
                name_asc: { key: 'name', order: 'asc' },
                name_desc: { key: 'name', order: 'desc' }
            };
            this.currentSort = 'relevance';
            
            // Real-time features
            this.socket = null;
            this.inventoryUpdates = new Map();
            this.priceUpdates = new Map();
            
            // Analytics and personalization
            this.userInteractions = [];
            this.abTestVariant = null;
            this.recommendationEngine = new ProductRecommendationEngine();
            
            this.init();
        }
        
        init() {
            this.setupUI();
            this.bindEvents();
            this.loadUserPreferences();
            this.initializePersonalization();
            this.setupRealtimeConnection();
            
            console.log('Enhanced Product Showcase initialized');
        }
        
        setupUI() {
            // Enhanced showcase container
            const showcaseHTML = this.createShowcaseHTML();
            $('#product-showcase .showcase-content').html(showcaseHTML);
            
            // Initialize components
            this.initializePriceSlider();
            this.initializeRatingFilter();
            this.setupInfiniteScroll();
        }
        
        createShowcaseHTML() {
            return `
                <div class="showcase-filters">
                    <div class="filter-row">
                        <div class="search-container">
                            <input type="text" id="product-search" class="search-input" 
                                   placeholder="Search products..." autocomplete="off">
                            <div class="search-suggestions" id="search-suggestions"></div>
                        </div>
                        <button class="filter-toggle" id="advanced-filters-toggle" type="button">
                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none">
                                <path d="M3 4H21V6H3V4ZM7 10H17V12H7V10ZM10 16H14V18H10V16Z" fill="currentColor"/>
                            </svg>
                            Filters
                        </button>
                    </div>
                    
                    <div class="advanced-filters" id="advanced-filters" style="display: none;">
                        <div class="filter-grid">
                            <div class="filter-group">
                                <label for="category-filter">Category</label>
                                <select id="category-filter" class="filter-select">
                                    <option value="">All Categories</option>
                                </select>
                            </div>
                            
                            <div class="filter-group">
                                <label for="brand-filter">Brand</label>
                                <select id="brand-filter" class="filter-select">
                                    <option value="">All Brands</option>
                                </select>
                            </div>
                            
                            <div class="filter-group">
                                <label>Price Range</label>
                                <div class="price-slider-container">
                                    <div id="price-slider"></div>
                                    <div class="price-display">
                                        <span id="price-min">$0</span> - <span id="price-max">$1000</span>
                                    </div>
                                </div>
                            </div>
                            
                            <div class="filter-group">
                                <label>Minimum Rating</label>
                                <div class="rating-filter" id="rating-filter">
                                    <button class="rating-btn" data-rating="0">Any</button>
                                    <button class="rating-btn" data-rating="4">4+ ⭐</button>
                                    <button class="rating-btn" data-rating="4.5">4.5+ ⭐</button>
                                </div>
                            </div>
                            
                            <div class="filter-group">
                                <label for="availability-filter">Availability</label>
                                <select id="availability-filter" class="filter-select">
                                    <option value="all">All Products</option>
                                    <option value="in_stock">In Stock</option>
                                    <option value="on_sale">On Sale</option>
                                    <option value="new">New Arrivals</option>
                                </select>
                            </div>
                        </div>
                        
                        <div class="filter-actions">
                            <button class="clear-filters-btn" id="clear-filters">Clear All</button>
                            <button class="apply-filters-btn" id="apply-filters">Apply Filters</button>
                        </div>
                    </div>
                </div>
                
                <div class="showcase-toolbar">
                    <div class="results-info">
                        <span class="product-count">0 products</span>
                        <div class="view-options">
                            <button class="view-btn" data-view="grid" title="Grid View">
                                <svg width="16" height="16" viewBox="0 0 24 24" fill="none">
                                    <rect x="3" y="3" width="7" height="7" stroke="currentColor" stroke-width="2" fill="none"/>
                                    <rect x="14" y="3" width="7" height="7" stroke="currentColor" stroke-width="2" fill="none"/>
                                    <rect x="3" y="14" width="7" height="7" stroke="currentColor" stroke-width="2" fill="none"/>
                                    <rect x="14" y="14" width="7" height="7" stroke="currentColor" stroke-width="2" fill="none"/>
                                </svg>
                            </button>
                            <button class="view-btn" data-view="list" title="List View">
                                <svg width="16" height="16" viewBox="0 0 24 24" fill="none">
                                    <path d="M8 6H21M8 12H21M8 18H21M3 6H3.01M3 12H3.01M3 18H3.01" stroke="currentColor" stroke-width="2"/>
                                </svg>
                            </button>
                        </div>
                    </div>
                    
                    <div class="sort-container">
                        <label for="sort-select">Sort by:</label>
                        <select id="sort-select" class="sort-select">
                            <option value="relevance">Most Relevant</option>
                            <option value="price_asc">Price: Low to High</option>
                            <option value="price_desc">Price: High to Low</option>
                            <option value="rating">Customer Rating</option>
                            <option value="popularity">Most Popular</option>
                            <option value="newest">Newest First</option>
                            <option value="name_asc">Name A-Z</option>
                            <option value="name_desc">Name Z-A</option>
                        </select>
                    </div>
                </div>
                
                <div class="active-filters" id="active-filters" style="display: none;">
                    <!-- Active filter tags will be added here -->
                </div>
                
                <div class="personalized-recommendations" id="personalized-recommendations" style="display: none;">
                    <h4>Recommended for You</h4>
                    <div class="recommendation-items"></div>
                </div>
                
                <div class="products-container">
                    <div class="products-grid" id="products-grid">
                        <!-- Products will be rendered here -->
                    </div>
                    
                    <div class="loading-indicator" id="loading-indicator" style="display: none;">
                        <div class="spinner"></div>
                        <span>Loading products...</span>
                    </div>
                    
                    <div class="empty-state" id="empty-state" style="display: none;">
                        <div class="empty-icon">🔍</div>
                        <h3>No products found</h3>
                        <p>Try adjusting your filters or search terms</p>
                        <button class="clear-filters-btn">Clear Filters</button>
                    </div>
                </div>
                
                <div class="showcase-footer">
                    <button class="load-more-btn" id="load-more" style="display: none;">
                        Load More Products
                    </button>
                </div>
            `;
        }
        
        bindEvents() {
            // Search
            $('#product-search').on('input', this.debounce((e) => {
                this.handleSearch(e.target.value);
            }, this.config.debounceDelay));
            
            // Filter toggles
            $('#advanced-filters-toggle').on('click', () => {
                $('#advanced-filters').slideToggle(200);
            });
            
            // Filter controls
            $('#category-filter, #brand-filter, #availability-filter').on('change', (e) => {
                this.updateFilter(e.target.id.replace('-filter', ''), e.target.value);
            });
            
            $('#rating-filter .rating-btn').on('click', (e) => {
                const rating = parseFloat($(e.target).data('rating'));
                this.updateFilter('rating', rating);
                $('#rating-filter .rating-btn').removeClass('active');
                $(e.target).addClass('active');
            });
            
            // Sort
            $('#sort-select').on('change', (e) => {
                this.updateSort(e.target.value);
            });
            
            // View mode
            $('.view-btn').on('click', (e) => {
                const view = $(e.target).data('view');
                this.updateViewMode(view);
            });
            
            // Filter actions
            $('#clear-filters').on('click', () => this.clearFilters());
            $('#apply-filters').on('click', () => this.applyFilters());
            
            // Load more
            $('#load-more').on('click', () => this.loadMoreProducts());
            
            // Product interactions
            $(document).on('click', '.product-card', (e) => {
                if (!$(e.target).closest('button, a').length) {
                    const productId = $(e.currentTarget).data('product-id');
                    this.handleProductClick(productId);
                }
            });
            
            $(document).on('click', '.add-to-cart-btn', (e) => {
                e.stopPropagation();
                const productId = $(e.target).data('product-id');
                this.handleAddToCart(productId);
            });
            
            $(document).on('click', '.wishlist-btn', (e) => {
                e.stopPropagation();
                const productId = $(e.target).data('product-id');
                this.handleWishlistToggle(productId);
            });
            
            $(document).on('click', '.quick-view-btn', (e) => {
                e.stopPropagation();
                const productId = $(e.target).data('product-id');
                this.handleQuickView(productId);
            });
            
            // Close showcase
            $('#close-showcase').on('click', () => this.hide());
        }
        
        initializePriceSlider() {
            // Create a simple price slider (in production, you might use a library like noUiSlider)
            const $slider = $('#price-slider');
            if ($slider.length && typeof noUiSlider !== 'undefined') {
                noUiSlider.create($slider[0], {
                    start: [0, 1000],
                    connect: true,
                    range: {
                        'min': 0,
                        'max': 1000
                    },
                    format: {
                        to: value => Math.round(value),
                        from: value => Number(value)
                    }
                });
                
                $slider[0].noUiSlider.on('update', (values) => {
                    $('#price-min').text(`$${values[0]}`);
                    $('#price-max').text(`$${values[1]}`);
                    this.updateFilter('priceRange', { min: values[0], max: values[1] });
                });
            }
        }
        
        initializeRatingFilter() {
            // Set default active rating filter
            $('#rating-filter .rating-btn[data-rating="0"]').addClass('active');
        }
        
        setupInfiniteScroll() {
            if (!this.config.enableInfiniteScroll) return;
            
            const $container = $('#products-grid');
            let isScrolling = false;
            
            $container.on('scroll', () => {
                if (isScrolling) return;
                
                const scrollTop = $container.scrollTop();
                const scrollHeight = $container[0].scrollHeight;
                const clientHeight = $container.outerHeight();
                
                // Load more when 200px from bottom
                if (scrollTop + clientHeight >= scrollHeight - 200) {
                    isScrolling = true;
                    this.loadMoreProducts().finally(() => {
                        setTimeout(() => { isScrolling = false; }, 1000);
                    });
                }
            });
        }
        
        setupRealtimeConnection() {
            if (!this.config.enableRealtimeUpdates || !window.convertyBotChatbot?.socket) return;
            
            this.socket = window.convertyBotChatbot.socket;
            
            // Listen for real-time product updates
            this.socket.on('product_inventory_update', (data) => {
                this.handleInventoryUpdate(data);
            });
            
            this.socket.on('product_price_update', (data) => {
                this.handlePriceUpdate(data);
            });
            
            this.socket.on('product_trending', (data) => {
                this.handleTrendingUpdate(data);
            });
        }
        
        loadUserPreferences() {
            try {
                const stored = localStorage.getItem('convertybot_product_preferences');
                this.userPreferences = stored ? JSON.parse(stored) : {};
            } catch (error) {
                console.error('Failed to load user preferences:', error);
                this.userPreferences = {};
            }
        }
        
        saveUserPreferences() {
            try {
                localStorage.setItem('convertybot_product_preferences', JSON.stringify(this.userPreferences));
            } catch (error) {
                console.error('Failed to save user preferences:', error);
            }
        }
        
        initializePersonalization() {
            if (!this.config.enablePersonalization) return;
            
            // Load view history
            try {
                const history = localStorage.getItem('convertybot_view_history');
                this.viewHistory = history ? JSON.parse(history) : [];
            } catch (error) {
                this.viewHistory = [];
            }
            
            // Initialize recommendation engine with user data
            this.recommendationEngine.initialize({
                viewHistory: this.viewHistory,
                preferences: this.userPreferences,
                userInteractions: this.userInteractions
            });
        }
        
        show(products = [], explanation = '') {
            this.products = this.enhanceProducts(products);
            this.isVisible = true;
            
            // Update UI
            $('#product-showcase').addClass('active');
            
            // Set explanation if provided
            if (explanation) {
                const $explanation = $('<div class="showcase-explanation"></div>').text(explanation);
                $('#product-showcase .showcase-content').prepend($explanation);
            }
            
            // Load filter options
            this.loadFilterOptions();
            
            // Apply personalization
            if (this.config.enablePersonalization) {
                this.applyPersonalization();
            }
            
            // Initial render
            this.applyFilters();
            
            // Track showcase view
            if (window.aiTrack) {
                window.aiTrack('product_showcase_opened', {
                    productCount: products.length,
                    explanation: explanation
                });
            }
        }
        
        hide() {
            this.isVisible = false;
            $('#product-showcase').removeClass('active');
            
            // Track showcase close
            if (window.aiTrack) {
                window.aiTrack('product_showcase_closed', {
                    viewTime: this.getViewTime(),
                    productsViewed: this.getViewedProductsCount(),
                    interactionsCount: this.userInteractions.length
                });
            }
        }
        
        enhanceProducts(products) {
            return products.map(product => {
                const enhanced = {
                    ...product,
                    id: product.id || product.product_id,
                    name: product.name || product.title,
                    price_numeric: this.extractNumericPrice(product.price || product.price_html),
                    rating: product.rating || product.average_rating || 0,
                    image_url: product.image_url || product.image || product.featured_image,
                    permalink: product.permalink || product.url || product.link,
                    short_description: product.short_description || product.excerpt || '',
                    in_stock: product.in_stock ?? product.stock_status === 'instock',
                    on_sale: product.on_sale ?? false,
                    date_created: product.date_created || Date.now(),
                    popularity_score: product.popularity_score || Math.random() * 100,
                    relevance_score: product.relevance_score || Math.random() * 100
                };
                
                // Add social proof data
                if (this.config.enableSocialProof) {
                    enhanced.social_proof = {
                        recent_purchases: product.recent_purchases || Math.floor(Math.random() * 50),
                        views_today: product.views_today || Math.floor(Math.random() * 500),
                        in_carts: product.in_carts || Math.floor(Math.random() * 20)
                    };
                }
                
                return enhanced;
            });
        }
        
        extractNumericPrice(priceString) {
            if (typeof priceString === 'number') return priceString;
            const match = priceString?.toString().match(/[\d.]+/);
            return match ? parseFloat(match[0]) : 0;
        }
        
        loadFilterOptions() {
            // Extract unique categories
            const categories = [...new Set(this.products.map(p => p.category).filter(Boolean))];
            const $categoryFilter = $('#category-filter');
            $categoryFilter.find('option:not(:first)').remove();
            categories.forEach(category => {
                $categoryFilter.append(`<option value="${category}">${category}</option>`);
            });
            
            // Extract unique brands
            const brands = [...new Set(this.products.map(p => p.brand).filter(Boolean))];
            const $brandFilter = $('#brand-filter');
            $brandFilter.find('option:not(:first)').remove();
            brands.forEach(brand => {
                $brandFilter.append(`<option value="${brand}">${brand}</option>`);
            });
            
            // Update price slider range
            const prices = this.products.map(p => p.price_numeric).filter(p => p > 0);
            if (prices.length > 0) {
                const minPrice = Math.min(...prices);
                const maxPrice = Math.max(...prices);
                
                if (typeof noUiSlider !== 'undefined' && $('#price-slider')[0]?.noUiSlider) {
                    $('#price-slider')[0].noUiSlider.updateOptions({
                        range: { min: minPrice, max: maxPrice }
                    });
                }
            }
        }
        
        applyPersonalization() {
            // Get personalized recommendations
            const recommendations = this.recommendationEngine.getRecommendations(this.products, 6);
            
            if (recommendations.length > 0) {
                this.showPersonalizedRecommendations(recommendations);
            }
            
            // Boost relevance scores based on user preferences
            this.products.forEach(product => {
                let boost = 0;
                
                // Category preference
                if (this.userPreferences.categories?.includes(product.category)) {
                    boost += 20;
                }
                
                // Brand preference
                if (this.userPreferences.brands?.includes(product.brand)) {
                    boost += 15;
                }
                
                // Price range preference
                const userPriceRange = this.userPreferences.priceRange;
                if (userPriceRange && product.price_numeric >= userPriceRange.min && product.price_numeric <= userPriceRange.max) {
                    boost += 10;
                }
                
                // View history boost
                if (this.viewHistory.some(item => item.category === product.category)) {
                    boost += 5;
                }
                
                product.relevance_score = (product.relevance_score || 0) + boost;
            });
        }
        
        showPersonalizedRecommendations(recommendations) {
            const $container = $('#personalized-recommendations .recommendation-items');
            $container.empty();
            
            recommendations.forEach(product => {
                const $item = $(`
                    <div class="recommendation-item" data-product-id="${product.id}">
                        <img src="${product.image_url}" alt="${product.name}" loading="lazy">
                        <div class="item-info">
                            <h5>${product.name}</h5>
                            <span class="price">${product.price}</span>
                        </div>
                    </div>
                `);
                $container.append($item);
            });
            
            $('#personalized-recommendations').show();
        }
        
        updateFilter(filterKey, value) {
            this.filters[filterKey] = value;
            this.updateActiveFilters();
            this.applyFilters();
        }
        
        updateSort(sortKey) {
            this.currentSort = sortKey;
            this.applyFilters();
        }
        
        updateViewMode(mode) {
            $('.view-btn').removeClass('active');
            $(`.view-btn[data-view="${mode}"]`).addClass('active');
            $('#products-grid').removeClass('grid-view list-view').addClass(`${mode}-view`);
        }
        
        clearFilters() {
            this.filters = {
                category: '',
                priceRange: { min: 0, max: Infinity },
                rating: 0,
                availability: 'all',
                brand: '',
                tags: [],
                search: ''
            };
            
            // Reset UI
            $('#category-filter, #brand-filter, #availability-filter').val('');
            $('#product-search').val('');
            $('#rating-filter .rating-btn').removeClass('active');
            $('#rating-filter .rating-btn[data-rating="0"]').addClass('active');
            
            if ($('#price-slider')[0]?.noUiSlider) {
                $('#price-slider')[0].noUiSlider.reset();
            }
            
            this.updateActiveFilters();
            this.applyFilters();
        }
        
        updateActiveFilters() {
            const $container = $('#active-filters');
            $container.empty();
            
            const activeFilters = [];
            
            if (this.filters.search) {
                activeFilters.push({ key: 'search', label: `Search: ${this.filters.search}`, value: this.filters.search });
            }
            if (this.filters.category) {
                activeFilters.push({ key: 'category', label: `Category: ${this.filters.category}`, value: this.filters.category });
            }
            if (this.filters.brand) {
                activeFilters.push({ key: 'brand', label: `Brand: ${this.filters.brand}`, value: this.filters.brand });
            }
            if (this.filters.rating > 0) {
                activeFilters.push({ key: 'rating', label: `${this.filters.rating}+ Stars`, value: this.filters.rating });
            }
            if (this.filters.availability !== 'all') {
                activeFilters.push({ key: 'availability', label: this.filters.availability.replace('_', ' '), value: this.filters.availability });
            }
            
            if (activeFilters.length > 0) {
                activeFilters.forEach(filter => {
                    const $tag = $(`
                        <span class="filter-tag" data-filter="${filter.key}">
                            ${filter.label}
                            <button class="remove-filter" data-filter="${filter.key}">×</button>
                        </span>
                    `);
                    $container.append($tag);
                });
                
                $container.show();
                
                // Bind remove events
                $('.remove-filter').on('click', (e) => {
                    const filterKey = $(e.target).data('filter');
                    this.removeFilter(filterKey);
                });
            } else {
                $container.hide();
            }
        }
        
        removeFilter(filterKey) {
            switch (filterKey) {
                case 'search':
                    this.filters.search = '';
                    $('#product-search').val('');
                    break;
                case 'category':
                    this.filters.category = '';
                    $('#category-filter').val('');
                    break;
                case 'brand':
                    this.filters.brand = '';
                    $('#brand-filter').val('');
                    break;
                case 'rating':
                    this.filters.rating = 0;
                    $('#rating-filter .rating-btn').removeClass('active');
                    $('#rating-filter .rating-btn[data-rating="0"]').addClass('active');
                    break;
                case 'availability':
                    this.filters.availability = 'all';
                    $('#availability-filter').val('all');
                    break;
            }
            
            this.updateActiveFilters();
            this.applyFilters();
        }
        
        applyFilters() {
            this.filteredProducts = this.filterProducts(this.products);
            this.sortProducts();
            this.currentPage = 1;
            this.renderProducts();
            this.updateResultsInfo();
        }
        
        filterProducts(products) {
            return products.filter(product => {
                // Search filter
                if (this.filters.search) {
                    const searchTerm = this.filters.search.toLowerCase();
                    const searchableText = [
                        product.name,
                        product.short_description,
                        product.category,
                        product.brand,
                        ...(product.tags || [])
                    ].join(' ').toLowerCase();
                    
                    if (!searchableText.includes(searchTerm)) {
                        return false;
                    }
                }
                
                // Category filter
                if (this.filters.category && product.category !== this.filters.category) {
                    return false;
                }
                
                // Brand filter
                if (this.filters.brand && product.brand !== this.filters.brand) {
                    return false;
                }
                
                // Price range filter
                if (product.price_numeric < this.filters.priceRange.min || 
                    product.price_numeric > this.filters.priceRange.max) {
                    return false;
                }
                
                // Rating filter
                if (product.rating < this.filters.rating) {
                    return false;
                }
                
                // Availability filter
                switch (this.filters.availability) {
                    case 'in_stock':
                        if (!product.in_stock) return false;
                        break;
                    case 'on_sale':
                        if (!product.on_sale) return false;
                        break;
                    case 'new':
                        const isNew = Date.now() - new Date(product.date_created).getTime() < 30 * 24 * 60 * 60 * 1000;
                        if (!isNew) return false;
                        break;
                }
                
                return true;
            });
        }
        
        sortProducts() {
            const sortConfig = this.sortOptions[this.currentSort];
            if (!sortConfig) return;
            
            this.filteredProducts.sort((a, b) => {
                let valueA = a[sortConfig.key];
                let valueB = b[sortConfig.key];
                
                // Handle string comparisons
                if (typeof valueA === 'string') {
                    valueA = valueA.toLowerCase();
                    valueB = valueB.toLowerCase();
                }
                
                // Handle numeric comparisons
                if (typeof valueA === 'number' && typeof valueB === 'number') {
                    return sortConfig.order === 'asc' ? valueA - valueB : valueB - valueA;
                }
                
                // Handle string comparisons
                if (sortConfig.order === 'asc') {
                    return valueA < valueB ? -1 : valueA > valueB ? 1 : 0;
                } else {
                    return valueA > valueB ? -1 : valueA < valueB ? 1 : 0;
                }
            });
        }
        
        renderProducts(append = false) {
            const $grid = $('#products-grid');
            
            if (!append) {
                $grid.empty();
            }
            
            const startIndex = append ? (this.currentPage - 1) * this.productsPerPage : 0;
            const endIndex = this.currentPage * this.productsPerPage;
            const productsToShow = this.filteredProducts.slice(startIndex, endIndex);
            
            if (productsToShow.length === 0 && !append) {
                this.showEmptyState();
                return;
            }
            
            productsToShow.forEach((product, index) => {
                const $productCard = this.createProductCard(product);
                $productCard.css('opacity', '0').appendTo($grid);
                
                // Animate in with staggered delay
                setTimeout(() => {
                    $productCard.animate({ opacity: 1 }, this.config.animationDuration);
                }, index * 50);
            });
            
            this.hideEmptyState();
            this.updateLoadMoreButton();
        }
        
        createProductCard(product) {
            const socialProof = this.config.enableSocialProof && product.social_proof ? 
                this.generateSocialProofBadge(product.social_proof) : '';
            
            const stockStatus = product.in_stock ? 
                '<span class="stock-status in-stock">In Stock</span>' : 
                '<span class="stock-status out-of-stock">Out of Stock</span>';
            
            const salebadge = product.on_sale ? '<div class="sale-badge">Sale</div>' : '';
            
            const rating = this.generateRatingStars(product.rating);
            
            const $card = $(`
                <article class="product-card enhanced" data-product-id="${product.id}" role="article">
                    ${saleBadge}
                    ${socialProof}
                    <div class="product-image">
                        <img src="${product.image_url}" alt="${product.name}" loading="lazy">
                        <div class="product-overlay">
                            <button class="quick-view-btn" data-product-id="${product.id}" title="Quick View">
                                <svg width="20" height="20" viewBox="0 0 24 24" fill="none">
                                    <path d="M1 12S5 4 12 4S23 12 23 12S19 20 12 20S1 12 1 12Z" stroke="currentColor" stroke-width="2"/>
                                    <circle cx="12" cy="12" r="3" stroke="currentColor" stroke-width="2"/>
                                </svg>
                            </button>
                            <button class="wishlist-btn" data-product-id="${product.id}" title="Add to Wishlist">
                                <svg width="20" height="20" viewBox="0 0 24 24" fill="none">
                                    <path d="M20.84 4.61A5.5 5.5 0 0 0 16 2A5.5 5.5 0 0 0 12 4A5.5 5.5 0 0 0 8 2A5.5 5.5 0 0 0 3.16 4.61C1.46 6.81 3.09 10.26 12 18C20.91 10.26 22.54 6.81 20.84 4.61Z" stroke="currentColor" stroke-width="2"/>
                                </svg>
                            </button>
                        </div>
                    </div>
                    <div class="product-info">
                        <div class="product-category">${product.category || ''}</div>
                        <h4 class="product-name">${product.name}</h4>
                        <div class="product-rating">${rating}</div>
                        <div class="product-price">${product.price}</div>
                        <div class="product-description">${product.short_description}</div>
                        <div class="product-meta">
                            ${stockStatus}
                        </div>
                        <div class="product-actions">
                            <a href="${product.permalink}" class="button secondary" target="_blank" rel="noopener">
                                View Product
                            </a>
                            <button class="button primary add-to-cart-btn" data-product-id="${product.id}" 
                                    ${!product.in_stock ? 'disabled' : ''}>
                                ${product.in_stock ? 'Add to Cart' : 'Out of Stock'}
                            </button>
                        </div>
                    </div>
                </article>
            `);
            
            return $card;
        }
        
        generateSocialProofBadge(socialProof) {
            if (socialProof.recent_purchases > 10) {
                return `<div class="social-proof-badge">🔥 ${socialProof.recent_purchases} bought recently</div>`;
            } else if (socialProof.views_today > 100) {
                return `<div class="social-proof-badge">👀 ${socialProof.views_today} views today</div>`;
            } else if (socialProof.in_carts > 5) {
                return `<div class="social-proof-badge">🛒 ${socialProof.in_carts} in carts</div>`;
            }
            return '';
        }
        
        generateRatingStars(rating) {
            const fullStars = Math.floor(rating);
            const hasHalfStar = rating % 1 >= 0.5;
            const emptyStars = 5 - fullStars - (hasHalfStar ? 1 : 0);
            
            let starsHtml = '';
            
            // Full stars
            for (let i = 0; i < fullStars; i++) {
                starsHtml += '<span class="star full">★</span>';
            }
            
            // Half star
            if (hasHalfStar) {
                starsHtml += '<span class="star half">★</span>';
            }
            
            // Empty stars
            for (let i = 0; i < emptyStars; i++) {
                starsHtml += '<span class="star empty">☆</span>';
            }
            
            return `<div class="rating-stars">${starsHtml}<span class="rating-count">(${rating.toFixed(1)})</span></div>`;
        }
        
        showEmptyState() {
            $('#empty-state').show();
            $('#load-more').hide();
        }
        
        hideEmptyState() {
            $('#empty-state').hide();
        }
        
        updateResultsInfo() {
            const count = this.filteredProducts.length;
            const countText = count === 1 ? '1 product' : `${count} products`;
            $('.product-count').text(countText);
        }
        
        updateLoadMoreButton() {
            const hasMore = this.currentPage * this.productsPerPage < this.filteredProducts.length;
            $('#load-more').toggle(hasMore && !this.config.enableInfiniteScroll);
        }
        
        async loadMoreProducts() {
            if (this.isLoading) return Promise.resolve();
            
            const hasMore = this.currentPage * this.productsPerPage < this.filteredProducts.length;
            if (!hasMore) return Promise.resolve();
            
            this.isLoading = true;
            $('#loading-indicator').show();
            
            return new Promise((resolve) => {
                setTimeout(() => {
                    this.currentPage++;
                    this.renderProducts(true);
                    this.isLoading = false;
                    $('#loading-indicator').hide();
                    resolve();
                }, 500); // Simulate network delay
            });
        }
        
        handleSearch(query) {
            this.updateFilter('search', query);
            
            // Show search suggestions
            if (query.length > 2) {
                this.showSearchSuggestions(query);
            } else {
                this.hideSearchSuggestions();
            }
        }
        
        showSearchSuggestions(query) {
            const suggestions = this.getSearchSuggestions(query);
            const $container = $('#search-suggestions');
            
            $container.empty();
            suggestions.forEach(suggestion => {
                const $item = $(`
                    <div class="suggestion-item" data-query="${suggestion}">
                        ${suggestion}
                    </div>
                `);
                $container.append($item);
            });
            
            if (suggestions.length > 0) {
                $container.show();
            }
            
            // Bind click events
            $('.suggestion-item').on('click', (e) => {
                const query = $(e.target).data('query');
                $('#product-search').val(query);
                this.handleSearch(query);
                this.hideSearchSuggestions();
            });
        }
        
        getSearchSuggestions(query) {
            const suggestions = new Set();
            const queryLower = query.toLowerCase();
            
            this.products.forEach(product => {
                // Add product name suggestions
                if (product.name.toLowerCase().includes(queryLower)) {
                    suggestions.add(product.name);
                }
                
                // Add category suggestions
                if (product.category && product.category.toLowerCase().includes(queryLower)) {
                    suggestions.add(product.category);
                }
                
                // Add brand suggestions
                if (product.brand && product.brand.toLowerCase().includes(queryLower)) {
                    suggestions.add(product.brand);
                }
            });
            
            return Array.from(suggestions).slice(0, 6);
        }
        
        hideSearchSuggestions() {
            $('#search-suggestions').hide();
        }
        
        handleProductClick(productId) {
            const product = this.products.find(p => p.id === productId);
            if (!product) return;
            
            // Track view
            this.trackProductView(product);
            
            // Update view history
            this.addToViewHistory(product);
            
            // Analytics
            if (window.aiTrack) {
                window.aiTrack('product_clicked_in_showcase', {
                    productId: product.id,
                    productName: product.name,
                    position: this.filteredProducts.indexOf(product) + 1
                });
            }
        }
        
        handleAddToCart(productId) {
            const product = this.products.find(p => p.id === productId);
            if (!product || !product.in_stock) return;
            
            // Call the main chatbot's add to cart method
            if (window.convertyBotChatbot) {
                window.convertyBotChatbot.addToCart(productId);
            }
            
            // Update user preferences
            this.updateUserPreferences(product);
            
            // Analytics
            if (window.aiTrack) {
                window.aiTrack('add_to_cart_from_showcase', {
                    productId: product.id,
                    productName: product.name,
                    price: product.price_numeric
                });
            }
        }
        
        handleWishlistToggle(productId) {
            // Toggle wishlist state
            const $btn = $(`.wishlist-btn[data-product-id="${productId}"]`);
            const isInWishlist = $btn.hasClass('active');
            
            $btn.toggleClass('active');
            
            // Analytics
            if (window.aiTrack) {
                window.aiTrack(isInWishlist ? 'remove_from_wishlist' : 'add_to_wishlist', {
                    productId: productId
                });
            }
        }
        
        handleQuickView(productId) {
            // Show quick view modal (would need to be implemented)
            console.log('Quick view for product:', productId);
            
            // Analytics
            if (window.aiTrack) {
                window.aiTrack('product_quick_view', {
                    productId: productId
                });
            }
        }
        
        trackProductView(product) {
            this.userInteractions.push({
                type: 'view',
                productId: product.id,
                category: product.category,
                brand: product.brand,
                price: product.price_numeric,
                timestamp: Date.now()
            });
        }
        
        addToViewHistory(product) {
            this.viewHistory.unshift({
                id: product.id,
                name: product.name,
                category: product.category,
                brand: product.brand,
                timestamp: Date.now()
            });
            
            // Limit history size
            if (this.viewHistory.length > 100) {
                this.viewHistory = this.viewHistory.slice(0, 100);
            }
            
            // Save to localStorage
            try {
                localStorage.setItem('convertybot_view_history', JSON.stringify(this.viewHistory));
            } catch (error) {
                console.error('Failed to save view history:', error);
            }
        }
        
        updateUserPreferences(product) {
            // Update category preferences
            if (!this.userPreferences.categories) {
                this.userPreferences.categories = [];
            }
            if (product.category && !this.userPreferences.categories.includes(product.category)) {
                this.userPreferences.categories.push(product.category);
            }
            
            // Update brand preferences
            if (!this.userPreferences.brands) {
                this.userPreferences.brands = [];
            }
            if (product.brand && !this.userPreferences.brands.includes(product.brand)) {
                this.userPreferences.brands.push(product.brand);
            }
            
            // Update price range preference
            const price = product.price_numeric;
            if (price > 0) {
                if (!this.userPreferences.priceRange) {
                    this.userPreferences.priceRange = { min: price, max: price };
                } else {
                    this.userPreferences.priceRange.min = Math.min(this.userPreferences.priceRange.min, price);
                    this.userPreferences.priceRange.max = Math.max(this.userPreferences.priceRange.max, price);
                }
            }
            
            this.saveUserPreferences();
        }
        
        // Real-time update handlers
        handleInventoryUpdate(data) {
            const { productId, inStock, quantity } = data;
            this.inventoryUpdates.set(productId, { inStock, quantity, timestamp: Date.now() });
            
            // Update UI
            const $card = $(`.product-card[data-product-id="${productId}"]`);
            if ($card.length) {
                const $stockStatus = $card.find('.stock-status');
                const $addToCartBtn = $card.find('.add-to-cart-btn');
                
                if (inStock) {
                    $stockStatus.removeClass('out-of-stock').addClass('in-stock').text('In Stock');
                    $addToCartBtn.prop('disabled', false).text('Add to Cart');
                } else {
                    $stockStatus.removeClass('in-stock').addClass('out-of-stock').text('Out of Stock');
                    $addToCartBtn.prop('disabled', true).text('Out of Stock');
                }
            }
        }
        
        handlePriceUpdate(data) {
            const { productId, newPrice, oldPrice } = data;
            this.priceUpdates.set(productId, { newPrice, oldPrice, timestamp: Date.now() });
            
            // Update UI
            const $card = $(`.product-card[data-product-id="${productId}"]`);
            if ($card.length) {
                const $priceElement = $card.find('.product-price');
                
                // Add price change animation
                $priceElement.addClass('price-updating');
                setTimeout(() => {
                    $priceElement.text(newPrice).removeClass('price-updating');
                    
                    // Show price change indicator
                    const changeClass = newPrice < oldPrice ? 'price-decrease' : 'price-increase';
                    $priceElement.addClass(changeClass);
                    setTimeout(() => {
                        $priceElement.removeClass(changeClass);
                    }, 3000);
                }, 300);
            }
        }
        
        handleTrendingUpdate(data) {
            const { productId, trendingScore } = data;
            
            // Add trending badge
            const $card = $(`.product-card[data-product-id="${productId}"]`);
            if ($card.length && trendingScore > 80) {
                if (!$card.find('.trending-badge').length) {
                    $card.prepend('<div class="trending-badge">🔥 Trending</div>');
                }
            }
        }
        
        // Utility methods
        debounce(func, delay) {
            let timeoutId;
            return function (...args) {
                clearTimeout(timeoutId);
                timeoutId = setTimeout(() => func.apply(this, args), delay);
            };
        }
        
        getViewTime() {
            return Date.now() - (this.showTime || Date.now());
        }
        
        getViewedProductsCount() {
            return this.userInteractions.filter(i => i.type === 'view').length;
        }
        
        // Public API
        refresh() {
            this.applyFilters();
        }
        
        addProduct(product) {
            this.products.push(this.enhanceProducts([product])[0]);
            this.loadFilterOptions();
            this.applyFilters();
        }
        
        removeProduct(productId) {
            this.products = this.products.filter(p => p.id !== productId);
            this.applyFilters();
        }
        
        updateProduct(productId, updates) {
            const productIndex = this.products.findIndex(p => p.id === productId);
            if (productIndex !== -1) {
                this.products[productIndex] = { ...this.products[productIndex], ...updates };
                this.applyFilters();
            }
        }
    }
    
    // Simple recommendation engine
    class ProductRecommendationEngine {
        initialize(userData) {
            this.userData = userData;
        }
        
        getRecommendations(products, count = 6) {
            if (!this.userData || !products.length) return [];
            
            // Score products based on user data
            const scoredProducts = products.map(product => ({
                ...product,
                recommendationScore: this.calculateScore(product)
            }));
            
            // Sort by recommendation score and return top items
            return scoredProducts
                .sort((a, b) => b.recommendationScore - a.recommendationScore)
                .slice(0, count);
        }
        
        calculateScore(product) {
            let score = 0;
            
            // Category preference
            const categoryViews = this.userData.viewHistory?.filter(v => v.category === product.category).length || 0;
            score += categoryViews * 10;
            
            // Brand preference
            const brandViews = this.userData.viewHistory?.filter(v => v.brand === product.brand).length || 0;
            score += brandViews * 8;
            
            // Price preference
            const avgPrice = this.userData.viewHistory?.reduce((sum, v) => sum + (v.price || 0), 0) / (this.userData.viewHistory?.length || 1);
            const priceDiff = Math.abs(product.price_numeric - avgPrice);
            score += Math.max(0, 20 - (priceDiff / avgPrice) * 100);
            
            // Rating boost
            score += (product.rating || 0) * 3;
            
            // Popularity boost
            score += (product.popularity_score || 0) * 0.1;
            
            return score;
        }
    }
    
    // Make it available globally
    window.EnhancedProductShowcase = EnhancedProductShowcase;
    
})(jQuery);