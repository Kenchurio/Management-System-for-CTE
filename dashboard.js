// ==================== SERVICE WORKER ====================
// Service Worker registration with error handling
if ('serviceWorker' in navigator && 'PushManager' in window) {
    // Check if service worker file exists first
    fetch('/cte-system/sw.js', { method: 'HEAD' })
    .then(response => {
        if (response.ok) {
            return navigator.serviceWorker.register('/cte-system/sw.js');
        } else {
            console.log('Service Worker file not found. Skipping registration.');
            return null;
        }
    })
    .then(function(registration) {
        if (!registration)   return;
        
        console.log('Service Worker registered:', registration);

        // Only proceed if VAPID key is properly configured
        const vapidKey = '<YOUR_PUBLIC_VAPID_KEY>';
        
        // Check if VAPID key is a placeholder or not set
        if (!vapidKey || vapidKey === '<YOUR_PUBLIC_VAPID_KEY>' || vapidKey.includes('<') || vapidKey.includes('>')) {
            console.log('VAPID key not configured. Push notifications disabled.');
            console.log('To enable push notifications, replace <YOUR_PUBLIC_VAPID_KEY> with your actual VAPID public key.');
            return Promise.resolve(null);
        }

        // Ask for notification permission
        return Notification.requestPermission().then(function(permission) {
            if (permission === 'granted') {
                console.log('Notification permission granted.');
                
                try {
                    return registration.pushManager.subscribe({
                        userVisibleOnly: true,
                        applicationServerKey: urlBase64ToUint8Array(vapidKey)
                    });
                } catch (error) {
                    console.error('Error subscribing to push notifications:', error);
                    return null;
                }
            }
            return null;
        });
    })
    .then(function(subscription) {
        if (subscription) {
            // Send subscription object to your backend
            return fetch('/cte-system/save_subscriptions.php', {
                method: 'POST',
                body: JSON.stringify(subscription),
                headers: { 'Content-Type': 'application/json' }
            });
        }
    })
    .catch(function(err) {
        console.log('Service Worker initialization:', err.message);
        // Don't break the page if service worker fails
    });
}

// Helper function to convert VAPID key with error handling
function urlBase64ToUint8Array(base64String) {
    try {
        // Remove any whitespace
        base64String = base64String.trim();
        
        // Validate base64 string
        if (!base64String || base64String.length === 0) {
            throw new Error('Empty VAPID key');
        }
        
        const padding = '='.repeat((4 - base64String.length % 4) % 4);
        const base64 = (base64String + padding)
            .replace(/-/g, '+')
            .replace(/_/g, '/');
        
        const rawData = window.atob(base64);
        const outputArray = new Uint8Array(rawData.length);
        
        for (let i = 0; i < rawData.length; ++i) {
            outputArray[i] = rawData.charCodeAt(i);
        }
        return outputArray;
    } catch (e) {
        console.error('Error converting VAPID key:', e.message);
        return null;
    }
}

