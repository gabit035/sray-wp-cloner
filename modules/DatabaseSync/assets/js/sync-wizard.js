/**
 * Database Sync - Wizard Orchestrator
 * 
 * Orquesta la sincronización completa:
 * - Inicia el proceso
 * - Hace polling del estado cada 500ms
 * - Actualiza UI en tiempo real
 * - Maneja errores y cancelaciones
 * 
 * @package SRayWPCloner
 * @subpackage DatabaseSync
 * @since 1.0.0
 */

class SyncWizard {
    constructor(options = {}) {
        // Configuración
        this.config = {
            pollInterval: options.pollInterval || 500, // ms
            maxPollAttempts: options.maxPollAttempts || 600, // 5 minutos máximo
            containerId: options.containerId || 'sync-wizard-container',
            ...options
        };

        // Dependencias
        this.api = new SyncApiClient();
        this.ui = new SyncUIManager(this.config.containerId);

        // Estado interno
        this.state = {
            syncId: null,
            isRunning: false,
            pollAttempts: 0,
            pollTimer: null
        };

        // Bind de métodos
        this._bindEvents();
        this._init();
    }

    /**
     * Inicializa el wizard
     * 
     * @private
     */
    _init() {
        // Validar nonce
        if (!this.api.hasValidNonce()) {
            console.error('[SyncWizard] Nonce inválido o no encontrado');
            this.ui.showError('Error de seguridad: token inválido');
            return;
        }

        this.ui.addLog({
            level: 'info',
            message: 'Wizard de sincronización inicializado'
        });
        
        // Mostrar advertencia inicial de dirección
        const initialDirection = document.querySelector('input[name="sync_direction"]:checked')?.value || 'push';
        this._handleDirectionChange(initialDirection);
    }

    /**
     * Vincula eventos de botones
     * 
     * @private
     */
    _bindEvents() {
        // Esperar a que el DOM esté listo
        if (document.readyState === 'loading') {
            document.addEventListener('DOMContentLoaded', () => this._attachEventListeners());
        } else {
            this._attachEventListeners();
        }
    }

    /**
     * Adjunta event listeners a botones
     * 
     * @private
     */
    _attachEventListeners() {
        const startButton = document.querySelector('.sync-start-button');
        const cancelButton = document.querySelector('.sync-cancel-button');

        if (startButton) {
            startButton.addEventListener('click', () => this.start());
        }

        if (cancelButton) {
            cancelButton.addEventListener('click', () => this.cancel());
        }
        
        // Agregar listeners para los radio buttons de dirección
        const directionRadios = document.querySelectorAll('input[name="sync_direction"]');
        directionRadios.forEach(radio => {
            radio.addEventListener('change', (e) => this._handleDirectionChange(e.target.value));
        });
    }
    
    /**
     * Manejar cambio de dirección
     * 
     * @private
     * @param {string} direction Nueva dirección (push/pull)
     */
    _handleDirectionChange(direction) {
        const warningContainer = document.getElementById('sync-direction-warning');
        const warningMessage = document.getElementById('warning-message');
        
        if (!warningContainer || !warningMessage) return;
        
        if (direction === 'push') {
            warningMessage.textContent = 'Esta operación SOBRESCRIBIRÁ la base de datos REMOTA con tu contenido LOCAL.';
            warningContainer.style.display = 'block';
        } else if (direction === 'pull') {
            warningMessage.textContent = 'Esta operación SOBRESCRIBIRÁ tu base de datos LOCAL con el contenido REMOTO. ¡Asegúrate de tener un backup!';
            warningContainer.style.display = 'block';
        }
    }

