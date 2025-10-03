/**
 * Settings Handler - Maneja la configuración del módulo Database Sync
 * 
 * @package SrayWpCloner
 * @subpackage DatabaseSync
 */

(function($) {
    'use strict';
    
    /**
     * Manejador de configuración
     */
    const SettingsHandler = {
        
        /**
         * Inicializar
         */
        init() {
            console.log('[SettingsHandler] Initializing...');
            this.bindEvents();
            this.loadCurrentSettings();
        },
        
        /**
         * Bind event listeners
         */
        bindEvents() {
            // Form submission
            $('#settings form').on('submit', this.handleSaveSettings.bind(this));
            
            // Reset to defaults button
            this.createResetButton();
            
            // Real-time validation
            $('#batch_size').on('change', this.validateBatchSize.bind(this));
            $('#max_execution_time').on('change', this.validateExecutionTime.bind(this));
            
            // Show info tooltips
            this.initTooltips();
        },
        
        /**
         * Load current settings and display info
         */
        loadCurrentSettings() {
            const batchSize = $('#batch_size').val();
            const maxTime = $('#max_execution_time').val();
            
            this.showSettingsInfo({
                batch_size: batchSize,
                max_execution_time: maxTime
            });
        },
        
        /**
         * Create reset to defaults button
         */
        createResetButton() {
            const $submitBtn = $('#settings .submit button');
            const $resetBtn = $('<button type="button" class="sray-wpc-btn secondary" id="reset-settings">Reset to Defaults</button>');
            
            $resetBtn.on('click', this.handleResetSettings.bind(this));
            $submitBtn.after(' ').after($resetBtn);
        },
        
        /**
         * Handle save settings
         */
        handleSaveSettings(e) {
            e.preventDefault();
            
            const $form = $(e.currentTarget);
            const $submitBtn = $form.find('button[type="submit"]');
            
            // Validate before saving
            if (!this.validateForm($form)) {
                return false;
            }
            
            // Confirm save
            if (!confirm('Save these settings?')) {
                return false;
            }
            
            // Disable button
            $submitBtn.prop('disabled', true).text('Saving...');
            
            // Collect form data
            const formData = this.collectFormData($form);
            
            console.log('[SettingsHandler] Saving settings...', formData);
            
            // Save via AJAX
            this.saveSettings(formData)
                .then(response => {
                    console.log('[SettingsHandler] Settings saved', response);
                    this.handleSaveSuccess(response);
                })
                .catch(error => {
                    console.error('[SettingsHandler] Save failed', error);
                    this.handleSaveError(error);
                })
                .finally(() => {
                    $submitBtn.prop('disabled', false).text('Save Settings');
                });
            
            return false;
        },
        
        /**
         * Handle reset settings
         */
        handleResetSettings(e) {
            e.preventDefault();
            
            if (!confirm('Reset all settings to default values? This cannot be undone.')) {
                return;
            }
            
            const $btn = $(e.currentTarget);
            $btn.prop('disabled', true).text('Resetting...');
            
            console.log('[SettingsHandler] Resetting to defaults...');
            
            $.ajax({
                url: srayWpcDbSync.ajaxUrl,
                type: 'POST',
                data: {
                    action: 'sray_wpc_reset_db_settings',
                    nonce: srayWpcDbSync.nonce
                },
                dataType: 'json',
                success: (response) => {
                    if (response.success) {
                        this.applySettings(response.data);
                        this.showSuccessMessage('Settings reset to defaults successfully!');
                    } else {
                        alert('Failed to reset settings: ' + (response.data || 'Unknown error'));
                    }
                },
                error: (xhr, status, error) => {
                    alert('Failed to reset settings: ' + error);
                },
                complete: () => {
                    $btn.prop('disabled', false).text('Reset to Defaults');
                }
            });
        },
        
        /**
         * Validate form
         */
        validateForm($form) {
            let isValid = true;
            
            // Validate batch size
            const batchSize = parseInt($('#batch_size').val());
            if (batchSize < 100 || batchSize > 10000) {
                this.showFieldError('#batch_size', 'Batch size must be between 100 and 10,000');
                isValid = false;
            }
            
            // Validate execution time
            const maxTime = parseInt($('#max_execution_time').val());
            if (maxTime < 30 || maxTime > 3600) {
                this.showFieldError('#max_execution_time', 'Execution time must be between 30 and 3,600 seconds');
                isValid = false;
            }
            
            return isValid;
        },
        
        /**
         * Validate batch size
         */
        validateBatchSize(e) {
            const value = parseInt($(e.currentTarget).val());
            
            this.clearFieldError('#batch_size');
            
            if (value < 100 || value > 10000) {
                this.showFieldError('#batch_size', 'Value must be between 100 and 10,000');
            } else if (value > 5000) {
                this.showFieldWarning('#batch_size', 'Large batch sizes may cause memory issues on some servers');
            }
        },
        
        /**
         * Validate execution time
         */
        validateExecutionTime(e) {
            const value = parseInt($(e.currentTarget).val());
            
            this.clearFieldError('#max_execution_time');
            
            if (value < 30 || value > 3600) {
                this.showFieldError('#max_execution_time', 'Value must be between 30 and 3,600 seconds');
            } else if (value < 60) {
                this.showFieldWarning('#max_execution_time', 'Very short time limit may cause incomplete operations');
            }
        },
        
        /**
         * Collect form data
         */
        collectFormData($form) {
            return {
                action: 'sray_wpc_save_db_settings',
                nonce: srayWpcDbSync.nonce,
                batch_size: parseInt($('#batch_size').val()),
                max_execution_time: parseInt($('#max_execution_time').val()),
                compression: $('input[name="compression"]').prop('checked'),
                exclude_transients: $('input[name="exclude_transients"]').prop('checked'),
                exclude_cache: $('input[name="exclude_cache"]').prop('checked'),
                backup_before_import: $('input[name="backup_before_import"]').prop('checked')
            };
        },
        
        /**
         * Save settings via AJAX
         */
        saveSettings(data) {
            return new Promise((resolve, reject) => {
                $.ajax({
                    url: srayWpcDbSync.ajaxUrl,
                    type: 'POST',
                    data: data,
                    dataType: 'json',
                    timeout: 30000,
                    success: function(response) {
                        if (response.success) {
                            resolve(response.data);
                        } else {
                            reject(new Error(response.data || 'Save failed'));
                        }
                    },
                    error: function(xhr, status, error) {
                        reject(new Error(error || status || 'Unknown error'));
                    }
                });
            });
        },
        
        /**
         * Handle save success
         */
        handleSaveSuccess(data) {
            this.showSuccessMessage('Settings saved successfully!');
            
            // Update settings info display
            this.showSettingsInfo(data);
        },
        
        /**
         * Handle save error
         */
        handleSaveError(error) {
            const message = `
                <div class="notice notice-error is-dismissible">
                    <p><strong>Failed to save settings!</strong></p>
                    <p>${error.message || 'Unknown error occurred'}</p>
                </div>
            `;
            
            $('#settings .sray-wpc-card').prepend(message);
            
            // Scroll to error
            $('html, body').animate({
                scrollTop: $('#settings').offset().top - 100
            }, 500);
        },
        
        /**
         * Show success message
         */
        showSuccessMessage(text) {
            const message = `
                <div class="notice notice-success is-dismissible">
                    <p><strong>${text}</strong></p>
                </div>
            `;
            
            // Remove previous messages
            $('#settings .notice').remove();
            
            $('#settings .sray-wpc-card').prepend(message);
            
            // Scroll to message
            $('html, body').animate({
                scrollTop: $('#settings').offset().top - 100
            }, 500);
            
            // Auto-dismiss after 5 seconds
            setTimeout(() => {
                $('#settings .notice-success').fadeOut();
            }, 5000);
        },
        
        /**
         * Show settings info
         */
        showSettingsInfo(settings) {
            // Remove existing info box
            $('#settings-info').remove();
            
            // Calculate estimated performance
            const rowsPerSecond = Math.round(settings.batch_size / 0.1); // Estimate: 0.1s per batch
            const estimatedDbTime = Math.round(100000 / rowsPerSecond); // For 100k rows
            
            const infoHtml = `
                <div id="settings-info" class="sray-wpc-alert info" style="margin-bottom: 20px;">
                    <strong>Current Configuration:</strong>
                    <ul style="margin: 10px 0 0 20px;">
                        <li>Processing rate: ~${rowsPerSecond.toLocaleString()} rows/second</li>
                        <li>Estimated time for 100,000 rows: ~${estimatedDbTime} seconds</li>
                        <li>Memory usage: ${settings.batch_size < 1000 ? 'Low' : settings.batch_size < 3000 ? 'Medium' : 'High'}</li>
                        <li>Compression: ${settings.compression ? 'Enabled (~82% size reduction)' : 'Disabled'}</li>
                    </ul>
                </div>
            `;
            
            $('#settings form table').before(infoHtml);
        },
        
        /**
         * Apply settings to form
         */
        applySettings(settings) {
            $('#batch_size').val(settings.batch_size);
            $('#max_execution_time').val(settings.max_execution_time);
            $('input[name="compression"]').prop('checked', settings.compression);
            $('input[name="exclude_transients"]').prop('checked', settings.exclude_transients);
            $('input[name="exclude_cache"]').prop('checked', settings.exclude_cache);
            $('input[name="backup_before_import"]').prop('checked', settings.backup_before_import);
            
            this.showSettingsInfo(settings);
        },
        
        /**
         * Show field error
         */
        showFieldError(fieldId, message) {
            this.clearFieldError(fieldId);
            
            $(fieldId).css('border-color', '#dc3232');
            $(fieldId).after(`<p class="field-error" style="color: #dc3232; margin: 5px 0;">${message}</p>`);
        },
        
        /**
         * Show field warning
         */
        showFieldWarning(fieldId, message) {
            this.clearFieldError(fieldId);
            
            $(fieldId).css('border-color', '#ffb900');
            $(fieldId).after(`<p class="field-error" style="color: #856404; margin: 5px 0;">⚠️ ${message}</p>`);
        },
        
        /**
         * Clear field error
         */
        clearFieldError(fieldId) {
            $(fieldId).css('border-color', '');
            $(fieldId).siblings('.field-error').remove();
        },
        
        /**
         * Initialize tooltips
         */
        initTooltips() {
            // Add help icons with tooltips
            const tooltips = {
                'batch_size': 'Higher values = faster processing but more memory usage. Recommended: 1000-2000 for shared hosting.',
                'max_execution_time': 'Maximum time allowed for database operations. Increase for large databases.',
            };
            
            $.each(tooltips, function(fieldId, text) {
                const $label = $('label[for="' + fieldId + '"]');
                $label.append(` <span class="help-icon dashicons dashicons-info" title="${text}" style="cursor: help;"></span>`);
            });
            
            // Initialize WordPress-style tooltips
            $('.help-icon').on('mouseenter', function() {
                const $this = $(this);
                const title = $this.attr('title');
                
                if (title) {
                    $this.attr('data-title', title).removeAttr('title');
                    
                    const $tooltip = $(`<div class="settings-tooltip">${$this.attr('data-title')}</div>`);
                    $('body').append($tooltip);
                    
                    const offset = $this.offset();
                    $tooltip.css({
                        position: 'absolute',
                        top: offset.top - $tooltip.outerHeight() - 5,
                        left: offset.left - ($tooltip.outerWidth() / 2) + ($this.outerWidth() / 2),
                        background: '#444',
                        color: '#fff',
                        padding: '8px 12px',
                        borderRadius: '3px',
                        fontSize: '12px',
                        maxWidth: '300px',
                        zIndex: 9999
                    }).fadeIn(200);
                }
            }).on('mouseleave', function() {
                $('.settings-tooltip').fadeOut(200, function() {
                    $(this).remove();
                });
            });
        }
    };
    
    // Initialize on document ready
    $(document).ready(function() {
        // Only initialize on Database Sync page and Settings tab
        if ($('#settings').length > 0) {
            // Wait for tab to be active
            const initWhenActive = function() {
                if ($('#settings').is(':visible')) {
                    SettingsHandler.init();
                } else {
                    // Initialize when Settings tab is clicked
                    $('a[href="#settings"]').one('click', function() {
                        setTimeout(() => SettingsHandler.init(), 100);
                    });
                }
            };
            
            initWhenActive();
        }
    });
    
})(jQuery);
