// Smart Gym Management System - Main JavaScript

// Utility Functions
const SmartGym = {
    // Show notification
    notify: function (message, type = 'info', duration = 3000) {
        const alertClass = `alert alert-${type}`;
        const notification = document.createElement('div');
        notification.className = alertClass;
        notification.innerHTML = `
            <i class="fas fa-${type === 'error' ? 'exclamation-circle' : type === 'success' ? 'check-circle' : type === 'warning' ? 'exclamation-triangle' : 'info-circle'}"></i>
            ${message}
        `;

        const container = document.querySelector('.main-content') || document.body;
        container.insertBefore(notification, container.firstChild);

        if (duration > 0) {
            setTimeout(() => {
                notification.style.animation = 'slideUp 0.3s ease';
                setTimeout(() => notification.remove(), 300);
            }, duration);
        }

        return notification;
    },

    // Show success message
    success: function (message) {
        this.notify(message, 'success');
    },

    // Show error message
    error: function (message) {
        this.notify(message, 'error');
    },

    // Show warning message
    warning: function (message) {
        this.notify(message, 'warning');
    },

    // AJAX Request
    ajax: function (options) {
        const defaults = {
            url: '',
            method: 'GET',
            dataType: 'json',
            data: null,
            success: null,
            error: null,
            complete: null,
            beforeSend: null
        };

        const settings = { ...defaults, ...options };
        const xhr = new XMLHttpRequest();

        xhr.open(settings.method.toUpperCase(), settings.url, true);

        if (settings.method.toUpperCase() !== 'GET') {
            xhr.setRequestHeader('Content-Type', 'application/x-www-form-urlencoded');
        }

        if (settings.beforeSend) {
            settings.beforeSend(xhr);
        }

        xhr.onload = function () {
            let response = xhr.responseText;

            if (settings.dataType === 'json') {
                try {
                    response = JSON.parse(response);
                } catch (e) {
                    console.error('JSON Parse Error:', e);
                }
            }

            if (xhr.status >= 200 && xhr.status < 300) {
                if (settings.success) settings.success(response, xhr.status, xhr);
            } else {
                if (settings.error) settings.error(response, xhr.status, xhr);
            }

            if (settings.complete) settings.complete(response, xhr.status, xhr);
        };

        xhr.onerror = function () {
            const response = { error: 'Network Error' };
            if (settings.error) settings.error(response, xhr.status, xhr);
            if (settings.complete) settings.complete(response, xhr.status, xhr);
        };

        xhr.send(settings.method.toUpperCase() === 'GET' ? null : settings.data);
    },

    // Fetch data
    fetch: function (url, callback) {
        this.ajax({
            url: url,
            method: 'GET',
            dataType: 'json',
            success: callback,
            error: (err) => console.error('Fetch Error:', err)
        });
    },

    // Format currency
    formatCurrency: function (amount) {
        return new Intl.NumberFormat('en-IN', {
            style: 'currency',
            currency: 'INR'
        }).format(amount);
    },

    // Format date
    formatDate: function (date, format = 'DD-MM-YYYY') {
        const d = new Date(date);
        const day = String(d.getDate()).padStart(2, '0');
        const month = String(d.getMonth() + 1).padStart(2, '0');
        const year = d.getFullYear();

        if (format === 'DD-MM-YYYY') return `${day}-${month}-${year}`;
        if (format === 'YYYY-MM-DD') return `${year}-${month}-${day}`;
        return date;
    },

    // Parse form data
    formToObject: function (formElement) {
        const formData = new FormData(formElement);
        const object = {};

        for (let [key, value] of formData.entries()) {
            if (object.hasOwnProperty(key)) {
                if (!Array.isArray(object[key])) {
                    object[key] = [object[key]];
                }
                object[key].push(value);
            } else {
                object[key] = value;
            }
        }

        return object;
    },

    // Format form data as query string
    serialize: function (obj) {
        return Object.keys(obj)
            .map(key => encodeURIComponent(key) + '=' + encodeURIComponent(obj[key]))
            .join('&');
    },

    // Modal functions
    showModal: function (modalId) {
        const modal = document.getElementById(modalId);
        if (modal) {
            modal.classList.add('show');
        }
    },

    hideModal: function (modalId) {
        const modal = document.getElementById(modalId);
        if (modal) {
            modal.classList.remove('show');
        }
    },

    // Table search
    searchTable: function (inputId, tableId) {
        const input = document.getElementById(inputId);
        const table = document.getElementById(tableId);

        if (!input || !table) return;

        input.addEventListener('keyup', function () {
            const searchText = this.value.toLowerCase();
            const rows = table.querySelectorAll('tbody tr');

            rows.forEach(row => {
                const text = row.textContent.toLowerCase();
                row.style.display = text.includes(searchText) ? '' : 'none';
            });
        });
    },

    // Table pagination
    paginate: function (tableId, itemsPerPage = 10) {
        const table = document.getElementById(tableId);
        if (!table) return;

        const rows = Array.from(table.querySelectorAll('tbody tr'));
        const totalPages = Math.ceil(rows.length / itemsPerPage);
        let currentPage = 1;

        const showPage = (page) => {
            rows.forEach((row, index) => {
                const start = (page - 1) * itemsPerPage;
                const end = start + itemsPerPage;
                row.style.display = (index >= start && index < end) ? '' : 'none';
            });
        };

        showPage(currentPage);

        return {
            nextPage: () => {
                if (currentPage < totalPages) {
                    currentPage++;
                    showPage(currentPage);
                }
            },
            prevPage: () => {
                if (currentPage > 1) {
                    currentPage--;
                    showPage(currentPage);
                }
            },
            goToPage: (page) => {
                if (page > 0 && page <= totalPages) {
                    currentPage = page;
                    showPage(currentPage);
                }
            },
            getCurrentPage: () => currentPage,
            getTotalPages: () => totalPages
        };
    },

    // Confirm dialog
    confirm: function (message, callback) {
        const confirmed = window.confirm(message);
        if (callback) {
            callback(confirmed);
        }
        return confirmed;
    },

    // Calculate BMI
    calculateBMI: function (weight, height) {
        // weight in kg, height in cm
        const heightInMeters = height / 100;
        const bmi = weight / (heightInMeters * heightInMeters);
        return bmi.toFixed(2);
    },

    // Get BMI category
    getBMICategory: function (bmi) {
        if (bmi < 18.5) return 'Underweight';
        if (bmi >= 18.5 && bmi < 25) return 'Normal Weight';
        if (bmi >= 25 && bmi < 30) return 'Overweight';
        return 'Obese';
    },

    // Real-time data refresh for member dashboard
    refreshMemberDashboard: function (interval = 30000) {
        const refreshData = () => {
            this.ajax({
                url: (window.SmartGymBase || '/smart-gym') + '/api/member-stats.php',
                method: 'GET',
                dataType: 'json',
                success: (response) => {
                    if (response.success && response.data) {
                        const data = response.data;

                        // Update membership status
                        const statusCard = document.querySelector('[data-stat="membership_status"]');
                        if (statusCard) {
                            const statusValue = statusCard.querySelector('.stat-value');
                            const statusChange = statusCard.querySelector('.stat-change');
                            if (statusValue) statusValue.textContent = data.membership_status;
                            if (statusChange) statusChange.textContent = data.days_left > 0 ? data.days_left + ' days left' : 'Expired';
                        }

                        // Update attendance
                        const attendanceCard = document.querySelector('[data-stat="attendance"]');
                        if (attendanceCard) {
                            const attendanceValue = attendanceCard.querySelector('.stat-value');
                            if (attendanceValue) attendanceValue.textContent = data.attendance_this_month;
                        }

                        // Update weight
                        const weightCard = document.querySelector('[data-stat="weight"]');
                        if (weightCard) {
                            const weightValue = weightCard.querySelector('.stat-value');
                            const bmiDisplay = weightCard.querySelector('.stat-change');
                            if (weightValue) weightValue.textContent = data.current_weight ? data.current_weight + ' kg' : '–';
                            if (bmiDisplay) bmiDisplay.textContent = data.bmi ? 'BMI: ' + data.bmi : '';
                        }

                        // Update payment
                        const paymentCard = document.querySelector('[data-stat="payment"]');
                        if (paymentCard) {
                            const paymentValue = paymentCard.querySelector('.stat-value');
                            const paymentBadge = paymentCard.querySelector('.badge');
                            if (data.latest_payment) {
                                if (paymentValue) paymentValue.textContent = '₹' + data.latest_payment.amount;
                                if (paymentBadge) {
                                    paymentBadge.className = 'badge ' + (data.latest_payment.status === 'Paid' ? 'badge-success' : data.latest_payment.status === 'Overdue' ? 'badge-danger' : 'badge-warning');
                                    paymentBadge.textContent = data.latest_payment.status;
                                }
                            }
                        }
                    }
                },
                error: (err) => console.error('Error refreshing member dashboard:', err)
            });
        };

        // Initial refresh
        refreshData();

        // Set interval for continuous refresh
        setInterval(refreshData, interval);
    },

    // Real-time data refresh for admin dashboard
    refreshAdminDashboard: function (interval = 30000) {
        const refreshData = () => {
            this.ajax({
                url: (window.SmartGymBase || '/smart-gym') + '/api/admin-stats.php',
                method: 'GET',
                dataType: 'json',
                success: (response) => {
                    if (response.success && response.data) {
                        const data = response.data;

                        // Update total members
                        const membersCard = document.querySelector('[data-stat="total_members"]');
                        if (membersCard) {
                            const membersValue = membersCard.querySelector('.stat-value');
                            if (membersValue) membersValue.textContent = data.total_members;
                        }

                        // Update active members
                        const activeCard = document.querySelector('[data-stat="active_members"]');
                        if (activeCard) {
                            const activeValue = activeCard.querySelector('.stat-value');
                            if (activeValue) activeValue.textContent = data.active_members;
                        }

                        // Update expired members
                        const expiredCard = document.querySelector('[data-stat="expired_members"]');
                        if (expiredCard) {
                            const expiredValue = expiredCard.querySelector('.stat-value');
                            if (expiredValue) expiredValue.textContent = data.expired_members;
                        }

                        // Update revenue
                        const revenueCard = document.querySelector('[data-stat="monthly_revenue"]');
                        if (revenueCard) {
                            const revenueValue = revenueCard.querySelector('.stat-value');
                            if (revenueValue) revenueValue.textContent = '₹' + data.monthly_revenue.toLocaleString('en-IN');
                        }

                        // Update today's attendance
                        const attendanceCard = document.querySelector('[data-stat="today_attendance"]');
                        if (attendanceCard) {
                            const attendanceValue = attendanceCard.querySelector('.stat-value');
                            if (attendanceValue) attendanceValue.textContent = data.today_attendance;
                        }

                        // Update pending payments
                        const pendingCard = document.querySelector('[data-stat="pending_payments"]');
                        if (pendingCard) {
                            const pendingValue = pendingCard.querySelector('.stat-value');
                            if (pendingValue) pendingValue.textContent = data.pending_payments;
                        }
                    }
                },
                error: (err) => console.error('Error refreshing admin dashboard:', err)
            });
        };

        // Initial refresh
        refreshData();

        // Set interval for continuous refresh
        setInterval(refreshData, interval);
    }
};

