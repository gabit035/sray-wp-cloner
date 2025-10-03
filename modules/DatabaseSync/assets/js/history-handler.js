/**
 * History Handler - Maneja el historial de sincronizaciones
 * 
 * @package SrayWpCloner
 * @subpackage DatabaseSync
 */

(function($) {
    'use strict';
    
    /**
     * Manejador de historial
     */
    const HistoryHandler = {
        
        currentPage: 1,
        itemsPerPage: 10,
        currentFilter: 'all',
        
        /**
         * Inicializar
         */
        init() {
            console.log('[HistoryHandler] Initializing...');
            this.bindEvents();
            this.initFilters();
            this.initPagination();
            this.updateStats();
        },
        
        /**
         * Bind event listeners
         */
        bindEvents() {
            // Download links
            $(document).on('click', '.sray-wpc-download', this.handleDownload.bind(this));
            
            // Delete entry
            $(document).on('click', '.history-delete', this.handleDelete.bind(this));
            
            // View details
            $(document).on('click', '.history-details', this.handleViewDetails.bind(this));
            
            // Refresh history
            $('#refresh-history').on('click', this.handleRefresh.bind(this));
            
            // Clear history
            $('#clear-history').on('click', this.handleClearHistory.bind(this));
            
            // Export history
            $('#export-history').on('click', this.handleExportHistory.bind(this));
            
            // Search
            $('#history-search').on('keyup', this.debounce(this.handleSearch.bind(this), 300));
            
            // Filter change
            $('#history-filter').on('change', this.handleFilterChange.bind(this));
        },
        
        /**
         * Initialize filters
         */
        initFilters() {
            // Add filter dropdown and search box
            const filtersHtml = `
                <div class="history-controls" style="margin-bottom: 20px; display: flex; gap: 10px; align-items: center;">
                    <div>
                        <label for="history-filter">Filter by type:</label>
                        <select id="history-filter" class="regular-text" style="width: auto;">
                            <option value="all">All Operations</option>
                            <option value="export">Export Only</option>
                            <option value="import">Import Only</option>
                            <option value="sync_push">Sync Push</option>
                            <option value="sync_pull">Sync Pull</option>
                        </select>
                    </div>
                    
                    <div style="flex: 1;">
                        <input type="text" 
                               id="history-search" 
                               class="regular-text" 
                               placeholder="Search history..." 
                               style="width: 100%; max-width: 400px;">
                    </div>
                    
                    <button type="button" id="refresh-history" class="button">
                        <span class="dashicons dashicons-update"></span> Refresh
                    </button>
                    
                    <button type="button" id="export-history" class="button">
                        <span class="dashicons dashicons-download"></span> Export CSV
                    </button>
                    
                    <button type="button" id="clear-history" class="button" style="color: #a00;">
                        <span class="dashicons dashicons-trash"></span> Clear All
                    </button>
                </div>
            `;
            
            $('#history h2').after(filtersHtml);
        },
        
        /**
         * Initialize pagination
         */
        initPagination() {
            const totalItems = $('#history tbody tr').length;
            
            if (totalItems > this.itemsPerPage) {
                this.renderPagination(totalItems);
                this.showPage(1);
            }
        },
        
        /**
         * Render pagination
         */
        renderPagination(totalItems) {
            const totalPages = Math.ceil(totalItems / this.itemsPerPage);
            
            const paginationHtml = `
                <div class="history-pagination" style="margin-top: 20px; text-align: center;">
                    <button class="button page-prev" data-page="prev">« Previous</button>
                    <span class="page-info" style="margin: 0 15px;">Page <span class="current-page">1</span> of <span class="total-pages">${totalPages}</span></span>
                    <button class="button page-next" data-page="next">Next »</button>
                </div>
            `;
            
            $('#history .sray-wpc-table').after(paginationHtml);
            
            // Bind pagination events
            $('.page-prev').on('click', () => this.changePage('prev'));
            $('.page-next').on('click', () => this.changePage('next'));
        },
        
        /**
         * Show page
         */
        showPage(page) {
            const $rows = $('#history tbody tr:visible');
            const totalPages = Math.ceil($rows.length / this.itemsPerPage);
            
            // Validate page
            if (page < 1) page = 1;
            if (page > totalPages) page = totalPages;
            
            this.currentPage = page;
            
            // Hide all rows
            $rows.hide();
            
            // Show current page rows
            const start = (page - 1) * this.itemsPerPage;
            const end = start + this.itemsPerPage;
            $rows.slice(start, end).show();
            
            // Update pagination controls
            $('.current-page').text(page);
            $('.total-pages').text(totalPages);
            
            // Update button states
            $('.page-prev').prop('disabled', page === 1);
            $('.page-next').prop('disabled', page === totalPages);
        },
        
        /**
         * Change page
         */
        changePage(direction) {
            if (direction === 'prev') {
                this.showPage(this.currentPage - 1);
            } else if (direction === 'next') {
                this.showPage(this.currentPage + 1);
            }
        },
        
        /**
         * Handle download
         */
        handleDownload(e) {
            e.preventDefault();
            
            const $link = $(e.currentTarget);
            const filePath = $link.data('file');
            
            console.log('[HistoryHandler] Downloading file:', filePath);
            
            // Generate download token
            $.ajax({
                url: srayWpcDbSync.ajaxUrl,
                type: 'POST',
                data: {
                    action: 'sray_wpc_get_download_token',
                    nonce: srayWpcDbSync.nonce,
                    file_path: filePath
                },
                dataType: 'json',
                success: (response) => {
                    if (response.success && response.data.url) {
                        // Trigger download
                        window.location.href = response.data.url;
                    } else {
                        alert('Failed to generate download link: ' + (response.data || 'Unknown error'));
                    }
                },
                error: (xhr, status, error) => {
                    alert('Failed to download file: ' + error);
                }
            });
        },
        
        /**
         * Handle delete entry
         */
        handleDelete(e) {
            e.preventDefault();
            
            const $btn = $(e.currentTarget);
            const $row = $btn.closest('tr');
            const timestamp = $row.data('timestamp');
            
            if (!confirm('Delete this history entry? This cannot be undone.')) {
                return;
            }
            
            console.log('[HistoryHandler] Deleting entry:', timestamp);
            
            $.ajax({
                url: srayWpcDbSync.ajaxUrl,
                type: 'POST',
                data: {
                    action: 'sray_wpc_delete_history_entry',
                    nonce: srayWpcDbSync.nonce,
                    timestamp: timestamp
                },
                dataType: 'json',
                success: (response) => {
                    if (response.success) {
                        $row.fadeOut(300, function() {
                            $(this).remove();
                            HistoryHandler.updateStats();
                            HistoryHandler.checkEmptyState();
                        });
                    } else {
                        alert('Failed to delete entry: ' + (response.data || 'Unknown error'));
                    }
                },
                error: (xhr, status, error) => {
                    alert('Failed to delete entry: ' + error);
                }
            });
        },
        
        /**
         * Handle view details
         */
        handleViewDetails(e) {
            e.preventDefault();
            
            const $btn = $(e.currentTarget);
            const $row = $btn.closest('tr');
            const timestamp = $row.data('timestamp');
            
            console.log('[HistoryHandler] Loading details for:', timestamp);
            
            $.ajax({
                url: srayWpcDbSync.ajaxUrl,
                type: 'POST',
                data: {
                    action: 'sray_wpc_get_history_details',
                    nonce: srayWpcDbSync.nonce,
                    timestamp: timestamp
                },
                dataType: 'json',
                success: (response) => {
                    if (response.success) {
                        this.showDetailsModal(response.data);
                    } else {
                        alert('Failed to load details: ' + (response.data || 'Unknown error'));
                    }
                },
                error: (xhr, status, error) => {
                    alert('Failed to load details: ' + error);
                }
            });
        },
        
        /**
         * Show details modal
         */
        showDetailsModal(details) {
            const modalHtml = `
                <div class="history-details-modal" style="
                    position: fixed;
                    top: 0;
                    left: 0;
                    right: 0;
                    bottom: 0;
                    background: rgba(0,0,0,0.7);
                    z-index: 100000;
                    display: flex;
                    align-items: center;
                    justify-content: center;
                ">
                    <div class="modal-content" style="
                        background: white;
                        padding: 30px;
                        border-radius: 5px;
                        max-width: 600px;
                        max-height: 80vh;
                        overflow-y: auto;
                        position: relative;
                    ">
                        <button class="modal-close" style="
                            position: absolute;
                            top: 10px;
                            right: 10px;
                            border: none;
                            background: none;
                            font-size: 24px;
                            cursor: pointer;
                            color: #666;
                        ">×</button>
                        
                        <h2>Operation Details</h2>
                        
                        <table class="widefat" style="margin-top: 20px;">
                            <tbody>
                                <tr><th>Type:</th><td>${details.type}</td></tr>
                                <tr><th>Date:</th><td>${details.date}</td></tr>
                                <tr><th>User:</th><td>${details.user}</td></tr>
                                <tr><th>Status:</th><td>${details.status}</td></tr>
                                ${details.file_size ? `<tr><th>File Size:</th><td>${details.file_size}</td></tr>` : ''}
                                ${details.tables ? `<tr><th>Tables:</th><td>${details.tables}</td></tr>` : ''}
                                ${details.rows ? `<tr><th>Rows:</th><td>${details.rows}</td></tr>` : ''}
                                ${details.execution_time ? `<tr><th>Execution Time:</th><td>${details.execution_time}s</td></tr>` : ''}
                            </tbody>
                        </table>
                        
                        ${details.notes ? `<div style="margin-top: 20px;"><strong>Notes:</strong><p>${details.notes}</p></div>` : ''}
                    </div>
                </div>
            `;
            
            $('body').append(modalHtml);
            
            // Close modal
            $('.modal-close, .history-details-modal').on('click', function(e) {
                if (e.target === this) {
                    $('.history-details-modal').fadeOut(200, function() {
                        $(this).remove();
                    });
                }
            });
        },
        
        /**
         * Handle refresh
         */
        handleRefresh(e) {
            e.preventDefault();
            
            const $btn = $(e.currentTarget);
            $btn.prop('disabled', true).find('.dashicons').addClass('spin');
            
            console.log('[HistoryHandler] Refreshing history...');
            
            $.ajax({
                url: srayWpcDbSync.ajaxUrl,
                type: 'POST',
                data: {
                    action: 'sray_wpc_get_history',
                    nonce: srayWpcDbSync.nonce
                },
                dataType: 'json',
                success: (response) => {
                    if (response.success) {
                        this.renderHistory(response.data);
                        this.showNotification('History refreshed successfully!', 'success');
                    } else {
                        alert('Failed to refresh: ' + (response.data || 'Unknown error'));
                    }
                },
                error: (xhr, status, error) => {
                    alert('Failed to refresh: ' + error);
                },
                complete: () => {
                    $btn.prop('disabled', false).find('.dashicons').removeClass('spin');
                }
            });
        },
        
        /**
         * Handle clear history
         */
        handleClearHistory(e) {
            e.preventDefault();
            
            if (!confirm('Delete ALL history entries? This cannot be undone!')) {
                return;
            }
            
            if (!confirm('Are you ABSOLUTELY sure? This will permanently delete all history records.')) {
                return;
            }
            
            console.log('[HistoryHandler] Clearing all history...');
            
            $.ajax({
                url: srayWpcDbSync.ajaxUrl,
                type: 'POST',
                data: {
                    action: 'sray_wpc_clear_history',
                    nonce: srayWpcDbSync.nonce
                },
                dataType: 'json',
                success: (response) => {
                    if (response.success) {
                        $('#history tbody').empty();
                        this.checkEmptyState();
                        this.showNotification('History cleared successfully!', 'success');
                    } else {
                        alert('Failed to clear history: ' + (response.data || 'Unknown error'));
                    }
                },
                error: (xhr, status, error) => {
                    alert('Failed to clear history: ' + error);
                }
            });
        },
        
        /**
         * Handle export history
         */
        handleExportHistory(e) {
            e.preventDefault();
            
            console.log('[HistoryHandler] Exporting history to CSV...');
            
            const csvData = this.generateCSV();
            const blob = new Blob([csvData], { type: 'text/csv' });
            const url = window.URL.createObjectURL(blob);
            const a = document.createElement('a');
            
            a.href = url;
            a.download = 'database-sync-history-' + new Date().toISOString().split('T')[0] + '.csv';
            document.body.appendChild(a);
            a.click();
            document.body.removeChild(a);
            window.URL.revokeObjectURL(url);
            
            this.showNotification('History exported successfully!', 'success');
        },
        
        /**
         * Generate CSV from history
         */
        generateCSV() {
            const headers = ['Date', 'Type', 'User', 'Details', 'Status'];
            const rows = [headers.join(',')];
            
            $('#history tbody tr').each(function() {
                const $row = $(this);
                const cols = [];
                
                $row.find('td').each(function(index) {
                    if (index < 4) { // Skip Actions column
                        let text = $(this).text().trim();
                        // Escape quotes
                        text = text.replace(/"/g, '""');
                        cols.push('"' + text + '"');
                    }
                });
                
                rows.push(cols.join(','));
            });
            
            return rows.join('\n');
        },
        
        /**
         * Handle search
         */
        handleSearch(e) {
            const searchTerm = $(e.currentTarget).val().toLowerCase();
            
            console.log('[HistoryHandler] Searching:', searchTerm);
            
            $('#history tbody tr').each(function() {
                const $row = $(this);
                const text = $row.text().toLowerCase();
                
                if (text.includes(searchTerm)) {
                    $row.show();
                } else {
                    $row.hide();
                }
            });
            
            this.currentPage = 1;
            this.showPage(1);
        },
        
        /**
         * Handle filter change
         */
        handleFilterChange(e) {
            const filter = $(e.currentTarget).val();
            this.currentFilter = filter;
            
            console.log('[HistoryHandler] Filtering by:', filter);
            
            if (filter === 'all') {
                $('#history tbody tr').show();
            } else {
                $('#history tbody tr').each(function() {
                    const $row = $(this);
                    const type = $row.find('.badge').text().toLowerCase();
                    
                    if (type === filter.replace('sync_', '').replace('_', ' ')) {
                        $row.show();
                    } else {
                        $row.hide();
                    }
                });
            }
            
            this.currentPage = 1;
            this.showPage(1);
        },
        
        /**
         * Update statistics
         */
        updateStats() {
            const total = $('#history tbody tr').length;
            const exports = $('#history tbody tr .badge:contains("export")').length;
            const imports = $('#history tbody tr .badge:contains("import")').length;
            const syncs = $('#history tbody tr .badge:contains("sync")').length;
            
            const statsHtml = `
                <div class="history-stats" style="
                    margin-bottom: 20px;
                    padding: 15px;
                    background: #f9f9f9;
                    border-radius: 3px;
                    display: flex;
                    gap: 30px;
                ">
                    <div><strong>Total Operations:</strong> ${total}</div>
                    <div><strong>Exports:</strong> ${exports}</div>
                    <div><strong>Imports:</strong> ${imports}</div>
                    <div><strong>Syncs:</strong> ${syncs}</div>
                </div>
            `;
            
            $('.history-stats').remove();
            $('.history-controls').before(statsHtml);
        },
        
        /**
         * Check empty state
         */
        checkEmptyState() {
            if ($('#history tbody tr').length === 0) {
                $('#history .sray-wpc-table').replaceWith(
                    '<p>No synchronization history available.</p>'
                );
                $('.history-pagination').remove();
            }
        },
        
        /**
         * Render history
         */
        renderHistory(data) {
            // Implementation for rendering new history data
            // This would be called after refresh
        },
        
        /**
         * Show notification
         */
        showNotification(message, type) {
            const $notification = $(`
                <div class="notice notice-${type} is-dismissible" style="margin: 10px 0;">
                    <p>${message}</p>
                </div>
            `);
            
            $('#history .sray-wpc-card').prepend($notification);
            
            setTimeout(() => {
                $notification.fadeOut(300, function() {
                    $(this).remove();
                });
            }, 3000);
        },
        
        /**
         * Debounce helper
         */
        debounce(func, wait) {
            let timeout;
            return function executedFunction(...args) {
                const later = () => {
                    clearTimeout(timeout);
                    func(...args);
                };
                clearTimeout(timeout);
                timeout = setTimeout(later, wait);
            };
        }
    };
    
    // Initialize on document ready
    $(document).ready(function() {
        if ($('#history').length > 0) {
            // Wait for tab to be active
            const initWhenActive = function() {
                if ($('#history').is(':visible')) {
                    HistoryHandler.init();
                } else {
                    // Initialize when History tab is clicked
                    $('a[href="#history"]').one('click', function() {
                        setTimeout(() => HistoryHandler.init(), 100);
                    });
                }
            };
            
            initWhenActive();
        }
    });
    
    // Add CSS for spin animation
    const style = document.createElement('style');
    style.textContent = `
        @keyframes spin {
            from { transform: rotate(0deg); }
            to { transform: rotate(360deg); }
        }
        .spin { animation: spin 1s linear infinite; }
    `;
    document.head.appendChild(style);
    
})(jQuery);