// ==================== ADDITIONAL DASHBOARD FEATURES ====================
document.addEventListener('DOMContentLoaded', function() {
    // Search functionality for tasks table with clear button
    const searchInput = document.getElementById('searchInput');
    const clearBtn = document.getElementById('clearBtn');
    const tableRows = document.querySelectorAll('.active-tasks tbody tr');
    
    // Toggle clear button visibility
    function toggleClearButton() {
        if (searchInput && clearBtn) {
            if (searchInput.value.trim() !== '') {
                clearBtn.classList.add('show');
            } else {
                clearBtn.classList.remove('show');
            }
        }
    }
    
    // Clear search function
    function clearSearch() {
        if (searchInput && clearBtn) {
            searchInput.value = '';
            clearBtn.classList.remove('show');
            searchInput.focus();
            
            // Show all rows when cleared
            tableRows.forEach(row => row.style.display = '');
            
            // Remove any "no results" message
            const tbody = document.querySelector('.active-tasks tbody');
            const noResultsRow = tbody?.querySelector('.no-results-row');
            if (noResultsRow) {
                noResultsRow.style.display = 'none';
            }
        }
    }
    
    if (searchInput) {
        // Search filtering
        searchInput.addEventListener('input', function(e) {
            const searchTerm = e.target.value.toLowerCase().trim();
            let firstVisibleRow = null;
            
            // Toggle clear button visibility
            toggleClearButton();
            
            // Filter table rows
            tableRows.forEach(row => {
                // Skip the "no tasks" message row
                if (row.querySelector('td[colspan]')) {
                    return;
                }
                
                const text = row.textContent.toLowerCase();
                if (text.includes(searchTerm)) {
                    row.style.display = '';
                    if (!firstVisibleRow) {
                        firstVisibleRow = row;
                    }
                } else {
                    row.style.display = 'none';
                }
            });
            
            // Check if any rows are visible
            const visibleRows = Array.from(tableRows).filter(row => {
                return row.style.display !== 'none' && !row.querySelector('td[colspan]');
            });
            
            // Show "no results" message if no matches found
            const tbody = document.querySelector('.active-tasks tbody');
            let noResultsRow = tbody?.querySelector('.no-results-row');
            
            if (visibleRows.length === 0 && searchTerm !== '') {
                if (!noResultsRow) {
                    noResultsRow = document.createElement('tr');
                    noResultsRow.className = 'no-results-row';
                    noResultsRow.innerHTML = `
                        <td colspan="6" style="text-align: center; padding: 60px; color: #94a3b8;">
                            <svg xmlns="http://www.w3.org/2000/svg" width="48" height="48" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="margin: 0 auto 16px; display: block; opacity: 0.5;">
                                <circle cx="11" cy="11" r="8"/>
                                <path d="m21 21-4.35-4.35"/>
                            </svg>
                            <div style="font-size: 16px; font-weight: 500; margin-bottom: 8px;">No tasks found</div>
                            <div style="font-size: 14px; color: #cbd5e1;">No tasks match your search "${searchTerm}"</div>
                        </td>
                    `;
                    tbody.appendChild(noResultsRow);
                } else {
                    noResultsRow.style.display = '';
                    noResultsRow.querySelector('td div:last-child').textContent = 
                        `No tasks match your search "${searchTerm}"`;
                }
            } else if (noResultsRow) {
                noResultsRow.style.display = 'none';
            }
            
            // Auto-scroll to first visible result
            if (firstVisibleRow && searchTerm.length > 0) {
                setTimeout(() => {
                    firstVisibleRow.scrollIntoView({ 
                        behavior: 'smooth', 
                        block: 'center' 
                    });
                }, 100);
            }
        });
        
        // Clear search on Escape key
        searchInput.addEventListener('keydown', function(e) {
            if (e.key === 'Escape') {
                clearSearch();
            }
        });
    }
    
    // Clear button functionality
    if (clearBtn && searchInput) {
        clearBtn.addEventListener('click', clearSearch);
    }

    // Status filter functionality
    const filterLinks = document.querySelectorAll('.filter-item a');
    filterLinks.forEach(link => {
        link.addEventListener('click', function(e) {
            e.preventDefault();
            
            // Remove active class from all filters
            filterLinks.forEach(l => l.classList.remove('active'));
            this.classList.add('active');
            
            const filterClass = this.className.split(' ')[0];
            
            if (filterClass === 'all-status') {
                // Show all rows
                tableRows.forEach(row => row.style.display = '');
            } else {
                // Filter by status
                let statusToShow = '';
                switch(filterClass) {
                    case 'overdue': statusToShow = 'Overdue'; break;
                    case 'pending': statusToShow = 'Pending'; break;
                    case 'in-progress': statusToShow = 'In Progress'; break;
                    case 'checkmark': statusToShow = 'Completed'; break;
                }
                
                tableRows.forEach(row => {
                    const statusBadge = row.querySelector('.status-badge');
                    if (statusBadge && statusBadge.textContent.trim() === statusToShow) {
                        row.style.display = '';
                    } else {
                        row.style.display = 'none';
                    }
                });
            }
        });
    });
});