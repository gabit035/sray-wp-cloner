/**
 * Export Handler - Maneja el formulario de exportación de base de datos
 * 
 * @package SrayWpCloner
 * @subpackage DatabaseSync
 */

(function($) {
    'use strict';
    
    /**
     * Manejador de exportación
     */
    const ExportHandler = {
        
        /**
         * Inicializar
         */
        init() {
            console.log('[ExportHandler] Initializing...');
            this.bindEvents();
            this.updateTableCount();
        },
        
        /**
         * Bind event listeners
         */
        bindEvents() {
            // Select all tables checkbox
            $('#select-all-tables').on('change', this.handleSelectAll.bind(this));
            
            // Individual table checkboxes
            $('input[name="tables[]"]').on('change', this.updateTableCount.bind(this));
            
            // Export form submission
            $('.sray-wpc-export-form').on('submit', this.handleExportSubmit.bind(this));
            
            // Estimate size button
            $('.sray-wpc-export-form button[onclick*="estimateExportSize"]').on('click', (e) => {
                e.preventDefault();
                this.estimateSize();
            });
        },
        
        /**
         * Handle select all tables
         */
        handleSelectAll(e) {
            const isChecked = $(e.currentTarget).prop('checked');
            $('input[name="tables[]"]').prop('checked', isChecked);
            this.updateTableCount();
        },
        
        /**
         * Update table count display
         */
        updateTableCount() {
            const totalTables = $('input[name="tables[]"]').length;
            const selectedTables = $('input[name="tables[]"]:checked').length;
            
            $('.sray-wpc-table-count').text(
                `${selectedTables} of ${totalTables} tables selected`
            );
        },
        
        /**
         * Handle export form submission
         */
        handleExportSubmit(e) {
            e.preventDefault();
            
            const $form = $(e.currentTarget);
            const $submitBtn = $form.find('button[type="submit"]');
            
            // Validate tables selection
            const selectedTables = $('input[name="tables[]"]:checked');
            if (selectedTables.length === 0) {
                alert('Please select at least one table to export.');
                return false;
            }
            
            // Confirm export
            if (!confirm('Are you sure you want to export the selected tables?')) {
                return false;
            }
            
            // Disable button and show loading
            $submitBtn.prop('disabled', true).text('Exporting...');
            
            // Collect form data
            const formData = this.collectFormData($form);
            
            console.log('[ExportHandler] Starting export...', formData);
            
            // Make AJAX request
            this.performExport(formData)
                .then(response => {
                    console.log('[ExportHandler] Export completed', response);
                    this.handleExportSuccess(response);
                })
                .catch(error => {
                    console.error('[ExportHandler] Export failed', error);
                    this.handleExportError(error);
                })
                .finally(() => {
                    $submitBtn.prop('disabled', false).text('Export Database');
                });
            
            return false;
        },
        
        /**
         * Collect form data
         */
        collectFormData($form) {
            const data = {
                action: 'sray_wpc_export_database',
                nonce: srayWpcDbSync.nonce,
                tables: [],
                exclude_tables: [],
                options: {}
            };
            
            // Collect selected tables
            $('input[name="tables[]"]:checked').each(function() {
                data.tables.push($(this).val());
            });
            
            // Collect options
            data.options = {
                compress: $('input[name="compress"]').prop('checked'),
                exclude_spam: $('input[name="exclude_spam"]').prop('checked'),
                exclude_transients: $('input[name="exclude_transients"]').prop('checked'),
                exclude_cache: $('input[name="exclude_cache"]').prop('checked'),
            };
            
            // Search & Replace
            const searchFor = $('input[name="search_for"]').val();
            const replaceWith = $('input[name="replace_with"]').val();
            
            if (searchFor && replaceWith) {
                data.options.search_replace = {};
                data.options.search_replace[searchFor] = replaceWith;
            }
            
            return data;
        },
        
        /**
         * Perform export via AJAX
         */
        performExport(data) {
            return new Promise((resolve, reject) => {
                $.ajax({
                    url: srayWpcDbSync.ajaxUrl,
                    type: 'POST',
                    data: data,
                    dataType: 'json',
                    timeout: 300000, // 5 minutes timeout
                    success: function(response) {
                        if (response.success) {
                            resolve(response.data);
                        } else {
                            reject(new Error(response.data || 'Export failed'));
                        }
                    },
                    error: function(xhr, status, error) {
                        reject(new Error(error || status || 'Unknown error'));
                    }
                });
            });
        },
        
        /**
         * Handle export success
         */
        handleExportSuccess(data) {
            // Show success message
            const message = `
                <div class="notice notice-success is-dismissible">
                    <p><strong>Database exported successfully!</strong></p>
                    <ul>
                        <li>File: ${data.file_name || 'database-export.sql'}</li>
                        <li>Size: ${data.file_size || 'Unknown'}</li>
                        <li>Tables: ${data.tables_exported || 0}</li>
                        <li>Compressed: ${data.compressed ? 'Yes' : 'No'}</li>
                    </ul>
                    ${data.file_url ? `<p><a href="${data.file_url}" class="button button-primary" download>Download Export</a></p>` : ''}
                </div>
            `;
            
            $('.sray-wpc-header').after(message);
            
            // Scroll to message
            $('html, body').animate({
                scrollTop: $('.notice-success').offset().top - 100
            }, 500);
            
            // Auto-dismiss after 10 seconds
            setTimeout(() => {
                $('.notice-success').fadeOut();
            }, 10000);
        },
        
        /**
         * Handle export error
         */
        handleExportError(error) {
            const message = `
                <div class="notice notice-error is-dismissible">
                    <p><strong>Export failed!</strong></p>
                    <p>${error.message || 'Unknown error occurred'}</p>
                </div>
            `;
            
            $('.sray-wpc-header').after(message);
            
            // Scroll to message
            $('html, body').animate({
                scrollTop: $('.notice-error').offset().top - 100
            }, 500);
        },
        
        /**
         * Estimate export size
         */
        estimateSize() {
            const selectedTables = $('input[name="tables[]"]:checked');
            
            if (selectedTables.length === 0) {
                alert('Please select at least one table to estimate size.');
                return;
            }
            
            // Show loading
            const $btn = $('.sray-wpc-export-form button[onclick*="estimateExportSize"]');
            $btn.prop('disabled', true).text('Calculating...');
            
            // Collect tables
            const tables = [];
            selectedTables.each(function() {
                tables.push($(this).val());
            });
            
            // Make AJAX request
            $.ajax({
                url: srayWpcDbSync.ajaxUrl,
                type: 'POST',
                data: {
                    action: 'sray_wpc_estimate_export_size',
                    nonce: srayWpcDbSync.nonce,
                    tables: tables
                },
                dataType: 'json',
                success: (response) => {
                    if (response.success) {
                        this.showSizeEstimate(response.data);
                    } else {
                        alert('Failed to estimate size: ' + (response.data || 'Unknown error'));
                    }
                },
                error: (xhr, status, error) => {
                    alert('Failed to estimate size: ' + error);
                },
                complete: () => {
                    $btn.prop('disabled', false).text('Estimate Size');
                }
            });
        },
        
        /**
         * Show size estimate
         */
        showSizeEstimate(data) {
            const message = `
                <div class="sray-wpc-alert info" style="margin: 20px 0;">
                    <strong>Estimated Export Size:</strong>
                    <ul style="margin: 10px 0 0 20px;">
                        <li>Uncompressed: ${data.uncompressed_size || 'Unknown'}</li>
                        <li>Compressed (estimate): ${data.compressed_size || 'Unknown'}</li>
                        <li>Total rows: ${data.total_rows || 0}</li>
                        <li>Estimated time: ${data.estimated_time || 'Unknown'}</li>
                    </ul>
                </div>
            `;
            
            // Remove previous estimate
            $('.sray-wpc-export-form .sray-wpc-alert.info').remove();
            
            // Add new estimate
            $('.sray-wpc-export-form .sray-wpc-table').after(message);
        }
    };
    
    // Initialize on document ready
    $(document).ready(function() {
        // Only initialize on Database Sync page
        if ($('.sray-wpc-export-form').length > 0) {
            ExportHandler.init();
        }
    });
    
})(jQuery);
