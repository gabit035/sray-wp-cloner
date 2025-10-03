/**
 * Auto Backup Module - Enhanced JavaScript
 * 
 * Handles all client-side interactions for the Auto Backup module
 * with improved UX, error handling, and progress tracking
 * 
 * @package SrayWpCloner
 * @subpackage AutoBackup
 */

(function($) {
    'use strict';
    
    /**
     * Main AutoBackup Handler
     */
    const AutoBackup = {
        
        /**
         * Poll interval ID
         */
        pollInterval: null,
        
        /**
         * Initialize
         */
        init() {
            console.log('[AutoBackup] Initializing...');
            this.bindEvents();
            this.checkBackupStatus();
        },
        
        /**
         * Bind all event listeners
         */
        bindEvents() {
            // Modal controls
            $('.sray-wpc-create-backup-now').on('click', this.openCreateBackupModal.bind(this));
            $('.sray-wpc-modal-close').on('click', this.closeModal.bind(this));
            $('.sray-wpc-modal').on('click', this.handleModalOutsideClick.bind(this));
            $(document).on('keydown', this.handleEscapeKey.bind(this));
            
            // Backup actions
            $('#sray-wpc-confirm-create-backup').on('click', this.createBackup.bind(this));
            $(document).on('click', '.sray-wpc-restore-backup', this.restoreBackup.bind(this));
            $(document).on('click', '.sray-wpc-delete-backup', this.deleteBackup.bind(this));
            $('#refresh-backups').on('click', this.refreshBackupsList.bind(this));
            
            // Filter backups
            $('#filter-type').on('change', this.filterBackups.bind(this));
            
            // Schedule form
            $('#sray-wpc-schedule-form').on('submit', this.saveScheduleSettings.bind(this));
            $('#run-backup-now').on('click', () => $('.sray-wpc-create-backup-now').first().click());
            
            // Enable/disable schedule
            $('input[name="enabled"]').on('change', this.toggleScheduleStatus.bind(this));
            
            // Settings form
            $('#sray-wpc-settings-form').on('submit', this.saveSettings.bind(this));
            
            // Test storage connection
            $(document).on('click', '.test-storage-connection', this.testStorageConnection.bind(this));
            
            // Backup content checkboxes in modal
            $('#sray-wpc-create-backup-form input[type="checkbox"]').on('change', this.updateBackupEstimate.bind(this));
        },
        
        /**
         * Check backup status periodically
         */
        checkBackupStatus() {
            $.ajax({
                url: srayAutoBackup.ajaxUrl,
                method: 'POST',
                data: {
                    action: 'sray_wpc_get_backup_status',
                    nonce: srayAutoBackup.nonce
                },
                success: (response) => {
                    if (response.success && response.data.in_progress) {
                        this.showBackupProgress();
                    } else {
                        this.hideBackupProgress();
                    }
                }
            });
        },
        
        /**
         * Show backup progress indicator
         */
        showBackupProgress() {
            const $banner = $('.sray-wpc-status-banner');
            
            if ($banner.find('.backup-progress').length === 0) {
                $banner.prepend(`
                    <div class="backup-progress notice notice-info inline">
                        <span class="dashicons dashicons-update spin"></span>
                        <strong>${srayAutoBackup.strings.backupInProgress}</strong>
                        <small>This may take several minutes...</small>
                    </div>
                `);
            }
            
            // Continue polling
            if (!this.pollInterval) {
                this.pollInterval = setInterval(() => {
                    this.checkBackupStatus();
                }, 5000);
            }
        },
        
        /**
         * Hide backup progress indicator
         */
        hideBackupProgress() {
            $('.backup-progress').remove();
            
            if (this.pollInterval) {
                clearInterval(this.pollInterval);
                this.pollInterval = null;
            }
        },
        
        /**
         * Open create backup modal
         */
        openCreateBackupModal(e) {
            e.preventDefault();
            $('#sray-wpc-create-backup-modal').fadeIn(200);
            
            // Reset form
            $('#sray-wpc-create-backup-form')[0].reset();
            
            // Set defaults
            $('#sray-wpc-create-backup-form input[name="database"]').prop('checked', true);
            $('#sray-wpc-create-backup-form input[name="files"]').prop('checked', true);
            
            // Update estimate
            this.updateBackupEstimate();
        },
        
        /**
         * Close modal
         */
        closeModal() {
            $('.sray-wpc-modal').fadeOut(200);
        },
        
        /**
         * Handle modal outside click
         */
        handleModalOutsideClick(e) {
            if ($(e.target).hasClass('sray-wpc-modal')) {
                this.closeModal();
            }
        },
        
        /**
         * Handle escape key
         */
        handleEscapeKey(e) {
            if (e.key === 'Escape') {
                this.closeModal();
            }
        },
        
        /**
         * Update backup size estimate
         */
        updateBackupEstimate() {
            const $form = $('#sray-wpc-create-backup-form');
            const hasDatabase = $form.find('input[name="database"]').is(':checked');
            const hasFiles = $form.find('input[name="files"]').is(':checked');
            const hasPlugins = $form.find('input[name="plugins"]').is(':checked');
            const hasThemes = $form.find('input[name="themes"]').is(':checked');
            
            // Remove existing estimate
            $('.backup-estimate').remove();
            
            // Build estimate message
            const items = [];
            if (hasDatabase) items.push('Database');
            if (hasFiles) items.push('Uploads');
            if (hasPlugins) items.push('Plugins');
            if (hasThemes) items.push('Themes');
            
            if (items.length > 0) {
                const estimate = `
                    <div class="backup-estimate" style="padding: 10px; background: #f0f0f1; border-radius: 3px; margin-top: 15px;">
                        <strong>Will backup:</strong> ${items.join(', ')}
                        <br><small>Estimated time: ${this.estimateTime(items.length)} | Size varies by content</small>
                    </div>
                `;
                
                $('#sray-wpc-create-backup-form').append(estimate);
            }
        },
        
        /**
         * Estimate backup time
         */
        estimateTime(itemCount) {
            const baseTime = 30; // seconds
            const timePerItem = 15;
            const total = baseTime + (itemCount * timePerItem);
            
            if (total < 60) {
                return `~${total} seconds`;
            } else {
                return `~${Math.ceil(total / 60)} minutes`;
            }
        },
        
        /**
         * Create backup
         */
        createBackup() {
            const $btn = $('#sray-wpc-confirm-create-backup');
            const $form = $('#sray-wpc-create-backup-form');
            const originalText = $btn.html();
            
            // Validate - at least one option must be checked
            const hasSelection = $form.find('input[type="checkbox"]:checked').length > 0;
            
            if (!hasSelection) {
                this.showNotice('error', 'Please select at least one backup option');
                return;
            }
            
            // Confirm action
            if (!confirm(srayAutoBackup.strings.confirmBackup)) {
                return;
            }
            
            // Disable button
            $btn.prop('disabled', true)
                .html('<span class="dashicons dashicons-update spin"></span> Creating backup...');
            
            // Prepare data
            const formData = {
                action: 'sray_wpc_create_backup',
                nonce: srayAutoBackup.nonce,
                database: $form.find('input[name="database"]').is(':checked') ? 1 : 0,
                files: $form.find('input[name="files"]').is(':checked') ? 1 : 0,
                plugins: $form.find('input[name="plugins"]').is(':checked') ? 1 : 0,
                themes: $form.find('input[name="themes"]').is(':checked') ? 1 : 0,
                compression: $form.find('select[name="compression"]').val(),
                description: $form.find('textarea[name="description"]').val()
            };
            
            console.log('[AutoBackup] Creating backup...', formData);
            
            // Send AJAX request
            $.ajax({
                url: srayAutoBackup.ajaxUrl,
                method: 'POST',
                data: formData,
                timeout: 600000, // 10 minutes
                success: (response) => {
                    if (response.success) {
                        // Close modal
                        this.closeModal();
                        
                        // Show success message
                        this.showNotice('success', srayAutoBackup.strings.backupComplete);
                        
                        console.log('[AutoBackup] Backup created successfully', response.data);
                        
                        // Reload page to show new backup
                        setTimeout(() => {
                            window.location.reload();
                        }, 2000);
                    } else {
                        const errorMsg = response.data?.message || 'Unknown error';
                        this.showNotice('error', srayAutoBackup.strings.backupError + ': ' + errorMsg);
                        console.error('[AutoBackup] Backup failed', response);
                    }
                },
                error: (xhr, status, error) => {
                    let errorMsg = srayAutoBackup.strings.backupError;
                    
                    if (status === 'timeout') {
                        errorMsg = 'Backup timed out. This might be due to a large site or server limitations.';
                    } else {
                        errorMsg += ': ' + error;
                    }
                    
                    this.showNotice('error', errorMsg);
                    console.error('[AutoBackup] AJAX error', { status, error, xhr });
                },
                complete: () => {
                    $btn.prop('disabled', false).html(originalText);
                }
            });
        },
        
        /**
         * Restore backup
         */
        restoreBackup(e) {
            const $btn = $(e.currentTarget);
            const backupId = $btn.data('backup-id');
            const originalText = $btn.html();
            
            if (!confirm(srayAutoBackup.strings.confirmRestore)) {
                return;
            }
            
            // Show restore options modal
            const restoreModal = this.showRestoreOptionsModal(backupId);
            
            if (!restoreModal) {
                // If no modal, proceed with default options
                this.executeRestore(backupId, {
                    restore_database: 1,
                    restore_files: 1,
                    create_safety_backup: 1
                }, $btn, originalText);
            }
        },
        
        /**
         * Show restore options modal
         */
        showRestoreOptionsModal(backupId) {
            // For now, use default options
            // TODO: Create a proper restore options modal
            return false;
        },
        
        /**
         * Execute restore
         */
        executeRestore(backupId, options, $btn, originalText) {
            $btn.prop('disabled', true)
                .html('<span class="dashicons dashicons-update spin"></span> Restoring...');
            
            console.log('[AutoBackup] Restoring backup...', { backupId, options });
            
            $.ajax({
                url: srayAutoBackup.ajaxUrl,
                method: 'POST',
                data: {
                    action: 'sray_wpc_restore_backup',
                    nonce: srayAutoBackup.nonce,
                    backup_id: backupId,
                    ...options
                },
                timeout: 600000, // 10 minutes
                success: (response) => {
                    if (response.success) {
                        this.showNotice('success', 'Backup restored successfully!');
                        console.log('[AutoBackup] Restore complete', response.data);
                        
                        setTimeout(() => {
                            window.location.reload();
                        }, 2000);
                    } else {
                        const errorMsg = response.data?.message || 'Unknown error';
                        this.showNotice('error', 'Restore failed: ' + errorMsg);
                        console.error('[AutoBackup] Restore failed', response);
                        $btn.prop('disabled', false).html(originalText);
                    }
                },
                error: (xhr, status, error) => {
                    this.showNotice('error', 'Restore failed: ' + error);
                    console.error('[AutoBackup] Restore AJAX error', { status, error });
                    $btn.prop('disabled', false).html(originalText);
                }
            });
        },
        
        /**
         * Delete backup
         */
        deleteBackup(e) {
            const $btn = $(e.currentTarget);
            const backupId = $btn.data('backup-id');
            const $row = $btn.closest('tr');
            
            if (!confirm(srayAutoBackup.strings.confirmDelete)) {
                return;
            }
            
            $btn.prop('disabled', true);
            
            console.log('[AutoBackup] Deleting backup...', backupId);
            
            $.ajax({
                url: srayAutoBackup.ajaxUrl,
                method: 'POST',
                data: {
                    action: 'sray_wpc_delete_backup',
                    nonce: srayAutoBackup.nonce,
                    backup_id: backupId
                },
                success: (response) => {
                    if (response.success) {
                        $row.fadeOut(300, function() {
                            $(this).remove();
                            
                            // Check if table is empty
                            const remainingRows = $('.sray-wpc-backups-list tbody tr:visible').length;
                            
                            if (remainingRows === 0) {
                                window.location.reload();
                            } else {
                                AutoBackup.showNotice('success', 'Backup deleted successfully');
                            }
                        });
                        
                        console.log('[AutoBackup] Backup deleted', backupId);
                    } else {
                        const errorMsg = response.data?.message || 'Unknown error';
                        this.showNotice('error', 'Delete failed: ' + errorMsg);
                        $btn.prop('disabled', false);
                    }
                },
                error: (xhr, status, error) => {
                    this.showNotice('error', 'Delete failed: ' + error);
                    console.error('[AutoBackup] Delete AJAX error', { status, error });
                    $btn.prop('disabled', false);
                }
            });
        },
        
        /**
         * Refresh backups list
         */
        refreshBackupsList() {
            const $btn = $('#refresh-backups');
            const originalText = $btn.html();
            
            $btn.prop('disabled', true)
                .html('<span class="dashicons dashicons-update spin"></span> Refreshing...');
            
            console.log('[AutoBackup] Refreshing backups list...');
            
            $.ajax({
                url: srayAutoBackup.ajaxUrl,
                method: 'POST',
                data: {
                    action: 'sray_wpc_get_backup_list',
                    nonce: srayAutoBackup.nonce
                },
                success: (response) => {
                    if (response.success) {
                        window.location.reload();
                    } else {
                        this.showNotice('error', 'Refresh failed');
                        $btn.prop('disabled', false).html(originalText);
                    }
                },
                error: () => {
                    this.showNotice('error', 'Refresh failed: Network error');
                    $btn.prop('disabled', false).html(originalText);
                }
            });
        },
        
        /**
         * Filter backups by type
         */
        filterBackups() {
            const filterValue = $('#filter-type').val();
            const $rows = $('.sray-wpc-backups-list tbody tr');
            
            if (!filterValue) {
                $rows.show();
                return;
            }
            
            $rows.each(function() {
                const $row = $(this);
                const type = $row.find('.backup-type').text().toLowerCase();
                
                if (type.includes(filterValue.toLowerCase())) {
                    $row.show();
                } else {
                    $row.hide();
                }
            });
            
            console.log('[AutoBackup] Filtered backups by type:', filterValue);
        },
        
        /**
         * Save schedule settings
         */
        saveScheduleSettings(e) {
            e.preventDefault();
            
            const $form = $(e.currentTarget);
            const $btn = $form.find('button[type="submit"]');
            const originalText = $btn.html();
            
            $btn.prop('disabled', true)
                .html('<span class="dashicons dashicons-update spin"></span> Saving...');
            
            const formData = {
                action: 'sray_wpc_save_backup_settings',
                nonce: srayAutoBackup.nonce,
                enabled: $form.find('input[name="enabled"]').is(':checked') ? 1 : 0,
                schedule: $form.find('select[name="schedule"]').val(),
                backup_database: $form.find('input[name="backup_database"]').is(':checked') ? 1 : 0,
                backup_files: $form.find('input[name="backup_files"]').is(':checked') ? 1 : 0,
                backup_plugins: $form.find('input[name="backup_plugins"]').is(':checked') ? 1 : 0,
                backup_themes: $form.find('input[name="backup_themes"]').is(':checked') ? 1 : 0,
                compression: $form.find('select[name="compression"]').val()
            };
            
            console.log('[AutoBackup] Saving schedule settings...', formData);
            
            $.ajax({
                url: srayAutoBackup.ajaxUrl,
                method: 'POST',
                data: formData,
                success: (response) => {
                    if (response.success) {
                        this.showNotice('success', 'Schedule settings saved successfully!');
                        
                        // Reload to update schedule info
                        setTimeout(() => {
                            window.location.reload();
                        }, 1500);
                    } else {
                        const errorMsg = response.data?.message || 'Save failed';
                        this.showNotice('error', errorMsg);
                    }
                },
                error: () => {
                    this.showNotice('error', 'Network error');
                },
                complete: () => {
                    $btn.prop('disabled', false).html(originalText);
                }
            });
        },
        
        /**
         * Toggle schedule status UI
         */
        toggleScheduleStatus(e) {
            const isEnabled = $(e.currentTarget).is(':checked');
            const $scheduleOptions = $('.schedule-options');
            
            if (isEnabled) {
                $scheduleOptions.removeClass('disabled');
                $('.schedule-status').html('<span class="status-badge status-active">Active</span>');
            } else {
                $scheduleOptions.addClass('disabled');
                $('.schedule-status').html('<span class="status-badge status-inactive">Inactive</span>');
            }
        },
        
        /**
         * Save general settings
         */
        saveSettings(e) {
            e.preventDefault();
            
            const $form = $(e.currentTarget);
            const $btn = $form.find('button[type="submit"]');
            const originalText = $btn.html();
            
            $btn.prop('disabled', true)
                .html('<span class="dashicons dashicons-update spin"></span> Saving...');
            
            const formData = {
                action: 'sray_wpc_save_backup_settings',
                nonce: srayAutoBackup.nonce
            };
            
            // Collect all form data
            $form.find('input, select, textarea').each(function() {
                const $input = $(this);
                const name = $input.attr('name');
                
                if (!name) return;
                
                if ($input.attr('type') === 'checkbox') {
                    formData[name] = $input.is(':checked') ? 1 : 0;
                } else {
                    formData[name] = $input.val();
                }
            });
            
            console.log('[AutoBackup] Saving settings...', formData);
            
            $.ajax({
                url: srayAutoBackup.ajaxUrl,
                method: 'POST',
                data: formData,
                success: (response) => {
                    if (response.success) {
                        this.showNotice('success', 'Settings saved successfully!');
                    } else {
                        const errorMsg = response.data?.message || 'Save failed';
                        this.showNotice('error', errorMsg);
                    }
                },
                error: () => {
                    this.showNotice('error', 'Network error');
                },
                complete: () => {
                    $btn.prop('disabled', false).html(originalText);
                }
            });
        },
        
        /**
         * Test storage connection
         */
        testStorageConnection(e) {
            const $btn = $(e.currentTarget);
            const destination = $btn.data('destination');
            const originalText = $btn.html();
            
            $btn.prop('disabled', true)
                .html('<span class="dashicons dashicons-update spin"></span> Testing...');
            
            console.log('[AutoBackup] Testing storage connection...', destination);
            
            $.ajax({
                url: srayAutoBackup.ajaxUrl,
                method: 'POST',
                data: {
                    action: 'sray_wpc_test_storage_connection',
                    nonce: srayAutoBackup.nonce,
                    destination: destination
                },
                success: (response) => {
                    if (response.success) {
                        this.showNotice('success', 'Connection test successful!');
                    } else {
                        const errorMsg = response.data?.message || 'Test failed';
                        this.showNotice('error', 'Connection test failed: ' + errorMsg);
                    }
                },
                error: () => {
                    this.showNotice('error', 'Connection test failed: Network error');
                },
                complete: () => {
                    $btn.prop('disabled', false).html(originalText);
                }
            });
        },
        
        /**
         * Show notice message
         */
        showNotice(type, message) {
            const $notice = $(`
                <div class="notice notice-${type} is-dismissible">
                    <p>${message}</p>
                    <button type="button" class="notice-dismiss">
                        <span class="screen-reader-text">Dismiss this notice.</span>
                    </button>
                </div>
            `);
            
            // Remove existing notices
            $('.sray-wpc-autobackup .notice').remove();
            
            $('.sray-wpc-header').after($notice);
            
            // Auto dismiss after 5 seconds
            setTimeout(() => {
                $notice.fadeOut(300, function() {
                    $(this).remove();
                });
            }, 5000);
            
            // Scroll to notice
            $('html, body').animate({
                scrollTop: $notice.offset().top - 100
            }, 300);
            
            // Manual dismiss
            $notice.find('.notice-dismiss').on('click', function() {
                $notice.fadeOut(300, function() {
                    $(this).remove();
                });
            });
        }
    };
    
    /**
     * Initialize on document ready
     */
    $(document).ready(function() {
        if ($('.sray-wpc-autobackup').length > 0) {
            AutoBackup.init();
        }
    });
    
    /**
     * Add CSS for spin animation
     */
    const style = document.createElement('style');
    style.textContent = `
        @keyframes spin {
            from { transform: rotate(0deg); }
            to { transform: rotate(360deg); }
        }
        .spin { animation: spin 1s linear infinite; }
        .schedule-options.disabled {
            opacity: 0.5;
            pointer-events: none;
        }
    `;
    document.head.appendChild(style);
    
})(jQuery);
