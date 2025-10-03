/**
 * Database Sync - UI Manager
 * 
 * Gestiona la actualización de la interfaz visual durante la sincronización.
 * Actualiza progress bars, logs, estados y mensajes.
 * 
 * @package SRayWPCloner
 * @subpackage DatabaseSync
 * @since 1.0.0
 */

class SyncUIManager {
    constructor(containerId = 'sync-wizard-container') {
        this.container = document.getElementById(containerId);
        
        // Referencias a elementos del DOM
        this.elements = {
            progressBar: null,
            progressText: null,
            statusText: null,
            currentStep: null,
            logContainer: null,
            startButton: null,
            cancelButton: null
        };

        this._initElements();
    }

    /**
     * Inicializa las referencias a elementos del DOM
     * 
     * @private
     */
    _initElements() {
        if (!this.container) return;

        this.elements = {
            progressBar: this.container.querySelector('.sync-progress-fill'),
            progressText: this.container.querySelector('.sync-progress-text'),
            statusText: this.container.querySelector('.sync-status-text'),
            currentStep: this.container.querySelector('.sync-current-step'),
            logContainer: this.container.querySelector('.sync-log-container'),
            startButton: this.container.querySelector('.sync-start-button'),
            cancelButton: this.container.querySelector('.sync-cancel-button')
        };
    }

    /**
     * Actualiza el progreso visual
     * 
     * @param {number} percentage - Porcentaje de progreso (0-100)
     * @param {string} text - Texto descriptivo del progreso
     */
    updateProgress(percentage, text = '') {
        if (this.elements.progressBar) {
            this.elements.progressBar.style.width = `${percentage}%`;
        }

        if (this.elements.progressText) {
            this.elements.progressText.textContent = text || `${percentage}%`;
        }
    }

    /**
     * Actualiza el estado actual
     * 
     * @param {string} status - Estado: 'idle', 'running', 'completed', 'error', 'cancelled'
     * @param {string} message - Mensaje descriptivo
     */
    updateStatus(status, message = '') {
        const statusMap = {
            idle: { icon: '⏸️', class: 'status-idle', text: 'Listo para iniciar' },
            running: { icon: '🔄', class: 'status-running', text: 'Sincronizando...' },
            completed: { icon: '✅', class: 'status-completed', text: 'Completado' },
            error: { icon: '❌', class: 'status-error', text: 'Error' },
            cancelled: { icon: '⚠️', class: 'status-cancelled', text: 'Cancelado' }
        };

        const statusInfo = statusMap[status] || statusMap.idle;

        if (this.elements.statusText) {
            this.elements.statusText.innerHTML = `
                <span class="status-icon">${statusInfo.icon}</span>
                <span class="status-label">${message || statusInfo.text}</span>
            `;
            
            // Actualizar clases CSS
            this.elements.statusText.className = `sync-status-text ${statusInfo.class}`;
        }

        // Actualizar estado del contenedor
        if (this.container) {
            this.container.dataset.status = status;
        }
    }

    /**
     * Actualiza el paso actual
     * 
     * @param {string} step - Descripción del paso actual
     */
    updateCurrentStep(step) {
        if (this.elements.currentStep) {
            this.elements.currentStep.textContent = step;
        }
    }

    /**
     * Añade una entrada al log
     * 
     * @param {Object} logEntry - Entrada de log
     * @param {string} logEntry.level - Nivel: 'info', 'warning', 'error', 'success'
     * @param {string} logEntry.message - Mensaje del log
     * @param {string} logEntry.timestamp - Timestamp opcional
     */
    addLog(logEntry) {
        if (!this.elements.logContainer) return;

        const levelIcons = {
            info: 'ℹ️',
            warning: '⚠️',
            error: '❌',
            success: '✅',
            debug: '🔧'
        };

        const time = logEntry.timestamp || new Date().toLocaleTimeString('es-ES');
        const icon = levelIcons[logEntry.level] || levelIcons.info;

        const logDiv = document.createElement('div');
        logDiv.className = `sync-log-entry log-${logEntry.level}`;
        logDiv.innerHTML = `
            <span class="log-time">[${time}]</span>
            <span class="log-icon">${icon}</span>
            <span class="log-message">${this._escapeHtml(logEntry.message)}</span>
        `;

        this.elements.logContainer.appendChild(logDiv);
        
        // Auto-scroll al final
        this.elements.logContainer.scrollTop = this.elements.logContainer.scrollHeight;

        // Limitar a 100 entradas para evitar problemas de rendimiento
        this._limitLogEntries(100);
    }

    /**
     * Añade múltiples logs de una vez
     * 
     * @param {Array<Object>} logs - Array de entradas de log
     */
    addLogs(logs) {
        if (!Array.isArray(logs)) return;
        logs.forEach(log => this.addLog(log));
    }

    /**
     * Limpia el contenedor de logs
     */
    clearLogs() {
        if (this.elements.logContainer) {
            this.elements.logContainer.innerHTML = '';
        }
    }

    /**
     * Limita el número de entradas de log
     * 
     * @private
     * @param {number} maxEntries - Número máximo de entradas
     */
    _limitLogEntries(maxEntries) {
        if (!this.elements.logContainer) return;

        const entries = this.elements.logContainer.querySelectorAll('.sync-log-entry');
        const excess = entries.length - maxEntries;

        if (excess > 0) {
            for (let i = 0; i < excess; i++) {
                entries[i].remove();
            }
        }
    }

    /**
     * Escapa HTML para prevenir XSS
     * 
     * @private
     * @param {string} text - Texto a escapar
     * @returns {string}
     */
    _escapeHtml(text) {
        const div = document.createElement('div');
        div.textContent = text;
        return div.innerHTML;
    }

    /**
     * Muestra u oculta el botón de inicio
     * 
     * @param {boolean} visible
     */
    showStartButton(visible) {
        if (this.elements.startButton) {
            this.elements.startButton.style.display = visible ? 'inline-flex' : 'none';
        }
    }

    /**
     * Muestra u oculta el botón de cancelar
     * 
     * @param {boolean} visible
     */
    showCancelButton(visible) {
        if (this.elements.cancelButton) {
            this.elements.cancelButton.style.display = visible ? 'inline-flex' : 'none';
        }
    }

    /**
     * Deshabilita/habilita botones
     * 
     * @param {boolean} disabled
     */
    setButtonsDisabled(disabled) {
        if (this.elements.startButton) {
            this.elements.startButton.disabled = disabled;
        }
        if (this.elements.cancelButton) {
            this.elements.cancelButton.disabled = disabled;
        }
    }

    /**
     * Muestra un mensaje de error general
     * 
     * @param {string} message - Mensaje de error
     */
    showError(message) {
        this.updateStatus('error', message);
        this.addLog({
            level: 'error',
            message: message
        });
    }

    /**
     * Muestra un mensaje de éxito general
     * 
     * @param {string} message - Mensaje de éxito
     */
    showSuccess(message) {
        this.updateStatus('completed', message);
        this.addLog({
            level: 'success',
            message: message
        });
    }

    /**
     * Resetea toda la UI al estado inicial
     */
    reset() {
        this.updateProgress(0, '0%');
        this.updateStatus('idle');
        this.updateCurrentStep('');
        this.clearLogs();
        this.showStartButton(true);
        this.showCancelButton(false);
        this.setButtonsDisabled(false);
    }
}

// Exportar para uso global
window.SyncUIManager = SyncUIManager;
