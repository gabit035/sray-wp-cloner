/**
 * Auto Backup Module JavaScript
 * 
 * Handles all client-side interactions for the Auto Backup module
 */

(function($) {
    'use strict';
    
    // ==========================================================================
    // Module State
    // ==========================================================================
    
    const AutoBackup = {
        
        // Check if backup is in progress
        checkBackupStatus: function() {
            $.ajax({
                url: srayAutoBackup.ajaxUrl,
                method: 'POST',
                data: {
                    action: 'sray_wpc_get_backup_status',
                    nonce: srayAutoBackup.nonce
                },
                success: function(response) {
                    if (response.success && response.data.in_progress) {
                        AutoBackup.showBackupProgress();
                    }
                }
            });
        },
        
        // Show backup progress
        showBackupProgress: function() {
            const $banner = $('.sray-wpc-status-banner');
            
            if ($banner.find('.backup-progress').length === 0) {
                $banner.prepend(`
                    <div class="backup-progress notice notice-info inline">
                        <span class="dashicons dashicons-update spin"></span>
                        <strong>${srayAutoBackup.strings.backupInProgress}</strong>
                    </div>
                `);
            }
            
            // Check again in 5 seconds
            setTimeout(function() {
                AutoBackup.checkBackupStatus();
            }, 5000);
        },
        
        // Hide backup progress
        hideBackupProgress: function() {
            $('.backup-progress').remove();
        }
    };
    
    // ==========================================================================
    // Document Ready
    // ==========================================================================
    
    $(document).ready(function() {
        
        // Check initial backup status
        AutoBackup.checkBackupStatus();
        
        // ==========================================================================
        // Create Backup Modal
        // ==========================================================================
        
        // Open modal
        $('.sray-wpc-create-backup-now').on('click', function(e) {
            e.preventDefault();
            $('#sray-wpc-create-backup-modal').fadeIn(200);
        });
        
        // Close modal
        $('.sray-wpc-modal-close').on('click', function() {
            $(this).closest('.sray-wpc-modal').fadeOut(200);
        });
        
        // Close on outside click
        $('.sray-wpc-modal').on('click', function(e) {
            if ($(e.target).hasClass('sray-wpc-modal')) {
                $(this).fadeOut(200);
            }
        });
        
        // Close on ESC key
        $(document).on('keydown', function(e) {
            if (e.key === 'Escape') {
                $('.sray-wpc-modal').fadeOut(200);
            }
        });
        
        // ==========================================================================
        // Create Backup
        // ==========================================================================
        
        $('#sray-wpc-confirm-create-backup').on('click', function() {
            const $btn = $(this);
            const $form = $('#sray-wpc-create-backup-form');
            const originalText = $btn.html();
            
            // Validate - at least one option must be checked
            const hasSelection = $form.find('input[type="checkbox"]:checked').length > 0;
            
            if (!hasSelection) {
                alert('Please select at least one backup option (Database, Files, Plugins, or Themes)');
                return;
            }
            
            // Confirm action
            if (!confirm(srayAutoBackup.strings.confirmBackup)) {
                return;
            }
            
            // Disable button
            $btn.prop('disabled', true)
                .html('<span class="dashicons dashicons-update spin"></span> ' + 
                      srayAutoBackup.strings.backupInProgress);
            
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
            
            // Send AJAX request
            $.ajax({
                url: srayAutoBackup.ajaxUrl,
                method: 'POST',
                data: formData,
                timeout: 300000, // 5 minutes
                success: function(response) {
                    if (response.success) {
                        // Close modal
                        $('#sray-wpc-create-backup-modal').fadeOut(200);
                        
                        // Show success message
                        AutoBackup.showNotice('success', srayAutoBackup.strings.backupComplete);
                        
                        // Reload page to show new backup
                        setTimeout(function() {
                            window.location.reload();
                        }, 1500);
                    } else {
                        alert(srayAutoBackup.strings.backupError + '\n\n' + 
                              (response.data.message || 'Unknown error'));
                    }
                },
                error: function(xhr, status, error) {
                    let errorMsg = srayAutoBackup.strings.backupError;
                    
                    if (status === 'timeout') {
                        errorMsg += '\n\nThe backup operation timed out. This might be due to a large site or server limitations.';
                    } else {
                        errorMsg += '\n\n' + error;
                    }
                    
                    alert(errorMsg);
                },
                complete: function() {
                    $btn.prop('disabled', false).html(originalText);
                }
            });
        });
        
        // ==========================================================================
        // Restore Backup
        // ==========================================================================
        
        $('.sray-wpc-restore-backup').on('click', function() {
            const $btn = $(this);
            const backupId = $btn.data('backup-id');
            const originalText = $btn.html();
            
            if (!confirm(srayAutoBackup.strings.confirmRestore)) {
                return;
            }
            
            $btn.prop('disabled', true)
                .html('<span class="dashicons dashicons-update spin"></span> Restoring...');
            
            $.ajax({
                url: srayAutoBackup.ajaxUrl,
                method: 'POST',
                data: {
                    action: 'sray_wpc_restore_backup',
                    nonce: srayAutoBackup.nonce,
                    backup_id: backupId,
                    restore_database: 1,
                    restore_files: 1,
                    create_safety_backup: 1
                },
                timeout: 300000, // 5 minutes
                success: function(response) {
                    if (response.success) {
                        alert('✓ Backup restored successfully!\n\nThe page will reload now.');
                        window.location.reload();
                    } else {
                        alert('✗ Restore failed: ' + (response.data.message || 'Unknown error'));
                    }
                },
                error: function(xhr, status, error) {
                    alert('✗ Restore failed: ' + error);
                },
                complete: function() {
                    $btn.prop('disabled', false).html(originalText);
                }
            });
        });
        
        // ==========================================================================
        // Delete Backup
        // ==========================================================================
        
        $('.sray-wpc-delete-backup').on('click', function() {
            const $btn = $(this);
            const backupId = $btn.data('backup-id');
            const $row = $btn.closest('tr');
            
            if (!confirm(srayAutoBackup.strings.confirmDelete)) {
                return;
            }
            
            $btn.prop('disabled', true);
            
            $.ajax({
                url: srayAutoBackup.ajaxUrl,
                method: 'POST',
                data: {
                    action: 'sray_wpc_delete_backup',
                    nonce: srayAutoBackup.nonce,
                    backup_id: backupId
                },
                success: function(response) {
                    if (response.success) {
                        $row.fadeOut(300, function() {
                            $(this).remove();
                            
                            // Check if table is empty
                            if ($('.sray-wpc-backups-list tbody tr').length === 0) {
                                window.location.reload();
                            }
                        });
                    } else {
                        alert('✗ Delete failed: ' + (response.data.message || 'Unknown error'));
                        $btn.prop('disabled', false);
                    }
                },
                error: function() {
                    alert('✗ Delete failed: Network error');
                    $btn.prop('disabled', false);
                }
            });
        });
        
        // ==========================================================================
        // Refresh Backups List
        // ==========================================================================
        
        $('#refresh-backups').on('click', function() {
            const $btn = $(this);
            const originalText = $btn.html();
            
            $btn.prop('disabled', true)
                .html('<span class="dashicons dashicons-update spin"></span> Refreshing...');
            
            $.ajax({
                url: srayAutoBackup.ajaxUrl,
                method: 'POST',
                data: {
                    action: 'sray_wpc_get_backup_list',
                    nonce: srayAutoBackup.nonce
                },
                success: function(response) {
                    if (response.success) {
                        window.location.reload();
                    }
                },
                complete: function() {
                    $btn.prop('disabled', false).html(originalText);
                }
            });
        });
        
        // ==========================================================================
        // Save Schedule Settings
        // ==========================================================================
        
        $('#sray-wpc-schedule-form').on('submit', function(e) {
            e.preventDefault();
            
            const $form = $(this);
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
            
            $.ajax({
                url: srayAutoBackup.ajaxUrl,
                method: 'POST',
                data: formData,
                success: function(response) {
                    if (response.success) {
                        AutoBackup.showNotice('success', '✓ Settings saved successfully!');
                        
                        // Reload to update schedule info
                        setTimeout(function() {
                            window.location.reload();
                        }, 1000);
                    } else {
                        AutoBackup.showNotice('error', '✗ ' + (response.data.message || 'Save failed'));
                    }
                },
                error: function() {
                    AutoBackup.showNotice('error', '✗ Network error');
                },
                complete: function() {
                    $btn.prop('disabled', false).html(originalText);
                }
            });
        });
        
        // ==========================================================================
        // Run Backup Now
        // ==========================================================================
        
        $('#run-backup-now').on('click', function() {
            $('.sray-wpc-create-backup-now').first().click();
        });
        
        // ==========================================================================
        // Save Settings
        // ==========================================================================
        
        $('#sray-wpc-settings-form').on('submit', function(e) {
            e.preventDefault();
            
            const $form = $(this);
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
            
            $.ajax({
                url: srayAutoBackup.ajaxUrl,
                method: 'POST',
                data: formData,
                success: function(response) {
                    if (response.success) {
                        AutoBackup.showNotice('success', '✓ Settings saved successfully!');
                    } else {
                        AutoBackup.showNotice('error', '✗ ' + (response.data.message || 'Save failed'));
                    }
                },
                error: function() {
                    AutoBackup.showNotice('error', '✗ Network error');
                },
                complete: function() {
                    $btn.prop('disabled', false).html(originalText);
                }
            });
        });
        
        // ==========================================================================
        // Helper: Show Notice
        // ==========================================================================
        
        AutoBackup.showNotice = function(type, message) {
            const $notice = $('<div class="notice notice-' + type + ' is-dismissible"><p>' + 
                            message + '</p></div>');
            
            $('.sray-wpc-header').after($notice);
            
            // Auto dismiss after 5 seconds
            setTimeout(function() {
                $notice.fadeOut(300, function() {
                    $(this).remove();
                });
            }, 5000);
            
            // Scroll to notice
            $('html, body').animate({
                scrollTop: $notice.offset().top - 100
            }, 300);
        };
        
    });
    
})(jQuery);
