jQuery(document).ready(function($) {
    'use strict';

    const DatabaseSync = {
        init: function() {
            this.cacheElements();
            this.bindEvents();
            this.loadTables();
        },

        cacheElements: function() {
            this.$form = $('#sray-sync-connection-form');
            this.$tablesContainer = $('#sray-sync-tables');
            this.$connectBtn = $('#sray-sync-connect');
            this.$syncAllBtn = $('#sray-sync-all');
            this.$statusContainer = $('#sray-sync-status');
            this.$progressBar = $('#sray-sync-progress');
            this.$progressText = $('#sray-sync-progress-text');
            this.$logsContainer = $('#sray-sync-logs');
            this.$testConnectionBtn = $('#sray-test-connection');
            this.$connectionStatus = $('#sray-connection-status');
            this.$tableSearch = $('#sray-table-search');
            
            // Store the nonce for AJAX requests
            this.nonce = srayWpCloner.nonce;
            this.apiUrl = srayWpCloner.apiUrl + 'sray-wp-cloner/v1/sync/';
            
            // State
            this.isConnected = false;
            this.syncInProgress = false;
            this.currentSync = null;
        },

        bindEvents: function() {
            // Test connection
            this.$testConnectionBtn.on('click', (e) => {
                e.preventDefault();
                this.testConnection();
            });

            // Connect to database
            this.$form.on('submit', (e) => {
                e.preventDefault();
                this.connectToDatabase();
            });

            // Sync all tables
            this.$syncAllBtn.on('click', () => {
                if (this.syncInProgress) {
                    if (confirm('A sync is already in progress. Do you want to stop it?')) {
                        this.stopSync();
                    }
                    return;
                }
                
                if (confirm('Are you sure you want to sync all tables? This may take a while.')) {
                    this.syncAllTables();
                }
            });

            // Table search
            this.$tableSearch.on('input', (e) => {
                const searchTerm = e.target.value.toLowerCase();
                this.filterTables(searchTerm);
            });

            // Handle window unload to stop any running syncs
            $(window).on('beforeunload', () => {
                if (this.syncInProgress) {
                    this.stopSync();
                    return 'A database sync is in progress. Are you sure you want to leave?';
                }
            });
        },

        loadTables: function() {
            this.showLoading(this.$tablesContainer);
            
            $.ajax({
                url: this.apiUrl + 'tables',
                method: 'GET',
                beforeSend: (xhr) => {
                    xhr.setRequestHeader('X-WP-Nonce', this.nonce);
                },
                success: (response) => {
                    if (response.success && response.data) {
                        this.renderTables(response.data);
                    } else {
                        this.showError('Failed to load tables: ' + (response.message || 'Unknown error'));
                    }
                },
                error: (xhr) => {
                    this.showError('Failed to load tables: ' + (xhr.responseJSON?.message || 'Network error'));
                }
            });
        },

        renderTables: function(tables) {
            if (!tables || tables.length === 0) {
                this.$tablesContainer.html('<div class="notice notice-warning">No tables found in the database.</div>');
                return;
            }

            let html = `
                <div class="sray-table-responsive">
                    <table class="wp-list-table widefat fixed striped table-view-list">
                        <thead>
                            <tr>
                                <th width="5%"><input type="checkbox" id="select-all-tables"></th>
                                <th width="45%">Table Name</th>
                                <th width="25%">Rows</th>
                                <th width="20%">Size</th>
                                <th width="5%">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
            `;

            tables.forEach((table) => {
                html += `
                    <tr data-table="${table.name}">
                        <td><input type="checkbox" class="table-checkbox" value="${table.name}"></td>
                        <td>${table.name}</td>
                        <td>${table.rows.toLocaleString()}</td>
                        <td>${table.size}</td>
                        <td>
                            <button class="button button-small sync-table-btn" data-table="${table.name}">
                                <span class="dashicons dashicons-update"></span> Sync
                            </button>
                        </td>
                    </tr>
                `;
            });

            html += `
                        </tbody>
                    </table>
                </div>
            `;

            this.$tablesContainer.html(html);
            this.bindTableEvents();
        },

        bindTableEvents: function() {
            // Select all checkbox
            $('#select-all-tables').on('change', (e) => {
                $('.table-checkbox').prop('checked', e.target.checked);
            });

            // Individual sync buttons
            $('.sync-table-btn').on('click', (e) => {
                const tableName = $(e.currentTarget).data('table');
                if (confirm(`Are you sure you want to sync the table "${tableName}"?`)) {
                    this.syncTable(tableName);
                }
            });
        },

        testConnection: function() {
            const formData = this.getFormData();
            
            this.showLoading(this.$connectionStatus);
            this.$testConnectionBtn.prop('disabled', true).text('Testing...');
            
            $.ajax({
                url: this.apiUrl + 'connect',
                method: 'POST',
                data: formData,
                beforeSend: (xhr) => {
                    xhr.setRequestHeader('X-WP-Nonce', this.nonce);
                },
                success: (response) => {
                    if (response.success) {
                        this.showSuccess('Connection successful!');
                        this.isConnected = true;
                        this.$connectBtn.prop('disabled', false);
                    } else {
                        this.showError('Connection failed: ' + (response.message || 'Unknown error'));
                    }
                },
                error: (xhr) => {
                    const error = xhr.responseJSON?.message || 'Failed to connect to database';
                    this.showError('Connection failed: ' + error);
                },
                complete: () => {
                    this.$testConnectionBtn.prop('disabled', false).text('Test Connection');
                }
            });
        },

        connectToDatabase: function() {
            if (!this.isConnected) {
                alert('Please test the connection first.');
                return;
            }
            
            this.showStatus('Connecting to database...', 'info');
            
            const formData = this.getFormData();
            
            $.ajax({
                url: this.apiUrl + 'connect',
                method: 'POST',
                data: formData,
                beforeSend: (xhr) => {
                    xhr.setRequestHeader('X-WP-Nonce', this.nonce);
                },
                success: (response) => {
                    if (response.success) {
                        this.showSuccess('Successfully connected to database!');
                        this.loadTables();
                    } else {
                        this.showError('Failed to connect: ' + (response.message || 'Unknown error'));
                    }
                },
                error: (xhr) => {
                    this.showError('Connection error: ' + (xhr.responseJSON?.message || 'Network error'));
                }
            });
        },

        syncTable: function(tableName) {
            if (this.syncInProgress) {
                alert('A sync is already in progress. Please wait for it to complete.');
                return;
            }
            
            this.syncInProgress = true;
            this.currentSync = {
                table: tableName,
                startTime: new Date(),
                processed: 0,
                total: 0
            };
            
            this.updateUIForSyncStart();
            this.showStatus(`Starting sync for table: ${tableName}`, 'info');
            
            this.performTableSync(tableName);
        },

        performTableSync: function(tableName, offset = 0) {
            if (!this.syncInProgress) return;
            
            $.ajax({
                url: this.apiUrl + 'table/' + encodeURIComponent(tableName),
                method: 'POST',
                data: {
                    batch_size: 1000,
                    offset: offset
                },
                beforeSend: (xhr) => {
                    xhr.setRequestHeader('X-WP-Nonce', this.nonce);
                },
                success: (response) => {
                    if (response.success) {
                        const data = response.data;
                        this.currentSync.processed = data.imported;
                        this.currentSync.total = data.total;
                        
                        this.updateProgress(data.imported, data.total);
                        
                        if (data.imported < data.total) {
                            // Continue with next batch
                            setTimeout(() => {
                                this.performTableSync(tableName, data.imported);
                            }, 100);
                        } else {
                            // Sync completed
                            this.syncCompleted(true, `Successfully synced table: ${tableName}`);
                        }
                    } else {
                        this.syncCompleted(false, `Failed to sync table: ${response.message || 'Unknown error'}`);
                    }
                },
                error: (xhr) => {
                    const error = xhr.responseJSON?.message || 'Network error';
                    this.syncCompleted(false, `Error syncing table: ${error}`);
                }
            });
        },

        syncAllTables: function() {
            const selectedTables = [];
            $('.table-checkbox:checked').each(function() {
                selectedTables.push($(this).val());
            });
            
            if (selectedTables.length === 0) {
                alert('Please select at least one table to sync.');
                return;
            }
            
            this.syncInProgress = true;
            this.currentSync = {
                tables: selectedTables,
                currentTableIndex: 0,
                startTime: new Date(),
                processed: 0,
                total: 0
            };
            
            this.updateUIForSyncStart();
            this.syncNextTable();
        },

        syncNextTable: function() {
            if (!this.syncInProgress || this.currentSync.currentTableIndex >= this.currentSync.tables.length) {
                this.syncCompleted(true, 'All tables have been synced successfully!');
                return;
            }
            
            const tableName = this.currentSync.tables[this.currentSync.currentTableIndex];
            this.showStatus(`Syncing table ${this.currentSync.currentTableIndex + 1} of ${this.currentSync.tables.length}: ${tableName}`, 'info');
            
            this.performTableSync(tableName);
        },

        stopSync: function() {
            this.syncInProgress = false;
            this.currentSync = null;
            this.showStatus('Sync stopped by user', 'warning');
            this.updateUIForSyncStop();
        },

        syncCompleted: function(success, message) {
            this.syncInProgress = false;
            
            if (success) {
                this.showSuccess(message);
                
                if (this.currentSync?.tables) {
                    this.currentSync.currentTableIndex++;
                    if (this.currentSync.currentTableIndex < this.currentSync.tables.length) {
                        // Continue with next table
                        setTimeout(() => this.syncNextTable(), 1000);
                        return;
                    }
                }
                
                // All done
                this.showSuccess('Database sync completed successfully!');
                this.loadTables(); // Refresh table list
            } else {
                this.showError(message);
            }
            
            this.updateUIForSyncStop();
        },

        updateProgress: function(processed, total) {
            const percent = total > 0 ? Math.round((processed / total) * 100) : 0;
            this.$progressBar.width(percent + '%').attr('aria-valuenow', percent);
            this.$progressText.text(`${processed.toLocaleString()} of ${total.toLocaleString()} rows (${percent}%)`);
            
            if (this.currentSync) {
                const elapsed = Math.floor((new Date() - this.currentSync.startTime) / 1000);
                const rowsPerSecond = processed > 0 ? Math.round(processed / elapsed) : 0;
                const remaining = rowsPerSecond > 0 ? Math.round((total - processed) / rowsPerSecond) : 0;
                
                let timeInfo = `Elapsed: ${this.formatTime(elapsed)}`;
                if (remaining > 0) {
                    timeInfo += ` | Remaining: ~${this.formatTime(remaining)}`;
                }
                
                this.$progressText.append(`<br><small>${timeInfo} | Speed: ${rowsPerSecond} rows/sec</small>`);
            }
        },

        formatTime: function(seconds) {
            const hours = Math.floor(seconds / 3600);
            const minutes = Math.floor((seconds % 3600) / 60);
            const secs = seconds % 60;
            
            let result = [];
            if (hours > 0) result.push(hours + 'h');
            if (minutes > 0 || hours > 0) result.push(minutes + 'm');
            result.push(secs + 's');
            
            return result.join(' ');
        },

        updateUIForSyncStart: function() {
            this.$progressBar.parent().show();
            this.$progressBar.width('0%').attr('aria-valuenow', 0);
            this.$progressText.text('Starting...');
            this.$syncAllBtn.text('Stop Sync').removeClass('button-primary').addClass('button-danger');
            $('.sync-table-btn, .table-checkbox, #select-all-tables').prop('disabled', true);
        },

        updateUIForSyncStop: function() {
            this.$syncAllBtn.text('Sync Selected Tables').addClass('button-primary').removeClass('button-danger');
            $('.sync-table-btn, .table-checkbox, #select-all-tables').prop('disabled', false);
        },

        filterTables: function(searchTerm) {
            if (!searchTerm) {
                $('tr[data-table]').show();
                return;
            }
            
            $('tr[data-table]').each(function() {
                const tableName = $(this).data('table').toLowerCase();
                $(this).toggle(tableName.includes(searchTerm));
            });
        },

        getFormData: function() {
            return {
                db_host: $('#db_host').val(),
                db_name: $('#db_name').val(),
                db_user: $('#db_user').val(),
                db_password: $('#db_password').val(),
                db_charset: $('#db_charset').val() || 'utf8mb4'
            };
        },

        showLoading: function($element) {
            $element.html('<div class="sray-loading"><span class="spinner is-active"></span> Loading...</div>');
        },

        showStatus: function(message, type = 'info') {
            const $status = $(`<div class="notice notice-${type} is-dismissible"><p>${message}</p></div>`);
            $status.on('click', '.notice-dismiss', () => $status.remove());
            this.$statusContainer.prepend($status);
            
            // Auto-hide after 10 seconds
            setTimeout(() => {
                $status.fadeOut(500, () => $status.remove());
            }, 10000);
            
            // Add to logs
            this.addToLog(message, type);
        },

        showSuccess: function(message) {
            this.showStatus(message, 'success');
        },

        showError: function(message) {
            this.showStatus(message, 'error');
        },

        addToLog: function(message, type = 'info') {
            const timestamp = new Date().toISOString().replace('T', ' ').substr(0, 19);
            const $log = $(`<div class="sray-log-entry sray-log-${type}">
                <span class="sray-log-time">[${timestamp}]</span>
                <span class="sray-log-message">${message}</span>
            </div>`);
            
            this.$logsContainer.prepend($log);
            
            // Limit log entries to 100
            if (this.$logsContainer.children().length > 100) {
                this.$logsContainer.children().last().remove();
            }
        }
    };

    // Initialize the database sync functionality
    DatabaseSync.init();
});
