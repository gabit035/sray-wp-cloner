/**
 * Database Sync - Tab Navigation
 * 
 * Maneja la navegación entre tabs y el guardado de estado en URL hash
 * 
 * @package SRayWPCloner
 * @subpackage DatabaseSync
 * @since 1.0.0
 */

(function($) {
    'use strict';

    /**
     * Gestor de tabs
     */
    class TabManager {
        constructor() {
            this.tabs = $('.sray-wpc-tabs a');
            this.tabContents = $('.sray-wpc-tab-content');
            this.init();
        }

        /**
         * Inicializa el gestor de tabs
         */
        init() {
            if (!this.tabs.length) {
                return;
            }

            this.bindEvents();
            this.loadTabFromHash();
            this.log('Tab manager initialized');
        }

        /**
         * Vincula eventos
         */
        bindEvents() {
            // Click en tab
            this.tabs.on('click', (e) => {
                e.preventDefault();
                const target = $(e.currentTarget).attr('href');
                this.showTab(target);
            });

            // Detectar cambios en el hash de la URL
            $(window).on('hashchange', () => {
                this.loadTabFromHash();
            });
        }

        /**
         * Muestra un tab específico
         * 
         * @param {string} target - Selector del tab (#export, #import, etc.)
         */
        showTab(target) {
            // Remover clase active de todos los tabs
            this.tabs.removeClass('active');

            // Agregar clase active al tab actual
            this.tabs.filter(`[href="${target}"]`).addClass('active');

            // Ocultar todos los contenidos
            this.tabContents.hide();

            // Mostrar el contenido del tab actual
            $(target).fadeIn(300);

            // Actualizar hash en la URL
            if (history.pushState) {
                history.pushState(null, null, target);
            } else {
                window.location.hash = target;
            }

            // Trigger evento personalizado
            $(document).trigger('srayWpcTabChanged', [target]);

            this.log('Tab changed to:', target);
        }

        /**
         * Carga el tab desde el hash de la URL
         */
        loadTabFromHash() {
            const hash = window.location.hash || '#export';
            const targetTab = this.tabs.filter(`[href="${hash}"]`);

            if (targetTab.length) {
                this.showTab(hash);
            } else {
                // Si el hash no existe, mostrar el primer tab
                this.showTab('#export');
            }
        }

        /**
         * Log de debug
         * 
         * @param {...any} args
         */
        log(...args) {
            if (window.srayWpcDebug) {
                console.log('[TabManager]', ...args);
            }
        }
    }

    /**
     * Utilidades generales para la página de Database Sync
     */
    class DatabaseSyncUtils {
        constructor() {
            this.init();
        }

        init() {
            this.initSelectAllCheckbox();
            this.initConfirmButtons();
            this.initTableCounter();
            this.log('Utils initialized');
        }

        /**
         * Inicializa checkbox de "seleccionar todo"
         */
        initSelectAllCheckbox() {
            $('#select-all-tables').on('change', function() {
                const isChecked = $(this).is(':checked');
                $('input[name="tables[]"]').prop('checked', isChecked);
                
                // Actualizar contador
                $(document).trigger('tablesSelectionChanged');
            });

            // Sincronizar estado cuando se selecciona individualmente
            $('input[name="tables[]"]').on('change', function() {
                const total = $('input[name="tables[]"]').length;
                const checked = $('input[name="tables[]"]:checked').length;
                
                $('#select-all-tables').prop('checked', total === checked);
                
                // Actualizar contador
                $(document).trigger('tablesSelectionChanged');
            });
        }

        /**
         * Inicializa botones con confirmación
         */
        initConfirmButtons() {
            $('.sray-wpc-confirm').on('click', function(e) {
                const confirmMsg = $(this).data('confirm');
                
                if (confirmMsg && !confirm(confirmMsg)) {
                    e.preventDefault();
                    return false;
                }
            });
        }

        /**
         * Inicializa contador de tablas seleccionadas
         */
        initTableCounter() {
            const updateCounter = () => {
                const checked = $('input[name="tables[]"]:checked').length;
                const total = $('input[name="tables[]"]').length;
                
                const counterText = checked === total 
                    ? `Todas las tablas seleccionadas (${total})`
                    : `${checked} de ${total} tablas seleccionadas`;
                
                $('.sray-wpc-table-count').text(counterText);
            };

            // Actualizar al cargar
            updateCounter();

            // Actualizar cuando cambie la selección
            $(document).on('tablesSelectionChanged', updateCounter);
        }

        /**
         * Log de debug
         */
        log(...args) {
            if (window.srayWpcDebug) {
                console.log('[DatabaseSyncUtils]', ...args);
            }
        }
    }

    // Inicializar cuando el DOM esté listo
    $(document).ready(function() {
        // Habilitar modo debug si está en desarrollo
        window.srayWpcDebug = typeof srayWpcDbSync !== 'undefined' && srayWpcDbSync.debug;

        // Inicializar componentes
        window.srayWpcTabManager = new TabManager();
        window.srayWpcDatabaseUtils = new DatabaseSyncUtils();
    });

})(jQuery);