    /**
     * Inicia la sincronización
     * 
     * @param {number} connectionId - ID de la conexión (opcional, se puede obtener del DOM)
     * @param {Object} options - Opciones de sincronización
     * @returns {Promise<void>}
     */
    async start(connectionId = null, options = {}) {
        // Validar que no haya otra sincronización en curso
        if (this.state.isRunning) {
            this.ui.showError('Ya hay una sincronización en curso');
            return;
        }

        try {
            // Obtener connectionId del DOM si no se proporciona
            if (!connectionId) {
                const select = document.getElementById('sync-connection-select');
                if (select) {
                    connectionId = parseInt(select.value);
                }
            }

            if (!connectionId) {
                throw new Error('Debes seleccionar una conexión');
            }

            // Obtener dirección de sincronización
            const direction = document.querySelector('input[name="sync_direction"]:checked')?.value || 'push';
            
            // Obtener componentes seleccionados si está disponible el ComponentsManager
            let components = null;
            if (window.srayWpcComponentsManager) {
                components = window.srayWpcComponentsManager.getSelectedComponents();
                console.log('[SyncWizard] Componentes seleccionados:', components);
            }
            
            // Obtener opciones adicionales
            const backupFirst = document.getElementById('sync-backup-checkbox')?.checked || false;

            // Resetear UI
            this.ui.reset();
            this.ui.updateStatus('running', 'Iniciando sincronización...');
            this.ui.showStartButton(false);
            this.ui.showCancelButton(true);

            // Log de inicio
            this.ui.addLog({
                level: 'info',
                message: `Iniciando sincronización con conexión #${connectionId} (${direction})`
            });
            
            if (components) {
                this.ui.addLog({
                    level: 'info',
                    message: 'Usando selección de componentes personalizada'
                });
            }

            // Preparar opciones completas
            const syncOptions = {
                direction: direction,
                backup_first: backupFirst,
                ...options
            };
            
            // Agregar componentes si están disponibles
            if (components) {
                syncOptions.components = components;
            }

            // Llamar al backend para iniciar
            const response = await this.api.startSync(connectionId, syncOptions);

            if (!response.sync_id) {
                throw new Error('No se recibió ID de sincronización del servidor');
            }

            // Guardar estado
            this.state.syncId = response.sync_id;
            this.state.isRunning = true;
            this.state.pollAttempts = 0;

            // Log de confirmación
            this.ui.addLog({
                level: 'success',
                message: `Sincronización iniciada correctamente (ID: ${response.sync_id})`
            });
            
            if (response.components_used) {
                this.ui.addLog({
                    level: 'info',
                    message: `Sincronizando ${response.tables_count} tablas seleccionadas`
                });
            }

            // Iniciar polling
            this._startPolling();

        } catch (error) {
            console.error('[SyncWizard] Error al iniciar:', error);
            this.ui.showError(`Error al iniciar: ${error.message}`);
            this._resetState();
        }
    }

    /**
     * Cancela la sincronización en curso
     * 
     * @returns {Promise<void>}
     */
    async cancel() {
        if (!this.state.isRunning || !this.state.syncId) {
            return;
        }

        try {
            this.ui.addLog({
                level: 'warning',
                message: 'Cancelando sincronización...'
            });

            await this.api.cancelSync(this.state.syncId);

            this.ui.updateStatus('cancelled', 'Sincronización cancelada');
            this._stopPolling();
            this._resetState();

        } catch (error) {
            console.error('[SyncWizard] Error al cancelar:', error);
            this.ui.showError(`Error al cancelar: ${error.message}`);
        }
    }

    /**
     * Inicia el polling del estado
     * 
     * @private
     */
    _startPolling() {
        // Limpiar timer previo por si acaso
        this._stopPolling();

        // Primera consulta inmediata
        this._pollStatus();

        // Polling cada X ms
        this.state.pollTimer = setInterval(() => {
            this._pollStatus();
        }, this.config.pollInterval);
    }

    /**
     * Detiene el polling del estado
     * 
     * @private
     */
    _stopPolling() {
        if (this.state.pollTimer) {
            clearInterval(this.state.pollTimer);
            this.state.pollTimer = null;
        }
    }

