/*
 * Welcome to your app's main JavaScript file!
 */

import './styles/app.css';

// SSH Key Manager JavaScript

console.log('SSH Key Manager loaded');

document.addEventListener('DOMContentLoaded', function() {
    // Initialize form validation
    initializeFormValidation();

    // Initialize confirmation dialogs
    initializeConfirmationDialogs();

    // Initialize copy to clipboard
    initializeCopyToClipboard();

    // Initialize auto-dismiss alerts
    initializeAutoDismissAlerts();

    // Initialize toggle switches
    initializeToggleSwitches();

    // Initialize navigation
    initializeNavigation();
});

// Form validation
function initializeFormValidation() {
    const forms = document.querySelectorAll('.needs-validation');
    forms.forEach(form => {
        form.addEventListener('submit', function(event) {
            if (!form.checkValidity()) {
                event.preventDefault();
                event.stopPropagation();
                showValidationErrors(form);
            }
            form.classList.add('was-validated');
        });
    });
}

function showValidationErrors(form) {
    const invalidInputs = form.querySelectorAll(':invalid');
    invalidInputs.forEach(input => {
        const errorMessage = input.validationMessage;
        showNotification(`Validation error: ${errorMessage}`, 'danger');
    });
}

// Confirmation dialogs
function initializeConfirmationDialogs() {
    const confirmButtons = document.querySelectorAll('[data-confirm]');
    confirmButtons.forEach(button => {
        button.addEventListener('click', function(event) {
            const message = this.getAttribute('data-confirm');
            if (!confirm(message)) {
                event.preventDefault();
            }
        });
    });
}

// Copy to clipboard functionality
function initializeCopyToClipboard() {
    const copyButtons = document.querySelectorAll('[data-copy]');
    copyButtons.forEach(button => {
        button.addEventListener('click', function() {
            const text = this.getAttribute('data-copy');
            copyToClipboard(text);
            showNotification('Copied to clipboard!', 'success');
        });
    });
}

function copyToClipboard(text) {
    if (navigator.clipboard) {
        navigator.clipboard.writeText(text);
    } else {
        // Fallback for older browsers
        const textArea = document.createElement('textarea');
        textArea.value = text;
        document.body.appendChild(textArea);
        textArea.select();
        document.execCommand('copy');
        document.body.removeChild(textArea);
    }
}

// Auto-dismiss alerts
function initializeAutoDismissAlerts() {
    const alerts = document.querySelectorAll('.alert[data-auto-dismiss]');
    alerts.forEach(alert => {
        const delay = parseInt(alert.getAttribute('data-auto-dismiss')) || 5000;
        setTimeout(() => {
            fadeOut(alert);
        }, delay);
    });
}

function fadeOut(element) {
    element.style.transition = 'opacity 0.3s ease-out';
    element.style.opacity = '0';
    setTimeout(() => {
        if (element.parentNode) {
            element.parentNode.removeChild(element);
        }
    }, 300);
}

// Toggle switches
function initializeToggleSwitches() {
    const toggles = document.querySelectorAll('.toggle-switch');
    toggles.forEach(toggle => {
        toggle.addEventListener('change', function() {
            const url = this.getAttribute('data-url');
            const value = this.checked;

            if (url) {
                makeRequest(url, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-Requested-With': 'XMLHttpRequest'
                    },
                    body: JSON.stringify({ active: value })
                })
                .then(response => {
                    showNotification(response.message || 'Updated successfully', 'success');
                })
                .catch(error => {
                    // Revert toggle on error
                    this.checked = !value;
                    showNotification('Update failed: ' + error.message, 'danger');
                });
            }
        });
    });
}

// Navigation
function initializeNavigation() {
    // Mobile menu toggle
    const mobileMenuButton = document.querySelector('[data-mobile-menu]');
    const mobileMenu = document.querySelector('#mobile-menu');

    if (mobileMenuButton && mobileMenu) {
        mobileMenuButton.addEventListener('click', function() {
            mobileMenu.classList.toggle('hidden');
        });
    }

    // Dropdown menus
    const dropdownToggle = document.querySelector('[data-dropdown-toggle]');
    const dropdownMenu = document.querySelector('#dropdown-menu');

    if (dropdownToggle && dropdownMenu) {
        dropdownToggle.addEventListener('click', function(e) {
            e.preventDefault();
            dropdownMenu.classList.toggle('hidden');
        });

        // Close dropdown when clicking outside
        document.addEventListener('click', function(e) {
            if (!dropdownToggle.contains(e.target) && !dropdownMenu.contains(e.target)) {
                dropdownMenu.classList.add('hidden');
            }
        });
    }
}

// Show notification
function showNotification(message, type = 'info') {
    const notification = document.createElement('div');
    notification.className = `alert alert-${type} fixed top-4 right-4 z-50 min-w-80 max-w-sm shadow-lg`;

    const bgColor = {
        'success': 'bg-green-100 border-green-400 text-green-700',
        'danger': 'bg-red-100 border-red-400 text-red-700',
        'warning': 'bg-yellow-100 border-yellow-400 text-yellow-700',
        'info': 'bg-blue-100 border-blue-400 text-blue-700'
    }[type] || 'bg-gray-100 border-gray-400 text-gray-700';

    notification.className += ` ${bgColor} border px-4 py-3 rounded`;

    notification.innerHTML = `
        <div class="flex">
            <div class="flex-1">
                ${message}
            </div>
            <button type="button" class="ml-2 text-lg leading-none" data-dismiss>
                &times;
            </button>
        </div>
    `;

    document.body.appendChild(notification);

    // Animate in
    notification.style.transform = 'translateX(100%)';
    notification.style.transition = 'transform 0.3s ease-out';

    setTimeout(() => {
        notification.style.transform = 'translateX(0)';
    }, 10);

    // Auto remove after 5 seconds
    setTimeout(() => {
        fadeOut(notification);
    }, 5000);

    // Remove on close button click
    notification.querySelector('[data-dismiss]').addEventListener('click', () => {
        fadeOut(notification);
    });
}

// AJAX helper function
function makeRequest(url, options = {}) {
    const defaultOptions = {
        method: 'GET',
        headers: {
            'Content-Type': 'application/json',
            'X-Requested-With': 'XMLHttpRequest'
        }
    };

    const config = { ...defaultOptions, ...options };

    return fetch(url, config)
        .then(response => {
            if (!response.ok) {
                throw new Error(`HTTP error! status: ${response.status}`);
            }
            return response.json();
        })
        .catch(error => {
            console.error('Request failed:', error);
            throw error;
        });
}

// Export functions for global use
window.showNotification = showNotification;
window.makeRequest = makeRequest;
window.copyToClipboard = copyToClipboard;