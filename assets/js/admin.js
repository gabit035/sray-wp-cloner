/**
 * SRAY WP Cloner - Admin JavaScript
 * Funcionalidad JavaScript para la interfaz de administración
 */

(function($) {
    'use strict';
    
    /**
     * Objeto principal del plugin
     */
    window.SrayWpCloner = {
        
        /**
         * Configuración de importación
         */
        importConfig: {
            maxFileSize: 100 * 1024 * 1024, // 100MB
            allowedExtensions: ['sql', 'gz'],
        },
        
        /**
         * Inicializar el plugin
         */
        init: function() {
            this.bindEvents();
            this.initTabs();
            this.initTableSelection();
            this.initProgressBars();
            this.initImportForm();
        },
        
        /**
         * Vincular eventos
         */
        bindEvents: function() {
            // Botón de sincronización
            $(document).on('click', '.sray-wpc-sync-btn', this.handleSync.bind(this));
            
            // Formularios AJAX
            $(document).on('submit', '.sray-wpc-ajax-form', this.handleAjaxForm.bind(this));
            
            // Selección de tablas
            $(document).on('change', '#select-all-tables', this.toggleAllTables.bind(this));
            
            // Confirmación de acciones peligrosas
            $(document).on('click', '.sray-wpc-confirm', this.confirmAction.bind(this));
        },
        
        /**
         * Inicializar sistema de tabs
         */
        initTabs: function() {
            $('.sray-wpc-tabs a').on('click', function(e) {
                e.preventDefault();
                
                var $this = $(this);
                var target = $this.attr('href');
                
                // Actualizar tabs activos
                $('.sray-wpc-tabs a').removeClass('active');
                $this.addClass('active');
                
                // Mostrar/ocultar contenido
                $('.sray-wpc-tab-content').hide();
                $(target).show();
                
                // Guardar en localStorage
                localStorage.setItem('sray_wpc_active_tab', target);
            });
            
            // Restaurar tab activo
            var activeTab = localStorage.getItem('sray_wpc_active_tab');
            if (activeTab) {
                $('.sray-wpc-tabs a[href="' + activeTab + '"]').click();
            }
        },
        
        /**
         * Inicializar selección de tablas
         */
        initTableSelection: function() {
            // Contar tablas seleccionadas
            this.updateTableCount();
            
            $('.sray-wpc-table input[type="checkbox"]').on('change', function() {
                SrayWpCloner.updateTableCount();
            });
        },
        
        /**
         * Actualizar contador de tablas
         */
        updateTableCount: function() {
            var total = $('.sray-wpc-table tbody input[type="checkbox"]').length;
            var selected = $('.sray-wpc-table tbody input[type="checkbox"]:checked').length;
            
            $('.sray-wpc-table-count').text(selected + ' of ' + total + ' tables selected');
        },
        
        /**
         * Toggle todas las tablas
         */
        toggleAllTables: function(e) {
            var isChecked = $(e.target).is(':checked');
            $('.sray-wpc-table tbody input[type="checkbox"]').prop('checked', isChecked);
            this.updateTableCount();
        },
        
        /**
         * Manejar sincronización
         */
        handleSync: function(e) {
            e.preventDefault();
            
            var $button = $(e.target);
            var action = $button.data('action');
            var module = $button.data('module');
            
            // Confirmación
            if (!confirm(srayWpc.strings.confirmSync)) {
                return;
            }
            
            // Deshabilitar botón y mostrar spinner
            $button.prop('disabled', true)
                   .html('<span class="sray-wpc-spinner"></span> ' + srayWpc.strings.syncInProgress);
            
            // Preparar datos
            var data = {
                action: 'sray_wpc_sync',
                module: module,
                sync_action: action,
                nonce: srayWpc.nonce
            };
            
            // Si es exportación de DB, obtener tablas seleccionadas
            if (module === 'database' && action === 'export') {
                var selectedTables = [];
                $('.sray-wpc-table tbody input[type="checkbox"]:checked').each(function() {
                    selectedTables.push($(this).val());
                });
                data.tables = selectedTables;
            }
            
            // Realizar petición AJAX
            $.ajax({
                url: srayWpc.ajaxUrl,
                type: 'POST',
                data: data,
                dataType: 'json',
                success: function(response) {
                    if (response.success) {
                        SrayWpCloner.showNotification('success', srayWpc.strings.syncComplete);
                        
                        // Si hay URL de descarga, iniciarla
                        if (response.data.download_url) {
                            window.location.href = response.data.download_url;
                        }
                        
                        // Actualizar UI si es necesario
                        if (response.data.refresh) {
                            setTimeout(function() {
                                location.reload();
                            }, 2000);
                        }
                    } else {
                        SrayWpCloner.showNotification('error', response.data.message || srayWpc.strings.syncError);
                    }
                },
                error: function(xhr, status, error) {
                    console.error('Sync error:', error);
                    SrayWpCloner.showNotification('error', srayWpc.strings.syncError);
                },
                complete: function() {
                    // Restaurar botón
                    $button.prop('disabled', false)
                           .html($button.data('original-text') || 'Sync');
                }
            });
        },
        
        /**
         * Manejar formularios AJAX
         */
        handleAjaxForm: function(e) {
            e.preventDefault();
            
            var $form = $(e.target);
            var $submit = $form.find('[type="submit"]');
            var originalText = $submit.text();
            
            // Validar formulario
            if (!this.validateForm($form)) {
                return;
            }
            
            // Deshabilitar submit y mostrar spinner
            $submit.prop('disabled', true)
                   .html('<span class="sray-wpc-spinner"></span> Processing...');
            
            // Preparar datos
            var formData = new FormData($form[0]);
            formData.append('nonce', srayWpc.nonce);
            
            // Enviar petición
            $.ajax({
                url: $form.attr('action') || srayWpc.ajaxUrl,
                type: $form.attr('method') || 'POST',
                data: formData,
                processData: false,
                contentType: false,
                dataType: 'json',
                success: function(response) {
                    if (response.success) {
                        SrayWpCloner.showNotification('success', response.data.message || 'Operation completed successfully');
                        
                        // Limpiar formulario si se indica
                        if (response.data.reset_form) {
                            $form[0].reset();
                        }
                    } else {
                        SrayWpCloner.showNotification('error', response.data.message || 'An error occurred');
                    }
                },
                error: function(xhr, status, error) {
                    console.error('Form submission error:', error);
                    SrayWpCloner.showNotification('error', 'An error occurred while processing your request');
                },
                complete: function() {
                    // Restaurar botón
                    $submit.prop('disabled', false).text(originalText);
                }
            });
        },
        
        /**
         * Validar formulario
         */
        validateForm: function($form) {
            var isValid = true;
            
            // Validar campos requeridos
            $form.find('[required]').each(function() {
                var $field = $(this);
                
                if (!$field.val()) {
                    $field.addClass('error');
                    isValid = false;
                } else {
                    $field.removeClass('error');
                }
            });
            
            if (!isValid) {
                this.showNotification('warning', 'Please fill in all required fields');
            }
            
            return isValid;
        },
        
        /**
         * Confirmar acción peligrosa
         */
        confirmAction: function(e) {
            var message = $(e.target).data('confirm') || 'Are you sure you want to perform this action?';
            
            if (!confirm(message)) {
                e.preventDefault();
                e.stopImmediatePropagation();
                return false;
            }
        },
        
        /**
         * Inicializar barras de progreso
         */
        initProgressBars: function() {
            // Simular progreso para demos
            $('.sray-wpc-progress').each(function() {
                var $progress = $(this);
                var $bar = $progress.find('.sray-wpc-progress-bar');
                var target = $bar.data('target') || 0;
                
                // Animar hasta el valor objetivo
                setTimeout(function() {
                    $bar.css('width', target + '%').text(target + '%');
                }, 100);
            });
        },
        
        /**
         * Mostrar notificación
         */
        showNotification: function(type, message) {
            // Eliminar notificaciones existentes
            $('.sray-wpc-notification').remove();
            
            // Crear nueva notificación
            var $notification = $('<div>')
                .addClass('sray-wpc-alert sray-wpc-notification ' + type)
                .html(message)
                .hide();
            
            // Agregar al DOM
            $('.sray-wpc-admin-wrap').prepend($notification);
            
            // Mostrar con animación
            $notification.slideDown(300);
            
            // Auto-ocultar después de 5 segundos
            setTimeout(function() {
                $notification.slideUp(300, function() {
                    $(this).remove();
                });
            }, 5000);
            
            // Scroll al top
            $('html, body').animate({
                scrollTop: $('.sray-wpc-admin-wrap').offset().top - 50
            }, 300);
        },
        
        /**
         * Utilidad para hacer peticiones a la API REST
         */
        apiRequest: function(endpoint, method, data) {
            return $.ajax({
                url: srayWpc.apiUrl + endpoint,
                type: method || 'GET',
                data: JSON.stringify(data),
                contentType: 'application/json',
                headers: {
                    'X-WP-Nonce': srayWpc.nonce
                }
            });
        },
        
        /**
         * Monitor de progreso para operaciones largas
         */
        progressMonitor: function(taskId, callback) {
            var self = this;
            var interval = setInterval(function() {
                self.apiRequest('/task/status/' + taskId, 'GET')
                    .done(function(response) {
                        if (callback) {
                            callback(response.data);
                        }
                        
                        if (response.data.status === 'completed' || response.data.status === 'failed') {
                            clearInterval(interval);
                        }
                    })
                    .fail(function() {
                        clearInterval(interval);
                    });
            }, 2000); // Verificar cada 2 segundos
            
            return interval;
        },
        
        /**
         * Inicializar formulario de importación
         */
        initImportForm: function() {
            var self = this;
            
            // Manejo del input de archivo
            $('#import-file-input').on('change', function(e) {
                self.handleFileSelection(e);
            });
            
            // Toggle campos de URL
            $('#update-urls-checkbox').on('change', function() {
                $('#url-fields').toggle($(this).is(':checked'));
            });
            
            // Validación del formulario de importación
            $('.sray-wpc-import-form').on('submit', function(e) {
                return self.validateImportForm(e);
            });
            
            // Drag and drop para archivos
            self.initDragAndDrop();
        },
        
        /**
         * Manejar selección de archivo
         */
        handleFileSelection: function(e) {
            var file = e.target.files[0];
            
            if (!file) {
                $('#file-info').hide();
                return;
            }
            
            // Validar extensión
            var extension = file.name.split('.').pop().toLowerCase();
            if (extension === 'sql' || file.name.endsWith('.sql.gz')) {
                // OK
            } else {
                this.showNotification('error', 'Invalid file type. Please select a .sql or .sql.gz file');
                e.target.value = '';
                return;
            }
            
            // Validar tamaño
            if (file.size > this.importConfig.maxFileSize) {
                this.showNotification('error', 'File too large. Maximum size is 100MB');
                e.target.value = '';
                return;
            }
            
            // Mostrar info del archivo
            $('#file-name').text(file.name);
            $('#file-size').text(this.formatFileSize(file.size));
            $('#file-info').fadeIn();
        },
        
        /**
         * Formatear tamaño de archivo
         */
        formatFileSize: function(bytes) {
            if (bytes === 0) return '0 Bytes';
            
            var k = 1024;
            var sizes = ['Bytes', 'KB', 'MB', 'GB'];
            var i = Math.floor(Math.log(bytes) / Math.log(k));
            
            return parseFloat((bytes / Math.pow(k, i)).toFixed(2)) + ' ' + sizes[i];
        },
        
        /**
         * Validar formulario de importación
         */
        validateImportForm: function(e) {
            var fileInput = $('#import-file-input')[0];
            
            if (!fileInput.files[0]) {
                this.showNotification('warning', 'Please select a file to import');
                e.preventDefault();
                return false;
            }
            
            // Si está marcado actualizar URLs, verificar que haya una URL antigua
            if ($('#update-urls-checkbox').is(':checked')) {
                var oldUrl = $('#old-url-input').val().trim();
                if (!oldUrl) {
                    var proceed = confirm('No old URL specified. Continue without URL replacement?');
                    if (!proceed) {
                        e.preventDefault();
                        return false;
                    }
                }
            }
            
            // Mostrar indicador de progreso
            this.showImportProgress();
            
            return true;
        },
        
        /**
         * Inicializar drag and drop
         */
        initDragAndDrop: function() {
            var self = this;
            var dropZone = $('.sray-wpc-import-form');
            
            if (dropZone.length === 0) return;
            
            // Prevenir comportamiento por defecto
            $(document).on('dragover', function(e) {
                e.preventDefault();
            });
            
            $(document).on('drop', function(e) {
                e.preventDefault();
            });
            
            // Eventos de drag
            dropZone.on('dragover', function(e) {
                e.preventDefault();
                e.stopPropagation();
                $(this).addClass('drag-over');
            });
            
            dropZone.on('dragleave', function(e) {
                e.preventDefault();
                e.stopPropagation();
                $(this).removeClass('drag-over');
            });
            
            dropZone.on('drop', function(e) {
                e.preventDefault();
                e.stopPropagation();
                $(this).removeClass('drag-over');
                
                var files = e.originalEvent.dataTransfer.files;
                if (files.length > 0) {
                    // Asignar el archivo al input
                    var fileInput = $('#import-file-input')[0];
                    fileInput.files = files;
                    
                    // Trigger change event
                    $(fileInput).trigger('change');
                }
            });
        },
        
        /**
         * Mostrar progreso de importación
         */
        showImportProgress: function() {
            // Crear overlay de progreso
            var progressHtml = '<div class="sray-wpc-import-overlay">' +
                '<div class="sray-wpc-import-progress">' +
                '<h3>Importing Database...</h3>' +
                '<div class="sray-wpc-progress">' +
                '<div class="sray-wpc-progress-bar" style="width: 0%">0%</div>' +
                '</div>' +
                '<p class="description">This may take several minutes. Please do not close this window.</p>' +
                '</div>' +
                '</div>';
            
            $('body').append(progressHtml);
            
            // Simular progreso (ya que no tenemos progreso real del servidor aún)
            var progress = 0;
            var interval = setInterval(function() {
                progress += Math.random() * 15;
                if (progress > 90) {
                    progress = 90; // No llegar al 100% hasta que termine realmente
                    clearInterval(interval);
                }
                
                $('.sray-wpc-progress-bar').css('width', progress + '%').text(Math.round(progress) + '%');
            }, 1000);
        }
    };
    
    // Inicializar cuando el DOM esté listo
    $(document).ready(function() {
        SrayWpCloner.init();
    });
    
})(jQuery);
