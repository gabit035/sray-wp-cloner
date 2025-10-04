/**
 * Sync Components Manager - Frontend
 * 
 * Gestiona la UI para seleccionar componentes a sincronizar
 * 
 * @package SRayWPCloner
 * @subpackage DatabaseSync
 */

class SyncComponentsManager {
    constructor(options = {}) {
        this.config = {
            containerId: options.containerId || 'sync-components-container',
            onUpdate: options.onUpdate || null,
            ...options
        };

        this.container = document.getElementById(this.config.containerId);
        this.components = null;
        this.selectedComponents = null;

        if (this.container) {
            this._init();
        }
    }

    /**
     * Inicializar componentes
     * 
     * @private
     */
    async _init() {
        try {
            // Cargar componentes disponibles del backend
            await this.loadComponents();
            
            // Renderizar UI
            this.render();
            
            // Vincular eventos
            this._bindEvents();
            
        } catch (error) {
            console.error('[ComponentsManager] Initialization error:', error);
            this._showError('Error al cargar componentes');
        }
    }

    /**
     * Cargar componentes del backend
     */
    async loadComponents() {
        const response = await fetch(srayWpcDbSync.ajaxUrl, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/x-www-form-urlencoded',
            },
            body: new URLSearchParams({
                action: 'sray_wpc_db_sync_get_components',
                nonce: srayWpcDbSync.nonce
            })
        });

        const data = await response.json();

        if (!data.success) {
            throw new Error(data.data || 'Failed to load components');
        }

        this.components = data.data;
        this.selectedComponents = JSON.parse(JSON.stringify(data.data)); // Deep clone
    }

    /**
     * Renderizar UI de componentes
     */
    render() {
        if (!this.container || !this.components) return;

        let html = `
            <div class="sync-components-wrapper">
                <div class="sync-components-header">
                    <h4>
                        <span class="dashicons dashicons-admin-settings"></span>
                        ${this._translate('Qué Sincronizar')}
                    </h4>
                    <p class="description">
                        ${this._translate('Selecciona los componentes que deseas sincronizar')}
                    </p>
                </div>
                
                <div class="sync-components-grid">
        `;

        // Renderizar cada grupo de componentes
        for (const [key, component] of Object.entries(this.components)) {
            if (key === 'exclusions') continue; // Renderizar exclusiones al final
            
            html += this._renderComponentGroup(key, component);
        }

        // Renderizar exclusiones
        if (this.components.exclusions) {
            html += this._renderComponentGroup('exclusions', this.components.exclusions);
        }

        html += `
                </div>
                
                <div class="sync-components-summary" id="sync-components-summary">
                    <!-- El resumen se cargará dinámicamente -->
                </div>
            </div>
        `;

        this.container.innerHTML = html;

        // Cargar resumen inicial
        this.updateSummary();
    }

    /**
     * Renderizar un grupo de componentes
     * 
     * @private
     * @param {string} key Clave del componente
     * @param {Object} component Datos del componente
     * @returns {string} HTML del grupo
     */
    _renderComponentGroup(key, component) {
        const isEnabled = component.enabled ? 'checked' : '';
        const icon = this._getComponentIcon(key);

        let html = `
            <div class="sync-component-card" data-component="${key}">
                <div class="sync-component-header">
                    <label class="sync-component-toggle">
                        <input 
                            type="checkbox" 
                            class="sync-component-main-checkbox"
                            data-component="${key}"
                            ${isEnabled}
                        />
                        <span class="sync-component-icon">${icon}</span>
                        <span class="sync-component-title">${component.label}</span>
                    </label>
                </div>
                
                <div class="sync-component-description">
                    ${component.description || ''}
                </div>
        `;

        // Opciones del componente
        if (component.options && Object.keys(component.options).length > 0) {
            html += '<div class="sync-component-options">';
            
            for (const [optKey, option] of Object.entries(component.options)) {
                const isOptEnabled = option.enabled ? 'checked' : '';
                html += `
                    <label class="sync-component-option">
                        <input 
                            type="checkbox" 
                            class="sync-component-sub-checkbox"
                            data-component="${key}"
                            data-option="${optKey}"
                            ${isOptEnabled}
                        />
                        <span>${option.label}</span>
                    </label>
                `;
            }
            
            html += '</div>';
        }

        html += `</div>`;

        return html;
    }

    /**
     * Obtener icono para componente
     * 
     * @private
     * @param {string} key Clave del componente
     * @returns {string} Emoji del icono
     */
    _getComponentIcon(key) {
        const icons = {
            content: '📝',
            configuration: '⚙️',
            users: '👥',
            taxonomies: '🏷️',
            comments: '💬',
            exclusions: '🗑️'
        };

        return icons[key] || '📦';
    }

    /**
     * Vincular eventos
     * 
     * @private
     */
    _bindEvents() {
        // Checkbox principal de componente
        this.container.querySelectorAll('.sync-component-main-checkbox').forEach(checkbox => {
            checkbox.addEventListener('change', (e) => {
                const component = e.target.dataset.component;
                const enabled = e.target.checked;
                
                this._toggleComponent(component, enabled);
                this.updateSummary();
                
                if (this.config.onUpdate) {
                    this.config.onUpdate(this.getSelectedComponents());
                }
            });
        });

        // Sub-checkboxes
        this.container.querySelectorAll('.sync-component-sub-checkbox').forEach(checkbox => {
            checkbox.addEventListener('change', (e) => {
                const component = e.target.dataset.component;
                const option = e.target.dataset.option;
                const enabled = e.target.checked;
                
                this._toggleOption(component, option, enabled);
                this.updateSummary();
                
                if (this.config.onUpdate) {
                    this.config.onUpdate(this.getSelectedComponents());
                }
            });
        });
    }

    /**
     * Alternar componente completo
     * 
     * @private
     * @param {string} component Clave del componente
     * @param {boolean} enabled Habilitado/deshabilitado
     */
    _toggleComponent(component, enabled) {
        if (!this.selectedComponents[component]) return;

        this.selectedComponents[component].enabled = enabled;

        // También alternar todas las sub-opciones
        const card = this.container.querySelector(`.sync-component-card[data-component="${component}"]`);
        if (card) {
            card.querySelectorAll('.sync-component-sub-checkbox').forEach(sub => {
                sub.disabled = !enabled;
                if (!enabled) {
                    sub.checked = false;
                    this._toggleOption(component, sub.dataset.option, false);
                }
            });
        }
    }

    /**
     * Alternar opción específica
     * 
     * @private
     * @param {string} component Clave del componente
     * @param {string} option Clave de la opción
     * @param {boolean} enabled Habilitado/deshabilitado
     */
    _toggleOption(component, option, enabled) {
        if (!this.selectedComponents[component] || !this.selectedComponents[component].options) return;

        if (this.selectedComponents[component].options[option]) {
            this.selectedComponents[component].options[option].enabled = enabled;
        }
    }

    /**
     * Actualizar resumen de sincronización
     */
    async updateSummary() {
        const summaryContainer = document.getElementById('sync-components-summary');
        if (!summaryContainer) return;

        // Mostrar loading
        summaryContainer.innerHTML = '<div class="sync-summary-loading">⏳ Calculando...</div>';

        try {
            const response = await fetch(srayWpcDbSync.ajaxUrl, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded',
                },
                body: new URLSearchParams({
                    action: 'sray_wpc_db_sync_get_sync_summary',
                    nonce: srayWpcDbSync.nonce,
                    components: JSON.stringify(this.selectedComponents)
                })
            });

            const data = await response.json();

            if (!data.success) {
                throw new Error(data.data || 'Failed to get summary');
            }

            this._renderSummary(data.data);

        } catch (error) {
            console.error('[ComponentsManager] Summary error:', error);
            summaryContainer.innerHTML = '<div class="sync-summary-error">❌ Error al calcular resumen</div>';
        }
    }

    /**
     * Renderizar resumen
     * 
     * @private
     * @param {Object} summary Datos del resumen
     */
    _renderSummary(summary) {
        const summaryContainer = document.getElementById('sync-components-summary');
        if (!summaryContainer) return;

        let html = `
            <div class="sync-summary-content">
                <h4>📊 Resumen de Sincronización</h4>
                
                <div class="sync-summary-stats">
                    <div class="sync-summary-stat">
                        <span class="stat-label">Tablas:</span>
                        <span class="stat-value">${summary.tables.length}</span>
                    </div>
                    <div class="sync-summary-stat">
                        <span class="stat-label">Filas estimadas:</span>
                        <span class="stat-value">${summary.estimated_rows.toLocaleString()}</span>
                    </div>
                    <div class="sync-summary-stat">
                        <span class="stat-label">Tamaño estimado:</span>
                        <span class="stat-value">${summary.estimated_size_formatted}</span>
                    </div>
                    <div class="sync-summary-stat">
                        <span class="stat-label">Tiempo estimado:</span>
                        <span class="stat-value">${summary.estimated_time}</span>
                    </div>
                </div>
        `;

        if (summary.components_summary && Object.keys(summary.components_summary).length > 0) {
            html += '<div class="sync-summary-details"><h5>Detalles por Componente:</h5><ul>';
            
            for (const [key, item] of Object.entries(summary.components_summary)) {
                html += `<li><strong>${item.label}:</strong> ${item.count.toLocaleString()} elementos</li>`;
            }
            
            html += '</ul></div>';
        }

        html += `</div>`;

        summaryContainer.innerHTML = html;
    }

    /**
     * Obtener componentes seleccionados
     * 
     * @returns {Object} Componentes seleccionados
     */
    getSelectedComponents() {
        return this.selectedComponents;
    }

    /**
     * Mostrar error
     * 
     * @private
     * @param {string} message Mensaje de error
     */
    _showError(message) {
        if (this.container) {
            this.container.innerHTML = `
                <div class="notice notice-error">
                    <p><strong>Error:</strong> ${message}</p>
                </div>
            `;
        }
    }

    /**
     * Traducir texto (helper simple)
     * 
     * @private
     * @param {string} text Texto a traducir
     * @returns {string} Texto traducido
     */
    _translate(text) {
        // Por ahora retorna el texto tal cual
        // Se puede extender con traducciones reales
        return text;
    }
}

// Exportar para uso global
window.SyncComponentsManager = SyncComponentsManager;
