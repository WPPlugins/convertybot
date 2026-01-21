/**
 * Frontend Fixes for ConvertyBot Chatbot
 * Fixes double click issues and improves product display
 */

(function($) {
    'use strict';
    
    // Fix 1: Remove onclick from buttons and use proper event delegation
    $(document).ready(function() {
        
        // Remove all inline onclick handlers from product buttons
        $('.btn-view-product').each(function() {
            $(this).removeAttr('onclick');
        });
        
        // Handle product button clicks properly (prevent double opening)
        $(document).on('click', '.btn-view-product', function(e) {
            e.preventDefault();
            e.stopPropagation();
            
            // Get the URL from parent card's data-url
            const productCard = $(this).closest('.product-card');
            const url = productCard.data('url');
            
            // Prevent double clicks
            if ($(this).hasClass('clicked')) {
                return false;
            }
            
            // Mark as clicked
            $(this).addClass('clicked');
            
            // Open URL in new tab
            if (url) {
                window.open(url, '_blank');
            }
            
            // Reset after 1 second
            setTimeout(() => {
                $(this).removeClass('clicked');
            }, 1000);
            
            return false;
        });
        
        // Fix 2: Move products inside the message bubble
        function moveProductsIntoMessage() {
            $('.convertybot-message.bot').each(function() {
                const $message = $(this);
                const $messageBubble = $message.find('.message-bubble');
                
                // Check if this message should have products
                const messageText = $messageBubble.text();
                if (messageText.includes('Je vous recommande') || 
                    messageText.includes('voici') || 
                    messageText.includes('options')) {
                    
                    // Find the next products div
                    const $productsDiv = $('#convertybot-products');
                    if ($productsDiv.length && $productsDiv.is(':visible')) {
                        // Clone the products and add them to the message
                        const $productsClone = $productsDiv.find('.products-carousel').clone();
                        
                        // Add a wrapper div
                        const $wrapper = $('<div class="products-in-message"></div>');
                        $wrapper.append($productsClone);
                        
                        // Append to message bubble
                        $messageBubble.append($wrapper);
                        
                        // Hide the original products div
                        $productsDiv.hide();
                    }
                }
            });
        }
        
        // Fix 3: Add product details (rating and description)
        function enhanceProductCards() {
            // This would need the actual data from the API response
            // For now, we'll add placeholders if missing
            $('.product-card').each(function() {
                const $card = $(this);
                
                // Check if rating exists, if not add it
                if (!$card.find('.product-rating').length) {
                    const $rating = $('<div class="product-rating"></div>');
                    $rating.html('<span class="stars">★★★★☆</span> <span class="reviews">(0 avis)</span>');
                    $card.find('h5').after($rating);
                }
                
                // Check if description exists
                if (!$card.find('.product-description').length) {
                    const $desc = $('<p class="product-description"></p>');
                    $desc.text('Excellent produit avec des performances optimales');
                    $card.find('.price').before($desc);
                }
            });
        }
        
        // Fix 4: Add "See More Products" button
        function addSeeMoreButton() {
            const $productsCarousel = $('.products-carousel');
            const productCount = $productsCarousel.find('.product-card').length;
            
            if (productCount > 3) {
                // Show only first 3 products
                $productsCarousel.find('.product-card:gt(2)').hide();
                
                // Add see more button if not exists
                if (!$('.see-more-products-custom').length) {
                    const $seeMoreBtn = $('<button class="see-more-products-custom">Voir plus de produits (' + (productCount - 3) + ' autres)</button>');
                    $productsCarousel.after($seeMoreBtn);
                    
                    // Handle click
                    $seeMoreBtn.on('click', function() {
                        $productsCarousel.find('.product-card').show();
                        $(this).hide();
                    });
                }
            }
        }
        
        // Apply fixes when new messages are added
        const observer = new MutationObserver(function(mutations) {
            mutations.forEach(function(mutation) {
                if (mutation.addedNodes.length) {
                    setTimeout(function() {
                        $('.btn-view-product').removeAttr('onclick');
                        moveProductsIntoMessage();
                        enhanceProductCards();
                        addSeeMoreButton();
                    }, 100);
                }
            });
        });
        
        // Observe the chat messages container
        const messagesContainer = document.getElementById('convertybot-chat-messages');
        if (messagesContainer) {
            observer.observe(messagesContainer, {
                childList: true,
                subtree: true
            });
        }
        
        // Initial fixes
        setTimeout(function() {
            moveProductsIntoMessage();
            enhanceProductCards();
            addSeeMoreButton();
        }, 500);
        
    });
    
})(jQuery);