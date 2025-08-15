/**
 * Influenxy - Main JavaScript Application
 */

// Global app object
window.Influenxy = {
    config: {
        debug: false,
        apiUrl: window.location.origin,
        csrfToken: document.querySelector('meta[name="csrf-token"]')?.getAttribute('content')
    },
    
    // Initialize app
    init() {
        this.bindEvents();
        this.initNotifications();
        this.initMobileMenu();
        console.log('🚀 Influenxy app initialized');
    },
    
    // Bind global events
    bindEvents() {
        // Handle form submissions with loading states
        document.addEventListener('submit', this.handleFormSubmit.bind(this));
        
        // Handle mobile menu
        document.addEventListener('click', this.handleMobileMenu.bind(this));
        
        // Handle notifications
        document.addEventListener('click', this.handleNotificationClose.bind(this));
    },
    
    // Handle form submissions
    handleFormSubmit(e) {
        const form = e.target;
        if (!form.matches('form[data-loading]')) return;
        
        const submitBtn = form.querySelector('button[type="submit"]');
        if (submitBtn) {
            submitBtn.disabled = true;
            submitBtn.innerHTML = '<div class="loading-spinner"></div> Procesando...';
        }
    },
    
    // Mobile menu handling
    handleMobileMenu(e) {
        if (e.target.matches('.mobile-menu-toggle')) {
            const menu = document.querySelector('.mobile-menu');
            menu?.classList.toggle('open');
        }
    },
    
    // Initialize notifications
    initNotifications() {
        // Auto-hide notifications after 5 seconds
        const notifications = document.querySelectorAll('.notification[data-auto-hide]');
        notifications.forEach(notification => {
            setTimeout(() => {
                this.hideNotification(notification);
            }, 5000);
        });
    },
    
    // Initialize mobile menu
    initMobileMenu() {
        // Add active class to current page menu item
        const currentPath = window.location.pathname;
        const menuItems = document.querySelectorAll('.mobile-menu-item');
        
        menuItems.forEach(item => {
            const href = item.getAttribute('href');
            if (href && currentPath.includes(href) && href !== '/') {
                item.classList.add('active');
            } else if (href === '/' && currentPath === '/') {
                item.classList.add('active');
            }
        });
    },
    
    // Show notification
    showNotification(message, type = 'info', duration = 5000) {
        const container = document.getElementById('notification-container') || this.createNotificationContainer();
        
        const notification = document.createElement('div');
        notification.className = `notification ${type}`;
        notification.innerHTML = `
            <span>${message}</span>
            <button class="notification-close" onclick="Influenxy.hideNotification(this.parentElement)">&times;</button>
        `;
        
        container.appendChild(notification);
        
        // Animate in
        setTimeout(() => {
            notification.style.opacity = '1';
            notification.style.transform = 'translateX(0)';
        }, 10);
        
        // Auto hide
        if (duration > 0) {
            setTimeout(() => {
                this.hideNotification(notification);
            }, duration);
        }
        
        return notification;
    },
    
    // Hide notification
    hideNotification(notification) {
        if (!notification) return;
        
        notification.style.opacity = '0';
        notification.style.transform = 'translateX(100%)';
        
        setTimeout(() => {
            notification.remove();
        }, 300);
    },
    
    // Create notification container
    createNotificationContainer() {
        const container = document.createElement('div');
        container.id = 'notification-container';
        container.style.cssText = `
            position: fixed;
            top: 20px;
            right: 20px;
            z-index: 1000;
            max-width: 400px;
        `;
        document.body.appendChild(container);
        return container;
    },
    
    // Handle notification close
    handleNotificationClose(e) {
        if (e.target.matches('.notification-close')) {
            this.hideNotification(e.target.parentElement);
        }
    },
    
    // API call helper
    async apiCall(url, options = {}) {
        const defaultOptions = {
            headers: {
                'Content-Type': 'application/json',
                'X-Requested-With': 'XMLHttpRequest'
            }
        };
        
        if (this.config.csrfToken) {
            defaultOptions.headers['X-CSRF-Token'] = this.config.csrfToken;
        }
        
        const finalOptions = { ...defaultOptions, ...options };
        
        if (finalOptions.body && typeof finalOptions.body === 'object') {
            finalOptions.body = JSON.stringify(finalOptions.body);
        }
        
        try {
            const response = await fetch(url, finalOptions);
            const data = await response.json();
            
            if (!response.ok) {
                throw new Error(data.message || `HTTP ${response.status}`);
            }
            
            return data;
        } catch (error) {
            console.error('API call failed:', error);
            throw error;
        }
    },
    
    // Loading helpers
    showLoading() {
        const overlay = document.createElement('div');
        overlay.id = 'loading-overlay';
        overlay.innerHTML = `
            <div style="background: rgba(0,0,0,0.5); position: fixed; top: 0; left: 0; right: 0; bottom: 0; display: flex; align-items: center; justify-content: center; z-index: 9999;">
                <div style="background: white; padding: 30px; border-radius: 10px; text-align: center;">
                    <div class="loading-spinner"></div>
                    <p style="margin-top: 15px; color: #666;">Cargando...</p>
                </div>
            </div>
        `;
        document.body.appendChild(overlay);
    },
    
    hideLoading() {
        const overlay = document.getElementById('loading-overlay');
        if (overlay) {
            overlay.remove();
        }
    },
    
    // Utility functions
    formatNumber(num) {
        return new Intl.NumberFormat('es-ES').format(num);
    },
    
    formatCurrency(amount, currency = 'USD') {
        return new Intl.NumberFormat('es-ES', {
            style: 'currency',
            currency: currency
        }).format(amount);
    },
    
    // Vibration for mobile
    vibrate(pattern = 50) {
        if (navigator.vibrate) {
            navigator.vibrate(pattern);
        }
    }
};

