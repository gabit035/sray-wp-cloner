/**
 * Sync Main Controller
 * 
 * Inicializa y coordina todos los componentes del wizard de sincronización
 * 
 * @package SRayWPCloner
 * @subpackage DatabaseSync
 */

(function($) {
    'use strict';

    let syncComponentsManager = null;
    let urlReplacementsManager = null;
    let syncWizard = null;

    /**
     * Inicializar cuando el DOM esté listo
     */
    $(document).ready(function() {
        // Solo inicializar si estamos en el tab de sync
        const syncTab = $('#sync');
        if (syncTab.length === 0) {
            return;
        }

        // Esperar a que el tab sea visible antes de inicializar
        // (para evitar problemas de renderizado)
        const initWhenVisible = () => {
            if (syncTab.is(':visible')) {
                initializeSyncWizard();
            } else {
                // Esperar a que el tab se active
                $(document).on('click', '.sray-wpc-tabs a[href="#sync"]', function() {
                    if (!syncComponentsManager) {
                        setTimeout(initializeSyncWizard, 100);
                    }
                });
            }
        };

        initWhenVisible();
    });

    /**
     * Inicializar wizard completo
     */
    function initializeSyncWizard() {
        console.log('[SyncMain] Initializing sync wizard...');

        // 1. Inicializar Gestor de Componentes
        if ($('#sync-components-container').length > 0) {
            syncComponentsManager = new SyncComponentsManager({
                containerId: 'sync-components-container',
                onUpdate: handleComponentsUpdate
            });
            // Exponer globalmente para que el wizard pueda acceder
            window.srayWpcComponentsManager = syncComponentsManager;
            console.log('[SyncMain] Components manager initialized');
        }

        // 2. Inicializar Gestor de URLs
        if ($('#url-replacements-container').length > 0) {
            urlReplacementsManager = new URLReplacementsManager({
                containerId: 'url-replacements-container',
                onUpdate: handleUrlsUpdate
            });
            console.log('[SyncMain] URL replacements manager initialized');
        }

        // 3. Inicializar Wizard Principal (con dependencias)
        if (typeof SyncWizard !== 'undefined') {
            syncWizard = new SyncWizard({
                containerId: 'sync-wizard-container',
                pollInterval: 500
            });
            console.log('[SyncMain] Sync wizard initialized');

            // Sobrescribir el método start para incluir componentes y URLs
            const originalStart = syncWizard.start.bind(syncWizard);
            syncWizard.start = function(connectionId, options) {
                // Obtener configuración de componentes
                const components = syncComponentsManager ? 
                    syncComponentsManager.getSelectedComponents() : null;

                // Obtener configuración de URLs
                const urlReplacements = urlReplacementsManager ? 
                    urlReplacementsManager.getReplacements() : null;

                // Obtener dirección
                const direction = $('input[name="sync_direction"]:checked').val() || 'push';

                // Obtener opción de backup
                const backupFirst = $('#sync-backup-checkbox').is(':checked');

                // Combinar todas las opciones
                const extendedOptions = {
                    ...options,
                    components: components,
                    url_replacements: urlReplacements,
                    direction: direction,
                    backup_first: backupFirst
                };

                console.log('[SyncMain] Starting sync with options:', extendedOptions);

                // Llamar al método original con las opciones extendidas
                return originalStart(connectionId, extendedOptions);
            };
        }

        console.log('[SyncMain] All components initialized successfully');
    }

    /**
     * Handler cuando se actualizan los componentes seleccionados
     * 
     * @param {Object} components Componentes seleccionados
     */
    function handleComponentsUpdate(components) {
        console.log('[SyncMain] Components updated:', components);
        
        // Aquí podrías agregar lógica adicional
        // Por ejemplo, actualizar la UI o validar la configuración
    }

    /**
     * Handler cuando se actualizan las URLs
     * 
     * @param {Object} urlReplacements Configuración de URLs
     */
    function handleUrlsUpdate(urlReplacements) {
        console.log('[SyncMain] URL replacements updated:', urlReplacements);
        
        // Aquí podrías agregar lógica adicional
        // Por ejemplo, validar las URLs o mostrar advertencias
    }

    /**
     * Validar configuración antes de iniciar sync
     * 
     * @returns {boolean} true si es válido
     */
    function validateSyncConfig() {
        // Verificar que hay una conexión seleccionada
        const connectionId = $('#sync-connection-select').val();
        if (!connectionId) {
            alert('Por favor selecciona una conexión remota');
            return false;
        }

        // Verificar que hay al menos un componente seleccionado
        if (syncComponentsManager) {
            const components = syncComponentsManager.getSelectedComponents();
            let hasEnabled = false;
            
            for (const key in components) {
                if (components[key].enabled) {
                    hasEnabled = true;
                    break;
                }
            }
            
            if (!hasEnabled) {
                alert('Por favor selecciona al menos un componente para sincronizar');
                return false;
            }
        }

        // Validar reglas de URL si están habilitadas
        if (urlReplacementsManager) {
            const urlConfig = urlReplacementsManager.getReplacements();
            
            if (urlConfig.enabled && urlConfig.rules.length > 0) {
                for (const rule of urlConfig.rules) {
                    if (rule.enabled) {
                        if (!rule.old_value || !rule.new_value) {
                            alert('Todas las reglas de URL habilitadas deben tener valores');
                            return false;
                        }
                    }
                }
            }
        }

        return true;
    }

    // Exponer funciones globalmente si es necesario
    window.SrayWpcSync = {
        getComponentsManager: () => syncComponentsManager,
        getUrlManager: () => urlReplacementsManager,
        getWizard: () => syncWizard,
        validate: validateSyncConfig
    };

})(jQuery);
