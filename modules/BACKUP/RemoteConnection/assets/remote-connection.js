/**
 * Remote Connection Module JavaScript
 * 
 * @package SrayWpCloner
 * @subpackage RemoteConnection
 */

(function($) {
    'use strict';

    // Variables globales
    let currentSyncTaskId = null;
    let syncProgressInterval = null;

    /**
     * Test connection from form
     */
    window.testConnectionForm = function(form) {
        const url = $(form).find('input[name="url"]').val();
        const apiKey = $(form).find('input[name="api_key"]').val();
        
        if (!url || !apiKey) {
            alert(srayRemote.strings.error + ': URL and API key are required');
            return;
        }
        
        const $button = $(form).find('button:contains("Test Connection")');
        const originalText = $button.text();
        
        $button.prop('disabled', true).text(srayRemote.strings.testing || 'Testing...');
        
        $.ajax({
            url: srayRemote.ajaxUrl,
            type: 'POST',
            data: {
                action: 'sray_wpc_test_connection',
                nonce: srayRemote.nonce,
                url: url,
                api_key: apiKey
            },
            success: function(response) {
                if (response.success) {
                    showTestResult(true, response.data.site_info, response.data.latency);
                } else {
                    showTestResult(false, response.data.message);
                }
            },
            error: function(xhr, status, error) {
                showTestResult(false, 'Connection test failed: ' + error);
            },
            complete: function() {
                $button.prop('disabled', false).text(originalText);
            }
        });
    };

    /**
     * Show test result
     */
    function showTestResult(success, dataOrMessage, latency) {
        // Remove existing result
        $('.connection-test-result').remove();
        
        let message = '';
        if (success) {
            message = '<strong>' + (srayRemote.strings.connected || 'Connected!') + '</strong> ';
            if (typeof dataOrMessage === 'object') {
                message += 'Site: ' + dataOrMessage.site_name + ', Version: ' + dataOrMessage.wp_version;
                if (latency) {
                    message += ', Latency: ' + latency + 'ms';
                }
            }
        } else {
            message = '<strong>' + (srayRemote.strings.failed || 'Failed!') + '</strong> ' + dataOrMessage;
        }
        
        const $result = $('<div class="connection-test-result"></div>')
            .addClass(success ? 'success' : 'error')
            .html(message);
        
        $('.sray-wpc-connection-form .submit').before($result);
        
        // Auto-hide after 10 seconds
        setTimeout(function() {
            $result.fadeOut(function() {
                $(this).remove();
            });
        }, 10000);
    }

    /**
     * Open sync dialog
     */
    window.openSyncDialog = function(connectionId) {
        $('#sync-connection-id').val(connectionId);
        $('#sync-dialog').addClass('active');
        $('#sync-progress').hide();
        $('#sync-form').show();
    };

    /**
     * Close sync dialog
     */
    window.closeSyncDialog = function() {
        $('#sync-dialog').removeClass('active');
        if (syncProgressInterval) {
            clearInterval(syncProgressInterval);
            syncProgressInterval = null;
        }
    };

    /**
     * Edit connection
     */
    window.editConnection = function(connectionId) {
        // TODO: Load connection data and populate form
        alert('Edit functionality coming soon for connection ID: ' + connectionId);
    };

    /**
     * Start sync process
     */
    function startSync() {
        const $form = $('#sync-form');
        const connectionId = $('#sync-connection-id').val();
        const direction = $form.find('select[name="direction"]').val();
        
        const data = {
            action: 'sray_wpc_sync_remote',
            nonce: srayRemote.nonce,
            connection_id: connectionId,
            direction: direction,
            sync_database: $form.find('input[name="sync_database"]').is(':checked'),
            sync_files: $form.find('input[name="sync_files"]').is(':checked'),
            sync_uploads: $form.find('input[name="sync_uploads"]').is(':checked'),
            sync_themes: $form.find('input[name="sync_themes"]').is(':checked'),
            sync_plugins: $form.find('input[name="sync_plugins"]').is(':checked'),
            backup_first: $form.find('input[name="backup_first"]').is(':checked'),
            dry_run: $form.find('input[name="dry_run"]').is(':checked')
        };
        
        $.ajax({
            url: srayRemote.ajaxUrl,
            type: 'POST',
            data: data,
            success: function(response) {
                if (response.success) {
                    currentSyncTaskId = response.data.task_id;
                    showSyncProgress();
                    monitorSyncProgress();
                } else {
                    alert(srayRemote.strings.error + ': ' + response.data.message);
                }
            },
            error: function(xhr, status, error) {
                alert(srayRemote.strings.error + ': ' + error);
            }
        });
    }

    /**
     * Show sync progress
     */
    function showSyncProgress() {
        $('#sync-form').hide();
        $('#sync-progress').show();
        $('.sync-progress-fill').css('width', '0%').text('0%');
        $('.sync-status').text(srayRemote.strings.syncing || 'Initializing...');
    }

    /**
     * Monitor sync progress
     */
    function monitorSyncProgress() {
        if (syncProgressInterval) {
            clearInterval(syncProgressInterval);
        }
        
        syncProgressInterval = setInterval(function() {
            if (!currentSyncTaskId) {
                clearInterval(syncProgressInterval);
                return;
            }
            
            $.ajax({
                url: srayRemote.ajaxUrl,
                type: 'POST',
                data: {
                    action: 'sray_wpc_get_sync_status',
                    nonce: srayRemote.nonce,
                    task_id: currentSyncTaskId
                },
                success: function(response) {
                    if (response.success) {
                        const status = response.data;
                        updateSyncProgress(status);
                        
                        if (status.status === 'completed' || status.status === 'failed') {
                            clearInterval(syncProgressInterval);
                            syncProgressInterval = null;
                            handleSyncComplete(status);
                        }
                    }
                }
            });
        }, 2000); // Check every 2 seconds
    }

    /**
     * Update sync progress display
     */
    function updateSyncProgress(status) {
        const progress = status.progress || 0;
        $('.sync-progress-fill')
            .css('width', progress + '%')
            .text(progress + '%');
        
        if (status.message) {
            $('.sync-status').text(status.message);
        }
    }

    /**
     * Handle sync completion
     */
    function handleSyncComplete(status) {
        if (status.status === 'completed') {
            $('.sync-status').text(srayRemote.strings.syncComplete || 'Sync completed successfully!');
            setTimeout(function() {
                closeSyncDialog();
                location.reload();
            }, 3000);
        } else {
            $('.sync-status').text(srayRemote.strings.error + ': ' + (status.error || 'Sync failed'));
        }
    }

    /**
     * Cancel sync
     */
    window.cancelSync = function() {
        if (!currentSyncTaskId) return;
        
        if (confirm('Are you sure you want to cancel the current sync?')) {
            $.ajax({
                url: srayRemote.ajaxUrl,
                type: 'POST',
                data: {
                    action: 'sray_wpc_cancel_sync',
                    nonce: srayRemote.nonce,
                    task_id: currentSyncTaskId
                },
                success: function(response) {
                    if (response.success) {
                        clearInterval(syncProgressInterval);
                        syncProgressInterval = null;
                        currentSyncTaskId = null;
                        closeSyncDialog();
                    }
                }
            });
        }
    };

    /**
     * Initialize on document ready
     */
    $(document).ready(function() {
        
        // Tab navigation
        $('.sray-wpc-tabs a').on('click', function(e) {
            e.preventDefault();
            
            const target = $(this).attr('href');
            const tabName = target.split('=')[1];
            
            // Update URL without reload
            const newUrl = window.location.pathname + '?page=sray-wp-cloner-remote&tab=' + tabName;
            window.history.pushState({}, '', newUrl);
            
            // Update active tab
            $('.sray-wpc-tabs a').removeClass('active');
            $(this).addClass('active');
            
            // Show/hide content
            $('.sray-wpc-tab-content').hide();
            $('#' + tabName).show();
        });
        
        // Sync form submission
        $('#sync-form').on('submit', function(e) {
            e.preventDefault();
            startSync();
        });
        
        // Close modal when clicking outside
        $('#sync-dialog').on('click', function(e) {
            if ($(e.target).hasClass('sray-wpc-modal')) {
                closeSyncDialog();
            }
        });
        
        // Auto-refresh health scores
        if ($('.health-score').length > 0) {
            setInterval(updateHealthScores, 60000); // Every minute
        }
        
        // Initialize tooltips
        initializeTooltips();
        
        // Initialize health meters
        initializeHealthMeters();
    });

    /**
     * Update health scores
     */
    function updateHealthScores() {
        $('.health-score').each(function() {
            const $this = $(this);
            const score = parseInt($this.attr('data-score'));
            
            // Add animation
            $this.fadeOut(200, function() {
                $this.fadeIn(200);
            });
        });
    }

    /**
     * Initialize tooltips
     */
    function initializeTooltips() {
        $('.description').each(function() {
            const $this = $(this);
            $this.attr('title', $this.text());
        });
    }

    /**
     * Initialize health meters
     */
    function initializeHealthMeters() {
        $('.health-meter').each(function() {
            const $meter = $(this);
            const score = parseInt($meter.attr('data-score'));
            const $fill = $meter.find('.health-fill');
            
            // Animate fill on load
            setTimeout(function() {
                $fill.css('width', score + '%');
            }, 100);
        });
    }

    /**
     * Export connection settings
     */
    window.exportConnectionSettings = function(connectionId) {
        window.location.href = srayRemote.apiUrl + '/connections/' + connectionId + '/export';
    };

    /**
     * Import connection settings
     */
    window.importConnectionSettings = function() {
        const input = document.createElement('input');
        input.type = 'file';
        input.accept = '.json';
        
        input.onchange = function(e) {
            const file = e.target.files[0];
            if (!file) return;
            
            const reader = new FileReader();
            reader.onload = function(event) {
                try {
                    const settings = JSON.parse(event.target.result);
                    // TODO: Send settings to server for import
                    console.log('Import settings:', settings);
                } catch (error) {
                    alert('Invalid settings file');
                }
            };
            reader.readAsText(file);
        };
        
        input.click();
    };

    /**
     * Quick actions menu
     */
    window.showQuickActions = function(connectionId) {
        // TODO: Implement quick actions dropdown
        console.log('Quick actions for connection:', connectionId);
    };

    /**
     * Refresh connection status
     */
    window.refreshConnectionStatus = function(connectionId) {
        const $row = $('tr[data-connection-id="' + connectionId + '"]');
        const $badge = $row.find('.status-badge');
        
        $badge.addClass('loading');
        
        $.ajax({
            url: srayRemote.ajaxUrl,
            type: 'POST',
            data: {
                action: 'sray_wpc_check_connection',
                nonce: srayRemote.nonce,
                connection_id: connectionId
            },
            success: function(response) {
                if (response.success) {
                    const isConnected = response.data.online;
                    $badge
                        .removeClass('connected disconnected loading')
                        .addClass(isConnected ? 'connected' : 'disconnected')
                        .text(isConnected ? 'Connected' : 'Disconnected');
                    
                    // Update health score
                    if (response.data.health_score !== undefined) {
                        $row.find('.health-score')
                            .attr('data-score', response.data.health_score)
                            .text(response.data.health_score + '%');
                    }
                }
            },
            error: function() {
                $badge.removeClass('loading');
            }
        });
    };

    /**
     * Bulk actions
     */
    window.executeBulkAction = function() {
        const action = $('#bulk-action-selector').val();
        const selected = $('input.connection-checkbox:checked').map(function() {
            return $(this).val();
        }).get();
        
        if (selected.length === 0) {
            alert('Please select at least one connection');
            return;
        }
        
        switch (action) {
            case 'sync':
                // TODO: Implement bulk sync
                console.log('Bulk sync:', selected);
                break;
            case 'check':
                // TODO: Implement bulk check
                console.log('Bulk check:', selected);
                break;
            case 'delete':
                if (confirm('Delete ' + selected.length + ' connections?')) {
                    // TODO: Implement bulk delete
                    console.log('Bulk delete:', selected);
                }
                break;
        }
    };

})(jQuery);