    /**
     * Consulta el estado actual al servidor
     * 
     * @private
     */
    async _pollStatus() {
        try {
            // Incrementar intentos
            this.state.pollAttempts++;

            // Timeout si se excede máximo de intentos
            if (this.state.pollAttempts > this.config.maxPollAttempts) {
                throw new Error('Timeout: sincronización demasiado larga');
            }

            // Obtener estado del servidor
            const status = await this.api.getStatus(this.state.syncId);

            // Actualizar UI con el estado recibido
            this._updateFromStatus(status);

            // Si terminó (éxito o error), detener polling
            if (status.status === 'completed' || status.status === 'error') {
                this._stopPolling();
                this._handleCompletion(status);
            }

        } catch (error) {
            console.error('[SyncWizard] Error en polling:', error);
            this._stopPolling();
            this.ui.showError(`Error al consultar estado: ${error.message}`);
            this._resetState();
        }
    }

    /**
     * Actualiza la UI basándose en el estado recibido
     * 
     * @private
     * @param {Object} status - Estado recibido del servidor
     */
    _updateFromStatus(status) {
        // Actualizar progreso con información de tiempo
        if (typeof status.progress === 'number') {
            const progressText = status.current_step || `${status.progress}%`;
            
            // Opciones adicionales para el progreso
            const progressOptions = {
                animate: true,
                duration: 500,
                elapsedTime: status.elapsed_time || null,
                estimatedTime: status.estimated_remaining || null
            };
            
            this.ui.updateProgress(status.progress, progressText, progressOptions);
        }

        // Actualizar paso actual y sub-paso
        if (status.current_step) {
            let stepText = status.current_step;
            if (status.current_substep) {
                stepText += ` - ${status.current_substep}`;
            }
            this.ui.updateCurrentStep(stepText);
        }

        // Actualizar logs nuevos (solo los que no hemos visto)
        if (Array.isArray(status.new_logs) && status.new_logs.length > 0) {
            status.new_logs.forEach(log => {
                this.ui.addLog(log);
            });
        }

        // Actualizar estado general si cambió
        if (status.status && status.status !== 'running') {
            this.ui.updateStatus(status.status, status.message);
        }
    }

    /**
     * Maneja la finalización de la sincronización
     * 
     * @private
     * @param {Object} status - Estado final
     */
    _handleCompletion(status) {
        if (status.status === 'completed') {
            this.ui.showSuccess('¡Sincronización completada con éxito!');
            this.ui.updateProgress(100, 'Completado');
            
            // Mostrar estadísticas si están disponibles
            if (status.stats) {
                this._showStats(status.stats);
            }

        } else if (status.status === 'error') {
            this.ui.showError(status.message || 'Error desconocido en la sincronización');
        }

        this._resetState();
    }

    /**
     * Muestra estadísticas finales
     * 
     * @private
     * @param {Object} stats - Estadísticas de la sincronización
     */
    _showStats(stats) {
        const messages = [];

        if (stats.tables_processed) {
            messages.push(`✅ Tablas procesadas: ${stats.tables_processed}`);
        }
        if (stats.rows_exported) {
            messages.push(`📤 Filas exportadas: ${stats.rows_exported}`);
        }
        if (stats.duration) {
            messages.push(`⏱️ Duración: ${stats.duration}`);
        }

        messages.forEach(msg => {
            this.ui.addLog({
                level: 'info',
                message: msg
            });
        });
    }

    /**
     * Resetea el estado interno
     * 
     * @private
     */
    _resetState() {
        this.state.syncId = null;
        this.state.isRunning = false;
        this.state.pollAttempts = 0;
        
        this.ui.showStartButton(true);
        this.ui.showCancelButton(false);
        this.ui.setButtonsDisabled(false);
    }

    /**
     * Destruye el wizard y limpia recursos
     */
    destroy() {
        this._stopPolling();
        this._resetState();
        this.ui.reset();
    }
}

// Exportar para uso global
window.SyncWizard = SyncWizard;

// Auto-inicializar si existe el contenedor
document.addEventListener('DOMContentLoaded', () => {
    const container = document.getElementById('sync-wizard-container');
    if (container && !window.srayWpcSyncWizard) {
        window.srayWpcSyncWizard = new SyncWizard();
    }
});
