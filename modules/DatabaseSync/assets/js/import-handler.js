/**
 * Database Import Handler
 * 
 * Maneja la funcionalidad del tab de importación:
 * - Preview de archivo seleccionado
 * - Validaciones antes de enviar
 * - Feedback visual durante la importación
 * - Confirmaciones de seguridad
 * 
 * @package SRayWPCloner
 * @subpackage DatabaseSync
 * @since 1.0.0
 */

(function($) {
    'use strict';

    /**
     * Clase principal para manejar importaciones
     */
    class DatabaseImportHandler {
        constructor() {
            this.form = null;
            this.fileInput = null;
            this.init();
        }

        /**
         * Inicializa el handler
         */
        init() {
            $(document).ready(() => {
                this.form = $('.sray-wpc-import-form');
                this.fileInput = $('#import-file-input');
                
                if (!this.form.length || !this.fileInput.length) {
                    return;
                }

                this.bindEvents();
                this.log('Import handler initialized');
            });
        }

        /**
         * Vincula eventos del DOM
         */
        bindEvents() {
            // Evento: Archivo seleccionado
            this.fileInput.on('change', (e) => this.handleFileSelect(e));

            // Evento: Toggle de URL replacement
            $('#update-urls-checkbox').on('change', (e) => this.toggleUrlFields(e));

            // Evento: Submit del formulario
            this.form.on('submit', (e) => this.handleSubmit(e));

            // Evento: Botón Clear
            $('.sray-wpc-btn.secondary', this.form).on('click', () => this.clearForm());
        }

        /**
         * Maneja la selección de archivo
         * 
         * @param {Event} e - Evento change
         */
        handleFileSelect(e) {
            const file = e.target.files[0];

            if (!file) {
                this.hideFileInfo();
                return;
            }

            // Validar extensión
            const validExtensions = ['.sql', '.gz'];
            const fileName = file.name.toLowerCase();
            const isValid = validExtensions.some(ext => fileName.endsWith(ext));

            if (!isValid) {
                this.showError('Archivo inválido. Solo se permiten archivos .sql o .sql.gz');
                this.clearFileInput();
                return;
            }

            // Validar tamaño (100MB máximo)
            const maxSize = 100 * 1024 * 1024; // 100MB
            if (file.size > maxSize) {
                this.showError('El archivo es demasiado grande. Tamaño máximo: 100MB');
                this.clearFileInput();
                return;
            }

            // Mostrar información del archivo
            this.showFileInfo(file);
        }

        /**
         * Muestra información del archivo seleccionado
         * 
         * @param {File} file - Archivo seleccionado
         */
        showFileInfo(file) {
            const fileName = file.name;
            const fileSize = this.formatBytes(file.size);

            $('#file-name').text(fileName);
            $('#file-size').text(fileSize);
            $('#file-info').slideDown(300);

            this.log('File selected:', {name: fileName, size: fileSize});
        }

        /**
         * Oculta información del archivo
         */
        hideFileInfo() {
            $('#file-info').slideUp(300);
        }

        /**
         * Toggle de campos de URL
         * 
         * @param {Event} e - Evento change
         */
        toggleUrlFields(e) {
            const isChecked = $(e.target).is(':checked');
            $('#url-fields').slideToggle(300, function() {
                if (isChecked) {
                    $('#old-url-input').focus();
                }
            });
        }

        /**
         * Maneja el submit del formulario
         * 
         * @param {Event} e - Evento submit
         */
        handleSubmit(e) {
            // Validar que hay archivo
            const file = this.fileInput[0].files[0];
            if (!file) {
                e.preventDefault();
                this.showError('Por favor selecciona un archivo SQL para importar');
                return false;
            }

            // Validar URLs si está habilitado
            const updateUrls = $('#update-urls-checkbox').is(':checked');
            if (updateUrls) {
                const oldUrl = $('#old-url-input').val().trim();
                if (oldUrl && !this.isValidUrl(oldUrl)) {
                    e.preventDefault();
                    this.showError('La URL del sitio origen no es válida');
                    $('#old-url-input').focus();
                    return false;
                }
            }

            // Confirmación adicional si NO se creará backup
            const backupFirst = $('input[name="backup_first"]').is(':checked');
            if (!backupFirst) {
                const confirmMsg = '¡ADVERTENCIA! No se creará backup antes de importar.\n' +
                                 '¿Estás absolutamente seguro de que quieres continuar?';
                if (!confirm(confirmMsg)) {
                    e.preventDefault();
                    return false;
                }
            }

            // Mostrar loading
            this.showImporting();

            // Permitir que el formulario se envíe normalmente
            return true;
        }

        /**
         * Muestra estado de importando
         */
        showImporting() {
            const submitBtn = this.form.find('button[type="submit"]');
            submitBtn.prop('disabled', true);
            submitBtn.html('<span class="dashicons dashicons-update rotating"></span> Importando...');
            
            // Crear overlay de loading
            this.createLoadingOverlay();
        }

        /**
         * Crea overlay de loading
         */
        createLoadingOverlay() {
            if ($('#import-loading-overlay').length) {
                return;
            }

            const overlay = $('<div>', {
                id: 'import-loading-overlay',
                css: {
                    position: 'fixed',
                    top: 0,
                    left: 0,
                    width: '100%',
                    height: '100%',
                    background: 'rgba(0,0,0,0.7)',
                    zIndex: 9999,
                    display: 'flex',
                    alignItems: 'center',
                    justifyContent: 'center'
                }
            });

            const content = $('<div>', {
                css: {
                    background: '#fff',
                    padding: '30px',
                    borderRadius: '5px',
                    textAlign: 'center',
                    maxWidth: '500px'
                }
            });

            content.html(`
                <div class="spinner is-active" style="float: none; margin: 0 auto 20px;"></div>
                <h2 style="margin: 0 0 10px;">Importando Base de Datos</h2>
                <p style="margin: 0; color: #666;">
                    Por favor espera. Este proceso puede tardar varios minutos...<br>
                    <strong>No cierres esta ventana.</strong>
                </p>
            `);

            overlay.append(content);
            $('body').append(overlay);
        }

        /**
         * Limpia el formulario
         */
        clearForm() {
            this.clearFileInput();
            this.hideFileInfo();
        }

        /**
         * Limpia el input de archivo
         */
        clearFileInput() {
            this.fileInput.val('');
            this.hideFileInfo();
        }

        /**
         * Valida formato de URL
         * 
         * @param {string} url - URL a validar
         * @returns {boolean}
         */
        isValidUrl(url) {
            try {
                new URL(url);
                return true;
            } catch (e) {
                return false;
            }
        }

        /**
         * Formatea bytes a formato legible
         * 
         * @param {number} bytes - Tamaño en bytes
         * @returns {string}
         */
        formatBytes(bytes) {
            if (bytes === 0) return '0 Bytes';

            const k = 1024;
            const sizes = ['Bytes', 'KB', 'MB', 'GB'];
            const i = Math.floor(Math.log(bytes) / Math.log(k));

            return Math.round(bytes / Math.pow(k, i) * 100) / 100 + ' ' + sizes[i];
        }

        /**
         * Muestra mensaje de error
         * 
         * @param {string} message - Mensaje de error
         */
        showError(message) {
            // Usar el sistema de notificaciones de WordPress si está disponible
            if (typeof wp !== 'undefined' && wp.data && wp.data.dispatch) {
                wp.data.dispatch('core/notices').createErrorNotice(message, {
                    isDismissible: true
                });
            } else {
                // Fallback a alert
                alert('❌ Error: ' + message);
            }

            this.log('Error:', message);
        }

        /**
         * Log de debug
         * 
         * @param {...any} args - Argumentos para el log
         */
        log(...args) {
            if (window.srayWpcDebug) {
                console.log('[ImportHandler]', ...args);
            }
        }
    }

    // Inicializar cuando el DOM esté listo
    $(document).ready(function() {
        window.srayWpcImportHandler = new DatabaseImportHandler();
    });

})(jQuery);
