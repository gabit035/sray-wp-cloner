/**
 * FileSync Module JavaScript
 * 
 * Funcionalidad JavaScript para el módulo de sincronización de archivos
 */

(function($) {
    'use strict';
    
    /**
     * FileSync Manager
     */
    window.SrayFileSync = {
        
        // Estado actual
        currentScan: null,
        selectedFiles: [],
        syncTask: null,
        
        /**
         * Inicializar módulo
         */
        init: function() {
            this.bindEvents();
            this.initFileTree();
            this.initDragDrop();
            this.loadLastScan();
        },
        
        /**
         * Vincular eventos
         */
        bindEvents: function() {
            var self = this;
            
            // Tabs
            $('.sray-wpc-tabs a').on('click', function(e) {
                e.preventDefault();
                self.switchTab($(this));
            });
            
            // Scan form
            $('.sray-wpc-scan-form').on('submit', function(e) {
                e.preventDefault();
                self.performScan($(this));
            });
            
            // Export form
            $('.sray-wpc-export-form').on('submit', function(e) {
                e.preventDefault();
                self.performExport($(this));
            });
            
            // Import form
            $('.sray-wpc-import-form').on('submit', function(e) {
                e.preventDefault();
                self.performImport($(this));
            });
            
            // Sync form
            $('.sray-wpc-sync-form').on('submit', function(e) {
                e.preventDefault();
                self.performSync($(this));
            });
            
            // File selection
            $(document).on('change', '.file-tree input[type="checkbox"]', function() {
                self.updateFileSelection();
            });
            
            // Select all/none buttons
            $('.select-all-files').on('click', function() {
                $('.file-tree input[type="checkbox"]').prop('checked', true);
                self.updateFileSelection();
            });
            
            $('.select-none-files').on('click', function() {
                $('.file-tree input[type="checkbox"]').prop('checked', false);
                self.updateFileSelection();
            });
            
            // File filter
            $('#file-filter').on('keyup', function() {
                self.filterFiles($(this).val());
            });
        },
        
        /**
         * Cambiar tab
         */
        switchTab: function($link) {
            var target = $link.attr('href');
            
            // Actualizar tabs activos
            $('.sray-wpc-tabs a').removeClass('active');
            $link.addClass('active');
            
            // Mostrar contenido
            $('.sray-wpc-tab-content').hide();
            $(target).fadeIn();
        },
        
        /**
         * Realizar escaneo
         */
        performScan: function($form) {
            var self = this;
            var data = $form.serialize();
            
            // Mostrar indicador de carga
            this.showLoading('Scanning files...');
            
            $.ajax({
                url: srayFileSync.ajaxUrl,
                type: 'POST',
                data: data + '&nonce=' + srayFileSync.nonce,
                success: function(response) {
                    if (response.success) {
                        self.currentScan = response.data;
                        self.displayScanResults(response.data);
                        self.showNotification('success', srayFileSync.strings.completed);
                    } else {
                        self.showNotification('error', response.data.message || srayFileSync.strings.error);
                    }
                },
                error: function() {
                    self.showNotification('error', srayFileSync.strings.error);
                },
                complete: function() {
                    self.hideLoading();
                }
            });
        },
        
        /**
         * Mostrar resultados del escaneo
         */
        displayScanResults: function(data) {
            // Actualizar estadísticas
            this.updateStats(data.stats);
            
            // Construir árbol de archivos
            this.buildFileTree(data.paths);
            
            // Guardar en localStorage
            localStorage.setItem('sray_wpc_last_scan', JSON.stringify(data));
        },
        
        /**
         * Construir árbol de archivos
         */
        buildFileTree: function(paths) {
            var html = '<div class="file-tree-controls">';
            html += '<button type="button" class="button select-all-files">Select All</button> ';
            html += '<button type="button" class="button select-none-files">Select None</button> ';
            html += '<input type="text" id="file-filter" placeholder="Filter files..." class="regular-text">';
            html += '</div>';
            
            html += '<ul class="file-tree-root">';
            
            // Procesar cada tipo de archivo
            for (var type in paths) {
                if (paths.hasOwnProperty(type)) {
                    html += this.buildFileTreeSection(type, paths[type]);
                }
            }
            
            html += '</ul>';
            
            $('#export-file-tree').html(html);
        },
        
        /**
         * Construir sección del árbol
         */
        buildFileTreeSection: function(type, files) {
            var html = '<li class="folder-section">';
            html += '<label class="folder">';
            html += '<input type="checkbox" class="folder-checkbox" data-type="' + type + '"> ';
            html += type.charAt(0).toUpperCase() + type.slice(1);
            html += ' <span class="file-count">(' + files.length + ' files)</span>';
            html += '</label>';
            
            if (files.length > 0) {
                html += '<ul>';
                
                // Limitar a los primeros 100 archivos para rendimiento
                var displayFiles = files.slice(0, 100);
                
                for (var i = 0; i < displayFiles.length; i++) {
                    var file = displayFiles[i];
                    html += '<li class="file">';
                    html += '<label>';
                    html += '<input type="checkbox" class="file-checkbox" data-path="' + this.escapeHtml(file.path) + '"> ';
                    html += '<span class="file-name">' + this.escapeHtml(file.name || file.relative_path) + '</span>';
                    
                    if (file.size) {
                        html += '<span class="file-size">' + this.formatSize(file.size) + '</span>';
                    }
                    
                    html += '</label>';
                    html += '</li>';
                }
                
                if (files.length > 100) {
                    html += '<li class="more-files">... and ' + (files.length - 100) + ' more files</li>';
                }
                
                html += '</ul>';
            }
            
            html += '</li>';
            
            return html;
        },
        
        /**
         * Actualizar selección de archivos
         */
        updateFileSelection: function() {
            this.selectedFiles = [];
            
            var self = this;
            $('.file-checkbox:checked').each(function() {
                self.selectedFiles.push($(this).data('path'));
            });
            
            // Actualizar campo oculto
            $('#selected-files-export').val(JSON.stringify(this.selectedFiles));
            
            // Mostrar contador
            this.updateSelectionCount();
        },
        
        /**
         * Actualizar contador de selección
         */
        updateSelectionCount: function() {
            var count = this.selectedFiles.length;
            var text = count + ' file' + (count !== 1 ? 's' : '') + ' selected';
            
            if ($('.selection-count').length === 0) {
                $('.file-tree-controls').append('<span class="selection-count"></span>');
            }
            
            $('.selection-count').text(text);
        },
        
        /**
         * Filtrar archivos
         */
        filterFiles: function(query) {
            query = query.toLowerCase();
            
            if (query === '') {
                $('.file-tree li').show();
            } else {
                $('.file-tree li.file').each(function() {
                    var $li = $(this);
                    var filename = $li.find('.file-name').text().toLowerCase();
                    
                    if (filename.indexOf(query) >= 0) {
                        $li.show();
                    } else {
                        $li.hide();
                    }
                });
            }
        },
        
        /**
         * Realizar exportación
         */
        performExport: function($form) {
            var self = this;
            
            if (this.selectedFiles.length === 0) {
                this.showNotification('warning', srayFileSync.strings.noFilesSelected);
                return;
            }
            
            if (!confirm(srayFileSync.strings.confirmExport)) {
                return;
            }
            
            var data = $form.serialize();
            
            this.showProgress('Exporting files...', 0);
            
            $.ajax({
                url: srayFileSync.ajaxUrl,
                type: 'POST',
                data: data + '&nonce=' + srayFileSync.nonce,
                xhr: function() {
                    var xhr = new window.XMLHttpRequest();
                    
                    xhr.upload.addEventListener('progress', function(e) {
                        if (e.lengthComputable) {
                            var percentComplete = (e.loaded / e.total) * 100;
                            self.updateProgress(percentComplete, 'Exporting... ' + Math.round(percentComplete) + '%');
                        }
                    }, false);
                    
                    return xhr;
                },
                success: function(response) {
                    if (response.success) {
                        self.updateProgress(100, 'Export completed!');
                        self.showNotification('success', srayFileSync.strings.completed);
                        
                        // Mostrar enlace de descarga si está disponible
                        if (response.data.download_url) {
                            self.showDownloadLink(response.data);
                        }
                    } else {
                        self.showNotification('error', response.data.message || srayFileSync.strings.error);
                    }
                },
                error: function() {
                    self.showNotification('error', srayFileSync.strings.error);
                },
                complete: function() {
                    setTimeout(function() {
                        self.hideProgress();
                    }, 2000);
                }
            });
        },
        
        /**
         * Realizar importación
         */
        performImport: function($form) {
            var self = this;
            var formData = new FormData($form[0]);
            
            if (!$('#import-file-input')[0].files[0]) {
                this.showNotification('warning', 'Please select a file to import');
                return;
            }
            
            if (!confirm(srayFileSync.strings.confirmImport)) {
                return;
            }
            
            formData.append('nonce', srayFileSync.nonce);
            
            this.showProgress('Importing files...', 0);
            
            $.ajax({
                url: srayFileSync.ajaxUrl,
                type: 'POST',
                data: formData,
                processData: false,
                contentType: false,
                xhr: function() {
                    var xhr = new window.XMLHttpRequest();
                    
                    xhr.upload.addEventListener('progress', function(e) {
                        if (e.lengthComputable) {
                            var percentComplete = (e.loaded / e.total) * 100;
                            self.updateProgress(percentComplete, 'Uploading... ' + Math.round(percentComplete) + '%');
                        }
                    }, false);
                    
                    return xhr;
                },
                success: function(response) {
                    if (response.success) {
                        self.updateProgress(100, 'Import completed!');
                        self.showNotification('success', srayFileSync.strings.completed);
                        
                        // Mostrar resultados
                        if (response.data.stats) {
                            self.showImportResults(response.data.stats);
                        }
                    } else {
                        self.showNotification('error', response.data.message || srayFileSync.strings.error);
                    }
                },
                error: function() {
                    self.showNotification('error', srayFileSync.strings.error);
                },
                complete: function() {
                    setTimeout(function() {
                        self.hideProgress();
                    }, 2000);
                }
            });
        },
        
        /**
         * Realizar sincronización
         */
        performSync: function($form) {
            var self = this;
            var data = $form.serialize();
            
            this.showProgress('Initializing sync...', 0);
            
            $.ajax({
                url: srayFileSync.ajaxUrl,
                type: 'POST',
                data: data + '&nonce=' + srayFileSync.nonce,
                success: function(response) {
                    if (response.success) {
                        self.syncTask = response.data.task_id;
                        self.monitorSyncProgress();
                    } else {
                        self.showNotification('error', response.data.message || srayFileSync.strings.error);
                        self.hideProgress();
                    }
                },
                error: function() {
                    self.showNotification('error', srayFileSync.strings.error);
                    self.hideProgress();
                }
            });
        },
        
        /**
         * Monitorear progreso de sincronización
         */
        monitorSyncProgress: function() {
            var self = this;
            
            var checkProgress = function() {
                $.ajax({
                    url: srayFileSync.ajaxUrl,
                    type: 'POST',
                    data: {
                        action: 'sray_wpc_sync_status',
                        task_id: self.syncTask,
                        nonce: srayFileSync.nonce
                    },
                    success: function(response) {
                        if (response.success) {
                            var status = response.data;
                            
                            self.updateProgress(status.progress, status.message);
                            
                            if (status.status === 'completed') {
                                self.showNotification('success', 'Sync completed successfully!');
                                self.hideProgress();
                            } else if (status.status === 'failed') {
                                self.showNotification('error', 'Sync failed: ' + status.error);
                                self.hideProgress();
                            } else {
                                // Continuar monitoreando
                                setTimeout(checkProgress, 2000);
                            }
                        }
                    },
                    error: function() {
                        self.showNotification('error', 'Failed to check sync status');
                        self.hideProgress();
                    }
                });
            };
            
            checkProgress();
        },
        
        /**
         * Inicializar drag & drop
         */
        initDragDrop: function() {
            var self = this;
            var $dropZone = $('.drop-zone');
            
            if ($dropZone.length === 0) {
                return;
            }
            
            // Prevenir comportamiento por defecto
            $(document).on('dragover drop', function(e) {
                e.preventDefault();
            });
            
            // Eventos de drag
            $dropZone.on('dragover', function(e) {
                e.preventDefault();
                e.stopPropagation();
                $(this).addClass('drag-over');
            });
            
            $dropZone.on('dragleave', function(e) {
                e.preventDefault();
                e.stopPropagation();
                $(this).removeClass('drag-over');
            });
            
            $dropZone.on('drop', function(e) {
                e.preventDefault();
                e.stopPropagation();
                $(this).removeClass('drag-over');
                
                var files = e.originalEvent.dataTransfer.files;
                
                if (files.length > 0) {
                    $('#import-file-input')[0].files = files;
                    self.displaySelectedFile(files[0]);
                }
            });
            
            // Click para seleccionar archivo
            $dropZone.on('click', function(e) {
                if (e.target === this || $(e.target).parent('.drop-zone').length) {
                    $('#import-file-input').click();
                }
            });
            
            // Cambio en input de archivo
            $('#import-file-input').on('change', function() {
                if (this.files.length > 0) {
                    self.displaySelectedFile(this.files[0]);
                }
            });
        },
        
        /**
         * Mostrar archivo seleccionado
         */
        displaySelectedFile: function(file) {
            var info = '<div class="selected-file-info">';
            info += '<strong>Selected file:</strong> ' + this.escapeHtml(file.name);
            info += ' <span class="file-size">(' + this.formatSize(file.size) + ')</span>';
            info += '</div>';
            
            $('.drop-zone').html(info);
        },
        
        /**
         * Cargar último escaneo
         */
        loadLastScan: function() {
            var lastScan = localStorage.getItem('sray_wpc_last_scan');
            
            if (lastScan) {
                try {
                    this.currentScan = JSON.parse(lastScan);
                    this.displayScanResults(this.currentScan);
                } catch (e) {
                    console.error('Failed to load last scan', e);
                }
            }
        },
        
        /**
         * Inicializar árbol de archivos
         */
        initFileTree: function() {
            // Expandir/contraer carpetas
            $(document).on('click', '.folder-checkbox', function() {
                var $checkbox = $(this);
                var $ul = $checkbox.closest('li').find('> ul');
                
                if ($checkbox.is(':checked')) {
                    $ul.find('input[type="checkbox"]').prop('checked', true);
                } else {
                    $ul.find('input[type="checkbox"]').prop('checked', false);
                }
            });
        },
        
        /**
         * Actualizar estadísticas
         */
        updateStats: function(stats) {
            if (stats.total_files) {
                $('.total-files-stat').text(stats.total_files);
            }
            
            if (stats.total_size) {
                $('.total-size-stat').text(this.formatSize(stats.total_size));
            }
        },
        
        /**
         * Mostrar loading
         */
        showLoading: function(message) {
            message = message || 'Loading...';
            
            var html = '<div class="sray-wpc-loading-overlay">';
            html += '<div class="sray-wpc-loading-content">';
            html += '<div class="sray-wpc-spinner"></div>';
            html += '<p>' + message + '</p>';
            html += '</div>';
            html += '</div>';
            
            $('body').append(html);
        },
        
        /**
         * Ocultar loading
         */
        hideLoading: function() {
            $('.sray-wpc-loading-overlay').remove();
        },
        
        /**
         * Mostrar progreso
         */
        showProgress: function(message, percent) {
            var html = '<div class="sray-wpc-progress-overlay">';
            html += '<div class="sync-progress">';
            html += '<h3>Processing</h3>';
            html += '<div class="progress-bar">';
            html += '<div class="progress-fill" style="width: ' + percent + '%;">';
            html += '<span class="progress-text">' + Math.round(percent) + '%</span>';
            html += '</div>';
            html += '</div>';
            html += '<p class="status-message">' + message + '</p>';
            html += '</div>';
            html += '</div>';
            
            if ($('.sray-wpc-progress-overlay').length === 0) {
                $('body').append(html);
            }
        },
        
        /**
         * Actualizar progreso
         */
        updateProgress: function(percent, message) {
            $('.progress-fill').css('width', percent + '%');
            $('.progress-text').text(Math.round(percent) + '%');
            
            if (message) {
                $('.status-message').text(message);
            }
        },
        
        /**
         * Ocultar progreso
         */
        hideProgress: function() {
            $('.sray-wpc-progress-overlay').fadeOut(function() {
                $(this).remove();
            });
        },
        
        /**
         * Mostrar notificación
         */
        showNotification: function(type, message) {
            var html = '<div class="notice notice-' + type + ' is-dismissible">';
            html += '<p>' + message + '</p>';
            html += '<button type="button" class="notice-dismiss"></button>';
            html += '</div>';
            
            $('.wrap h1').after(html);
            
            // Auto-ocultar después de 5 segundos
            setTimeout(function() {
                $('.notice').fadeOut(function() {
                    $(this).remove();
                });
            }, 5000);
        },
        
        /**
         * Mostrar enlace de descarga
         */
        showDownloadLink: function(data) {
            var html = '<div class="download-ready">';
            html += '<h3>Export Ready</h3>';
            html += '<p>Your export is ready for download:</p>';
            html += '<a href="' + data.download_url + '" class="button button-primary">Download (' + data.size_formatted + ')</a>';
            html += '</div>';
            
            $('.sray-wpc-export-form').after(html);
        },
        
        /**
         * Mostrar resultados de importación
         */
        showImportResults: function(stats) {
            var html = '<div class="import-results">';
            html += '<h3>Import Results</h3>';
            html += '<ul>';
            html += '<li>Files imported: ' + stats.files_imported + '</li>';
            html += '<li>Files skipped: ' + stats.files_skipped + '</li>';
            
            if (stats.files_overwritten > 0) {
                html += '<li>Files overwritten: ' + stats.files_overwritten + '</li>';
            }
            
            if (stats.errors && stats.errors.length > 0) {
                html += '<li>Errors: ' + stats.errors.length + '</li>';
            }
            
            html += '</ul>';
            html += '</div>';
            
            $('.sray-wpc-import-form').after(html);
        },
        
        /**
         * Formatear tamaño
         */
        formatSize: function(bytes) {
            if (bytes === 0) return '0 Bytes';
            
            var k = 1024;
            var sizes = ['Bytes', 'KB', 'MB', 'GB'];
            var i = Math.floor(Math.log(bytes) / Math.log(k));
            
            return parseFloat((bytes / Math.pow(k, i)).toFixed(2)) + ' ' + sizes[i];
        },
        
        /**
         * Escapar HTML
         */
        escapeHtml: function(text) {
            var map = {
                '&': '&amp;',
                '<': '&lt;',
                '>': '&gt;',
                '"': '&quot;',
                "'": '&#039;'
            };
            
            return text.replace(/[&<>"']/g, function(m) {
                return map[m];
            });
        }
    };
    
    // Inicializar cuando el DOM esté listo
    $(document).ready(function() {
        if ($('.sray-wpc-file-sync').length > 0) {
            SrayFileSync.init();
        }
    });
    
})(jQuery);