// Global helper functions for backward compatibility
function showNotification(message, type, duration) {
    return Influenxy.showNotification(message, type, duration);
}

function showLoading() {
    return Influenxy.showLoading();
}

function hideLoading() {
    return Influenxy.hideLoading();
}

function apiCall(url, options) {
    return Influenxy.apiCall(url, options);
}

// Initialize when DOM is loaded
// Modal management functions
function openModal(modalId) {
    const modal = document.getElementById(modalId);
    const modalContent = modal.querySelector('.modal-content');
    
    modal.classList.remove('hidden');
    
    // Animate in
    setTimeout(() => {
        modalContent.classList.remove('scale-95', 'opacity-0');
        modalContent.classList.add('scale-100', 'opacity-100');
    }, 10);
    
    // Prevent body scroll
    document.body.style.overflow = 'hidden';
}

function closeModal(modalId) {
    const modal = document.getElementById(modalId);
    const modalContent = modal.querySelector('.modal-content');
    
    // Animate out
    modalContent.classList.remove('scale-100', 'opacity-100');
    modalContent.classList.add('scale-95', 'opacity-0');
    
    setTimeout(() => {
        modal.classList.add('hidden');
        document.body.style.overflow = '';
    }, 300);
}

// Profile modal functions
function openEditProfile() {
    openModal('edit-profile-modal');
}

function closeEditProfile() {
    closeModal('edit-profile-modal');
}

function openChangePassword() {
    openModal('change-password-modal');
}

function closeChangePassword() {
    closeModal('change-password-modal');
}

function openDeleteAccount() {
    openModal('delete-account-modal');
}

function closeDeleteAccount() {
    closeModal('delete-account-modal');
}

// Close modal when clicking outside
document.addEventListener('click', function(e) {
    if (e.target.classList.contains('fixed') && e.target.classList.contains('inset-0')) {
        const modalId = e.target.id;
        if (modalId.includes('modal')) {
            closeModal(modalId);
        }
    }
});

// Close modal with Escape key
document.addEventListener('keydown', function(e) {
    if (e.key === 'Escape') {
        const openModals = document.querySelectorAll('.fixed.inset-0:not(.hidden)');
        openModals.forEach(modal => {
            if (modal.id.includes('modal')) {
                closeModal(modal.id);
            }
        });
    }
});

document.addEventListener('DOMContentLoaded', function() {
    Influenxy.init();
});

// Service Worker registration for PWA capabilities
if ('serviceWorker' in navigator) {
    window.addEventListener('load', function() {
        navigator.serviceWorker.register('/sw.js')
            .then(function(registration) {
                console.log('SW registered: ', registration);
            })
            .catch(function(registrationError) {
                console.log('SW registration failed: ', registrationError);
            });
    });
}
