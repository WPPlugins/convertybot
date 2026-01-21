/**
 * Product Cards Handler for ConvertyBot Chatbot
 * Handles inline product display and interactions
 */

(function() {
    'use strict';

    // NOTE: Modal handler moved to frontend.js to avoid duplicate modals
    // The button click is now handled by frontend.js showAllProducts() method
    
    // Prevent double clicking on product links
    document.addEventListener('click', function(e) {
        const link = e.target.closest('.product-inline-link');
        if (!link) return;
        
        // Prevent default and stop propagation
        e.preventDefault();
        e.stopPropagation();
        
        // Open link only once
        const href = link.getAttribute('href');
        if (href && !link.dataset.clicked) {
            link.dataset.clicked = 'true';
            window.open(href, '_blank', 'noopener,noreferrer');
            
            // Reset after a short delay
            setTimeout(() => {
                delete link.dataset.clicked;
            }, 1000);
        }
    });
    
    // Function to show all products in a modal
    function showAllProductsModal(products) {
        // Remove existing modal if any
        const existingModal = document.getElementById('ai-products-modal');
        if (existingModal) {
            existingModal.remove();
        }
        
        // Create modal HTML
        const modalHTML = `
            <div id="ai-products-modal" class="ai-products-modal">
                <div class="ai-products-modal-content">
                    <div class="ai-products-modal-header">
                        <h3>Tous les produits recommandés (${products.length})</h3>
                        <button class="ai-products-modal-close">&times;</button>
                    </div>
                    <div class="ai-products-modal-body">
                        <div class="ai-products-grid">
                            ${products.map(product => `
                                <div class="ai-product-card-modal">
                                    <img src="${product.image || ''}" alt="${product.name}" />
                                    <div class="ai-product-info">
                                        <h4>${product.name}</h4>
                                        <div class="ai-product-rating">
                                            ${product.rating ? `
                                                <span class="stars">${'★'.repeat(Math.round(product.rating))}${'☆'.repeat(5 - Math.round(product.rating))}</span>
                                                ${product.reviewCount ? `<span>(${product.reviewCount} avis)</span>` : ''}
                                            ` : ''}
                                        </div>
                                        <p class="ai-product-description">${product.shortDescription || product.description || ''}</p>
                                        <div class="ai-product-price">${product.price}</div>
                                        <a href="${product.url}" target="_blank" class="ai-product-btn" rel="noopener noreferrer">
                                            Voir le produit
                                        </a>
                                    </div>
                                </div>
                            `).join('')}
                        </div>
                    </div>
                </div>
            </div>
        `;
        
        // Add modal to body
        document.body.insertAdjacentHTML('beforeend', modalHTML);
        
        // Add event listeners
        const modal = document.getElementById('ai-products-modal');
        const closeBtn = modal.querySelector('.ai-products-modal-close');
        
        // Close modal on close button click
        closeBtn.addEventListener('click', function() {
            modal.remove();
        });
        
        // Close modal on outside click
        modal.addEventListener('click', function(e) {
            if (e.target === modal) {
                modal.remove();
            }
        });
        
        // Prevent double clicks on modal product links
        modal.addEventListener('click', function(e) {
            const link = e.target.closest('.ai-product-btn');
            if (!link) return;
            
            e.preventDefault();
            e.stopPropagation();
            
            const href = link.getAttribute('href');
            if (href && !link.dataset.clicked) {
                link.dataset.clicked = 'true';
                window.open(href, '_blank', 'noopener,noreferrer');
                setTimeout(() => {
                    delete link.dataset.clicked;
                }, 1000);
            }
        });
    }
    
    // Compatibility - ensure products are stored for modal use
    document.addEventListener('DOMContentLoaded', function() {
        if (window.ConvertyBotChat) {
            console.log('Product cards handler initialized');
        }
    });
    
})();