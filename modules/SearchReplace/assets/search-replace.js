/**
 * Search & Replace Module JavaScript
 * 
 * @package SrayWpCloner
 * @subpackage SearchReplace
 */

(function($) {
    'use strict';

    // Variables globales
    let currentMode = 'database';
    let isProcessing = false;
    let previewData = null;

    /**
     * Inicialización
     */
    $(document).ready(function() {
        initializeSearchReplace();
        initializeModeSelector();
        initializeTableSelection();
        initializePreview();
        initializeTemplates();
        initializeHistory();
        initializeSettings();
        initializeQuickActions();
        initializeValidation();
    });

    /**
     * Inicializar módulo principal
     */
    function initializeSearchReplace() {
        // Manejar envío del formulario principal
        $('#search-replace-form').on('submit', function(e) {
            e.preventDefault();
            
            if (isProcessing) {
                return;
            }
            
            const dryRun = $('#dry-run').val() === '1';
            
            if (!dryRun && !confirm(sraySearchReplace.strings.confirm_replace)) {
                return;
            }
            
            executeSearchReplace(!dryRun);
        });

        // Botón de preview
        $('#preview-btn').on('click', function() {
            $('#dry-run').val('1');
            executeSearchReplace(false);
        });

        // Botón de replace
        $('#replace-btn').on('click', function() {
            $('#dry-run').val('0');
            $('#search-replace-form').submit();
        });

        // Usar búsqueda reciente
        $('.use-recent').on('click', function(e) {
            e.preventDefault();
            $('#search-text').val($(this).data('search'));
            $('#replace-text').val($(this).data('replace'));
        });

        // Validación de regex
        $('#use-regex').on('change', function() {
            if ($(this).is(':checked')) {
                validateRegex();
            }
        });

        $('#search-text').on('input', debounce(function() {
            if ($('#use-regex').is(':checked')) {
                validateRegex();
            }
        }, 500));
    }

    /**
     * Inicializar selector de modo
     */
    function initializeModeSelector() {
        $('input[name="mode"]').on('change', function() {
            currentMode = $(this).val();
            
            if (currentMode === 'database') {
                $('#database-options').show();
                $('#file-options').hide();
            } else {
                $('#database-options').hide();
                $('#file-options').show();
            }
            
            // Reset preview
            $('#preview-results').hide();
            $('#replace-btn').prop('disabled', true);
        });
    }

    /**
     * Inicializar selección de tablas
     */
    function initializeTableSelection() {
        // Seleccionar todas
        $('#select-all-tables').on('click', function() {
            $('.tables-grid input[type="checkbox"]').prop('checked', true);
        });

        // Seleccionar WordPress
        $('#select-wp-tables').on('click', function() {
            $('.tables-grid input[type="checkbox"]').prop('checked', false);
            $('.tables-grid .table-option').each(function() {
                if ($(this).hasClass('core-table')) {
                    $(this).find('input[type="checkbox"]').prop('checked', true);
                }
            });
        });

        // Deseleccionar todas
        $('#deselect-all-tables').on('click', function() {
            $('.tables-grid input[type="checkbox"]').prop('checked', false);
        });

        // Click en tabla para obtener columnas
        $('.table-option').on('dblclick', function() {
            const tableName = $(this).find('input').val();
            loadTableColumns(tableName);
        });
    }

    /**
     * Inicializar preview
     */
    function initializePreview() {
        // Modal de detalles
        $('.sray-modal-close').on('click', function() {
            $(this).closest('.sray-modal').hide();
        });

        $(window).on('click', function(e) {
            if ($(e.target).hasClass('sray-modal')) {
                $('.sray-modal').hide();
            }
        });
    }

    /**
     * Ejecutar búsqueda y reemplazo
     */
    function executeSearchReplace(execute) {
        if (!validateForm()) {
            return;
        }

        const formData = new FormData($('#search-replace-form')[0]);
        formData.append('nonce', sraySearchReplace.nonce);
        
        if (execute) {
            formData.set('dry_run', '0');
            formData.append('action', 'sray_wpc_execute_replace');
        } else {
            formData.set('dry_run', '1');
            formData.append('action', 'sray_wpc_search_preview');
        }

        isProcessing = true;
        showLoading(execute ? sraySearchReplace.strings.replacing : sraySearchReplace.strings.generating_preview);

        $.ajax({
            url: sraySearchReplace.ajaxUrl,
            type: 'POST',
            data: formData,
            processData: false,
            contentType: false,
            success: function(response) {
                if (response.success) {
                    if (execute) {
                        handleReplaceSuccess(response.data);
                    } else {
                        handlePreviewSuccess(response.data);
                    }
                } else {
                    showNotification('error', response.data.message || sraySearchReplace.strings.error);
                }
            },
            error: function(xhr, status, error) {
                console.error('Ajax error:', error);
                showNotification('error', sraySearchReplace.strings.error);
            },
            complete: function() {
                isProcessing = false;
                hideLoading();
            }
        });
    }

    /**
     * Manejar éxito del preview
     */
    function handlePreviewSuccess(data) {
        previewData = data;
        
        const $previewResults = $('#preview-results');
        const $previewContent = $previewResults.find('.preview-content');
        
        // Limpiar contenido anterior
        $previewContent.empty();
        
        // Resumen
        const summary = data.preview.summary;
        let summaryHtml = `
            <div class="preview-summary">
                <h4>Preview Summary</h4>
                <div class="preview-stats">
                    <div class="preview-stat">
                        <span class="preview-stat-value">${summary.total_matches}</span>
                        <span class="preview-stat-label">Matches Found</span>
                    </div>
                    <div class="preview-stat">
                        <span class="preview-stat-value">${summary.tables_affected || summary.files_affected}</span>
                        <span class="preview-stat-label">${currentMode === 'database' ? 'Tables' : 'Files'} Affected</span>
                    </div>
                </div>
            </div>
        `;
        
        // Advertencias
        if (data.preview.warnings && data.preview.warnings.length > 0) {
            summaryHtml += '<div class="preview-warnings">';
            summaryHtml += '<h4>Warnings</h4>';
            summaryHtml += '<ul>';
            data.preview.warnings.forEach(function(warning) {
                summaryHtml += `<li class="warning-${warning.type}">${warning.message}</li>`;
            });
            summaryHtml += '</ul>';
            summaryHtml += '</div>';
        }
        
        // Ejemplos
        if (data.preview.examples && data.preview.examples.length > 0) {
            summaryHtml += '<div class="preview-examples">';
            summaryHtml += '<h4>Examples (showing first ' + data.preview.examples.length + ' matches)</h4>';
            
            data.preview.examples.forEach(function(example, index) {
                let location = '';
                if (currentMode === 'database') {
                    location = `Table: ${example.table}, Column: ${example.column}`;
                } else {
                    location = `File: ${example.file}, Line: ${example.line_number}`;
                }
                
                summaryHtml += `
                    <div class="preview-example">
                        <h5>${location}</h5>
                        <div class="preview-before">
                            <strong>Before:</strong><br>
                            ${example.original}
                        </div>
                        <div class="preview-after">
                            <strong>After:</strong><br>
                            ${example.replaced}
                        </div>
                    </div>
                `;
            });
            
            summaryHtml += '</div>';
        }
        
        $previewContent.html(summaryHtml);
        $previewResults.slideDown();
        
        // Habilitar botón de replace si hay coincidencias
        if (summary.total_matches > 0) {
            $('#replace-btn').prop('disabled', false);
        }
    }

    /**
     * Manejar éxito del reemplazo
     */
    function handleReplaceSuccess(data) {
        showNotification('success', data.message);
        
        // Mostrar resultados
        let resultsHtml = `
            <div class="replace-results">
                <h3>Operation Completed</h3>
                <p><strong>Total Replacements:</strong> ${data.stats.total_replacements}</p>
                <p><strong>Duration:</strong> ${data.duration} seconds</p>
        `;
        
        if (data.stats.backup_created) {
            resultsHtml += '<p class="success">✓ Backup created successfully</p>';
        }
        
        resultsHtml += '</div>';
        
        $('#preview-results .preview-content').html(resultsHtml);
        $('#preview-results').show();
        
        // Reset formulario
        $('#search-text').val('');
        $('#replace-text').val('');
        $('#replace-btn').prop('disabled', true);
        
        // Recargar historial si estamos en esa pestaña
        if ($('.nav-tab-active').attr('href').includes('history')) {
            location.reload();
        }
    }

    /**
     * Inicializar templates
     */
    function initializeTemplates() {
        // Usar template
        $('.use-template').on('click', function() {
            const templateId = $(this).data('template-id');
            loadTemplate(templateId);
        });

        // Quick templates
        $('.template-btn').on('click', function() {
            $('#search-text').val($(this).data('search'));
            $('#replace-text').val($(this).data('replace'));
        });

        // Crear template
        $('#create-template-form').on('submit', function(e) {
            e.preventDefault();
            saveTemplate();
        });

        // Editar template
        $('.edit-template').on('click', function() {
            const templateId = $(this).data('template-id');
            editTemplate(templateId);
        });

        // Eliminar template
        $('.delete-template').on('click', function() {
            const templateId = $(this).data('template-id');
            if (confirm('Are you sure you want to delete this template?')) {
                deleteTemplate(templateId);
            }
        });
    }

    /**
     * Cargar template
     */
    function loadTemplate(templateId) {
        $.ajax({
            url: sraySearchReplace.ajaxUrl,
            type: 'POST',
            data: {
                action: 'sray_wpc_load_template',
                template_id: templateId,
                nonce: sraySearchReplace.nonce
            },
            success: function(response) {
                if (response.success) {
                    const template = response.data;
                    
                    // Mostrar modal para ingresar variables si es necesario
                    if (template.variables && template.variables.length > 0) {
                        showVariablesModal(template);
                    } else {
                        applyTemplate(template);
                    }
                }
            }
        });
    }

    /**
     * Aplicar template
     */
    function applyTemplate(template) {
        $('#search-text').val(template.search_pattern);
        $('#replace-text').val(template.replace_pattern);
        
        // Aplicar opciones
        if (template.options) {
            if (template.options.use_regex) {
                $('#use-regex').prop('checked', true);
            }
            if (template.options.case_sensitive) {
                $('#case-sensitive').prop('checked', true);
            }
            if (template.options.exact_match) {
                $('#exact-match').prop('checked', true);
            }
        }
        
        // Cambiar a la pestaña de búsqueda
        window.location.href = '?page=sray-wp-cloner-search-replace&tab=search';
    }

    /**
     * Guardar template
     */
    function saveTemplate() {
        const formData = {
            action: 'sray_wpc_save_template',
            nonce: sraySearchReplace.nonce,
            name: $('#template-name').val(),
            description: $('#template-description').val(),
            search: $('#template-search').val(),
            replace: $('#template-replace').val(),
            category: $('#template-category').val(),
            options: JSON.stringify({
                use_regex: $('#template-use-regex').is(':checked'),
                case_sensitive: $('#template-case-sensitive').is(':checked')
            })
        };

        $.ajax({
            url: sraySearchReplace.ajaxUrl,
            type: 'POST',
            data: formData,
            success: function(response) {
                if (response.success) {
                    showNotification('success', sraySearchReplace.strings.saved);
                    $('#create-template-form')[0].reset();
                    location.reload();
                } else {
                    showNotification('error', response.data.message);
                }
            }
        });
    }

    /**
     * Inicializar historial
     */
    function initializeHistory() {
        // Ver detalles
        $('.view-details').on('click', function() {
            const historyId = $(this).data('history-id');
            viewHistoryDetails(historyId);
        });

        // Rollback
        $('.rollback-operation').on('click', function() {
            const historyId = $(this).data('history-id');
            if (confirm(sraySearchReplace.strings.confirm_rollback)) {
                performRollback(historyId);
            }
        });

        // Exportar historial
        $('#export-history').on('click', function() {
            window.location.href = sraySearchReplace.ajaxUrl + 
                '?action=sray_wpc_export_history&nonce=' + sraySearchReplace.nonce;
        });
    }

    /**
     * Realizar rollback
     */
    function performRollback(historyId) {
        showLoading('Performing rollback...');

        $.ajax({
            url: sraySearchReplace.ajaxUrl,
            type: 'POST',
            data: {
                action: 'sray_wpc_rollback_replace',
                history_id: historyId,
                nonce: sraySearchReplace.nonce
            },
            success: function(response) {
                if (response.success) {
                    showNotification('success', response.data.message);
                    location.reload();
                } else {
                    showNotification('error', response.data.message);
                }
            },
            error: function() {
                showNotification('error', 'Rollback failed');
            },
            complete: function() {
                hideLoading();
            }
        });
    }

    /**
     * Inicializar configuración
     */
    function initializeSettings() {
        // Toggle email field
        $('#email_notifications').on('change', function() {
            if ($(this).is(':checked')) {
                $('#notification_email_field').show();
            } else {
                $('#notification_email_field').hide();
            }
        });

        // Guardar configuración
        $('#settings-form').on('submit', function(e) {
            e.preventDefault();
            
            const formData = $(this).serialize();
            
            $.ajax({
                url: sraySearchReplace.ajaxUrl,
                type: 'POST',
                data: formData + '&action=sray_wpc_save_settings',
                success: function(response) {
                    if (response.success) {
                        showNotification('success', 'Settings saved successfully');
                    } else {
                        showNotification('error', 'Failed to save settings');
                    }
                }
            });
        });
    }

    /**
     * Inicializar acciones rápidas
     */
    function initializeQuickActions() {
        // Atajos de teclado
        $(document).on('keydown', function(e) {
            // Ctrl + P = Preview
            if (e.ctrlKey && e.keyCode === 80) {
                e.preventDefault();
                $('#preview-btn').click();
            }
            
            // Ctrl + Enter = Execute
            if (e.ctrlKey && e.keyCode === 13) {
                e.preventDefault();
                if (!$('#replace-btn').prop('disabled')) {
                    $('#replace-btn').click();
                }
            }
            
            // Esc = Cerrar modal
            if (e.keyCode === 27) {
                $('.sray-modal').hide();
            }
        });
    }

    /**
     * Validar formulario
     */
    function validateForm() {
        const searchText = $('#search-text').val().trim();
        
        if (!searchText) {
            showNotification('error', 'Please enter search text');
            $('#search-text').focus();
            return false;
        }
        
        if (currentMode === 'database') {
            const checkedTables = $('.tables-grid input[type="checkbox"]:checked');
            if (checkedTables.length === 0) {
                showNotification('error', 'Please select at least one table');
                return false;
            }
        } else {
            const checkedPaths = $('.path-selection input[type="checkbox"]:checked');
            if (checkedPaths.length === 0) {
                showNotification('error', 'Please select at least one path');
                return false;
            }
            
            const checkedTypes = $('.file-type-selection input[type="checkbox"]:checked');
            if (checkedTypes.length === 0) {
                showNotification('error', 'Please select at least one file type');
                return false;
            }
        }
        
        return true;
    }

    /**
     * Inicializar validación
     */
    function initializeValidation() {
        // Validación en tiempo real
        $('#search-text, #replace-text').on('input', function() {
            if ($('#use-regex').is(':checked')) {
                validateRegex();
            }
        });
        
        // Deshabilitar opciones incompatibles
        $('#exact-match').on('change', function() {
            if ($(this).is(':checked')) {
                $('#use-regex').prop('checked', false).prop('disabled', true);
                $('#case-sensitive').prop('disabled', true);
            } else {
                $('#use-regex').prop('disabled', false);
                $('#case-sensitive').prop('disabled', false);
            }
        });
        
        $('#use-regex').on('change', function() {
            if ($(this).is(':checked')) {
                $('#exact-match').prop('checked', false).prop('disabled', true);
            } else {
                $('#exact-match').prop('disabled', false);
            }
        });
    }

    /**
     * Validar expresión regular
     */
    function validateRegex() {
        const pattern = $('#search-text').val();
        
        if (!pattern) {
            return;
        }
        
        $.ajax({
            url: sraySearchReplace.ajaxUrl,
            type: 'POST',
            data: {
                action: 'sray_wpc_validate_regex',
                pattern: pattern,
                nonce: sraySearchReplace.nonce
            },
            success: function(response) {
                if (response.success) {
                    $('#search-text').removeClass('error').addClass('valid');
                } else {
                    $('#search-text').removeClass('valid').addClass('error');
                    showNotification('warning', sraySearchReplace.strings.invalid_regex + ': ' + response.data.error);
                }
            }
        });
    }

    /**
     * Cargar columnas de tabla
     */
    function loadTableColumns(tableName) {
        $.ajax({
            url: sraySearchReplace.ajaxUrl,
            type: 'POST',
            data: {
                action: 'sray_wpc_get_columns',
                table: tableName,
                nonce: sraySearchReplace.nonce
            },
            success: function(response) {
                if (response.success) {
                    showColumnsModal(tableName, response.data);
                }
            }
        });
    }

    /**
     * Mostrar modal de columnas
     */
    function showColumnsModal(tableName, columns) {
        let columnsHtml = '<h3>Columns in ' + tableName + '</h3>';
        columnsHtml += '<div class="columns-list">';
        
        columns.forEach(function(column) {
            columnsHtml += `
                <label>
                    <input type="checkbox" name="columns[]" value="${column}" checked>
                    ${column}
                </label><br>
            `;
        });
        
        columnsHtml += '</div>';
        
        $('#details-modal .modal-body').html(columnsHtml);
        $('#details-modal').show();
    }

    /**
     * Mostrar loading
     */
    function showLoading(message) {
        const $loading = $('<div class="sray-notification">')
            .html('<span class="sray-spinner"></span> ' + (message || 'Processing...'))
            .appendTo('body');
        
        setTimeout(function() {
            $loading.addClass('show');
        }, 10);
    }

    /**
     * Ocultar loading
     */
    function hideLoading() {
        $('.sray-notification:has(.sray-spinner)').fadeOut(function() {
            $(this).remove();
        });
    }

    /**
     * Mostrar notificación
     */
    function showNotification(type, message) {
        const $notification = $('<div class="sray-notification ' + type + '">')
            .html(`
                <div class="sray-notification-title">${type.charAt(0).toUpperCase() + type.slice(1)}</div>
                <div class="sray-notification-message">${message}</div>
            `)
            .appendTo('body');
        
        setTimeout(function() {
            $notification.addClass('show');
        }, 10);
        
        setTimeout(function() {
            $notification.fadeOut(function() {
                $(this).remove();
            });
        }, 5000);
    }

    /**
     * Debounce function
     */
    function debounce(func, wait) {
        let timeout;
        return function executedFunction() {
            const later = () => {
                clearTimeout(timeout);
                func.apply(this, arguments);
            };
            clearTimeout(timeout);
            timeout = setTimeout(later, wait);
        };
    }

    /**
     * Formatear bytes
     */
    function formatBytes(bytes) {
        if (bytes === 0) return '0 Bytes';
        const k = 1024;
        const sizes = ['Bytes', 'KB', 'MB', 'GB'];
        const i = Math.floor(Math.log(bytes) / Math.log(k));
        return parseFloat((bytes / Math.pow(k, i)).toFixed(2)) + ' ' + sizes[i];
    }

    /**
     * Escape HTML
     */
    function escapeHtml(text) {
        const map = {
            '&': '&amp;',
            '<': '&lt;',
            '>': '&gt;',
            '"': '&quot;',
            "'": '&#039;'
        };
        return text.replace(/[&<>"']/g, m => map[m]);
    }

})(jQuery);