// Initialize tooltips and event listeners
document.addEventListener('DOMContentLoaded', function () {
    // Close modal on close button
    document.querySelectorAll('.modal-close').forEach(btn => {
        btn.addEventListener('click', function () {
            this.closest('.modal').classList.remove('show');
        });
    });

    // Close modal on background click
    document.querySelectorAll('.modal').forEach(modal => {
        modal.addEventListener('click', function (e) {
            if (e.target === this) {
                this.classList.remove('show');
            }
        });
    });

    // Form validation on submit
    document.querySelectorAll('form').forEach(form => {
        form.addEventListener('submit', function (e) {
            let isValid = true;

            this.querySelectorAll('[required]').forEach(field => {
                if (!field.value.trim()) {
                    field.classList.add('error');
                    isValid = false;
                } else {
                    field.classList.remove('error');
                }
            });

            if (!isValid) {
                e.preventDefault();
                SmartGym.error('Please fill all required fields!');
            }
        });

        // Remove error class on input
        form.querySelectorAll('[required]').forEach(field => {
            field.addEventListener('input', function () {
                if (this.value.trim()) {
                    this.classList.remove('error');
                }
            });
        });
    });

    // Initialize animations
    const observer = new IntersectionObserver((entries) => {
        entries.forEach(entry => {
            if (entry.isIntersecting) {
                entry.target.style.animation = 'slideDown 0.5s ease forwards';
                observer.unobserve(entry.target);
            }
        });
    });

    document.querySelectorAll('.card').forEach(card => {
        observer.observe(card);
    });

    // Animate stat numbers
    const animateNumbers = () => {
        document.querySelectorAll('.stat-value').forEach(stat => {
            const target = parseInt(stat.textContent);
            if (isNaN(target)) return;

            let current = 0;
            const increment = target / 30;

            const timer = setInterval(() => {
                current += increment;
                if (current >= target) {
                    stat.textContent = target;
                    clearInterval(timer);
                } else {
                    stat.textContent = Math.floor(current);
                }
            }, 20);
        });
    };

    if (document.querySelectorAll('.stat-value').length > 0) {
        animateNumbers();
    }

    // Theme Toggle Logic
    const themeToggleBtn = document.getElementById('themeToggleBtn');
    const themeIcon = document.getElementById('themeIcon');

    if (themeToggleBtn && themeIcon) {
        themeToggleBtn.addEventListener('click', function () {
            document.documentElement.classList.toggle('light-theme');
            const isLight = document.documentElement.classList.contains('light-theme');

            // Update icon
            themeIcon.className = isLight ? 'fas fa-sun' : 'fas fa-moon';

            // Store preference
            localStorage.setItem('smartGymTheme', isLight ? 'light' : 'dark');

            // Update cookie for PHP backup
            document.cookie = `sg_theme=${isLight ? 'light' : 'dark'}; path=/; max-age=31536000`;
        });

        // Initialize icon on load
        if (document.documentElement.classList.contains('light-theme')) {
            themeIcon.className = 'fas fa-sun';
        }
    }

    // Global phone number validation for all tel inputs
    document.querySelectorAll('input[type="tel"]').forEach(input => {
        // Enforce 10 digit limit and numeric only
        input.addEventListener('input', function () {
            this.value = this.value.replace(/[^0-9]/g, '').slice(0, 10);
        });

        // Add pattern and maxlength if missing
        if (!input.maxLength || input.maxLength === -1) input.maxLength = 10;
        if (!input.pattern) input.pattern = '[0-9]{10}';
    });

    // Global confirmation for destructive actions
    document.addEventListener('click', function (e) {
        const confirmBtn = e.target.closest('[data-confirm]');
        if (confirmBtn) {
            const message = confirmBtn.getAttribute('data-confirm') || 'Are you sure you want to perform this action?';
            if (!confirm(message)) {
                e.preventDefault();
                e.stopImmediatePropagation();
            }
        }
    });
});

// Export for use in other files
if (typeof module !== 'undefined' && module.exports) {
    module.exports = SmartGym;
}
