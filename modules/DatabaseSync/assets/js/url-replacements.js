/**
 * URL Replacements Manager - Frontend
 * 
 * Gestiona la UI para configurar reemplazos de URLs
 * 
 * @package SRayWPCloner
 * @subpackage DatabaseSync
 */

class URLReplacementsManager {
    constructor(options = {}) {
        this.config = {
            containerId: options.containerId || 'url-replacements-container',
            onUpdate: options.onUpdate || null,
            ...options
        };

        this.container = document.getElementById(this.config.containerId);
        this.replacements = {
            enabled: false,
            rules: [],
            scope: {},
            options: {
                case_sensitive: false,
                update_guid: false,
                backup_before: true
            }
        };

        if (this.container) {
            this._init();
        }
    }

    /**
     * Inicializar gestor de URLs
     * 
     * @private
     */
    _init() {
        this.render();
        this._bindEvents();
        
        // Auto-detectar URLs para el primer reemplazo
        this._detectUrls();
    }

    /**
     * Auto-detectar URLs actual y remota
     * 
     * @private
     */
    _detectUrls() {
        // URL local actual (del sitio actual)
        const currentUrl = window.location.origin;
        
        // Agregar regla automática si no hay reglas
        if (this.replacements.rules.length === 0) {
            this.addRule({
                old_value: currentUrl,
                new_value: '',
                type: 'url',
                auto_generated: true,
                enabled: true
            });
        }
    }

    /**
     * Renderizar UI
     */
    render() {
        if (!this.container) return;

        let html = `
            <div class="url-replacements-wrapper">
                <div class="url-replacements-header">
                    <label class="url-replacements-toggle">
                        <input 
                            type="checkbox" 
                            id="url-replacements-enabled"
                            ${this.replacements.enabled ? 'checked' : ''}
                        />
                        <span class="toggle-label">
                            <strong>🔗 Actualizar URLs automáticamente</strong>
                        </span>
                    </label>
                    <p class="description">
                        Reemplaza URLs en el contenido durante la sincronización
                    </p>
                </div>

                <div class="url-replacements-content" id="url-replacements-content" style="${this.replacements.enabled ? '' : 'display:none'}">
                    
                    <!-- Reglas de Reemplazo -->
                    <div class="url-rules-section">
                        <div class="url-rules-header">
                            <h4>Reglas de Reemplazo</h4>
                            <button type="button" class="button" id="add-url-rule">
                                <span class="dashicons dashicons-plus-alt2"></span>
                                Agregar Regla
                            </button>
                        </div>
                        
                        <div class="url-rules-list" id="url-rules-list">
                            ${this._renderRules()}
                        </div>
                    </div>

                    <!-- Alcance del Reemplazo -->
                    <div class="url-scope-section">
                        <h4>Alcance del Reemplazo</h4>
                        <p class="description">Selecciona dónde aplicar los reemplazos</p>
                        
                        <div class="url-scope-options">
                            ${this._renderScopeOptions()}
                        </div>
                    </div>

                    <!-- Opciones Adicionales -->
                    <div class="url-options-section">
                        <h4>Opciones Adicionales</h4>
                        
                        <label>
                            <input 
                                type="checkbox" 
                                class="url-option-checkbox"
                                data-option="case_sensitive"
                                ${this.replacements.options.case_sensitive ? 'checked' : ''}
                            />
                            Distinguir mayúsculas/minúsculas
                        </label>
                        
                        <label>
                            <input 
                                type="checkbox" 
                                class="url-option-checkbox"
                                data-option="update_guid"
                                ${this.replacements.options.update_guid ? 'checked' : ''}
                            />
                            Actualizar GUID (no recomendado)
                            <span class="description">⚠️ El GUID es un identificador permanente y no se recomienda cambiarlo</span>
                        </label>
                    </div>

                    <!-- Vista Previa -->
                    <div class="url-preview-section">
                        <button type="button" class="button" id="preview-url-replacements">
                            <span class="dashicons dashicons-visibility"></span>
                            Vista Previa de Reemplazos
                        </button>
                        <div id="url-preview-results"></div>
                    </div>
                    
                </div>
            </div>
        `;

        this.container.innerHTML = html;
    }

    /**
     * Renderizar lista de reglas
     * 
     * @private
     * @returns {string} HTML de reglas
     */
    _renderRules() {
        if (this.replacements.rules.length === 0) {
            return '<div class="url-rules-empty">No hay reglas configuradas. Haz clic en "Agregar Regla" para comenzar.</div>';
        }

        return this.replacements.rules.map((rule, index) => this._renderRule(rule, index)).join('');
    }

    /**
     * Renderizar una regla individual
     * 
     * @private
     * @param {Object} rule Regla de reemplazo
     * @param {number} index Índice de la regla
     * @returns {string} HTML de la regla
     */
    _renderRule(rule, index) {
        const ruleId = rule.id || `rule_${index}`;
        
        return `
            <div class="url-rule-item" data-rule-id="${ruleId}">
                <div class="url-rule-header">
                    <label>
                        <input 
                            type="checkbox" 
                            class="url-rule-enabled"
                            data-index="${index}"
                            ${rule.enabled ? 'checked' : ''}
                        />
                        <strong>Regla #${index + 1}</strong>
                    </label>
                    <button 
                        type="button" 
                        class="button-link-delete url-rule-delete"
                        data-index="${index}"
                    >
                        <span class="dashicons dashicons-trash"></span>
                    </button>
                </div>
                
                <div class="url-rule-fields">
                    <div class="url-rule-field">
                        <label>URL Original:</label>
                        <input 
                            type="text" 
                            class="widefat url-rule-old"
                            data-index="${index}"
                            value="${this._escapeHtml(rule.old_value)}"
                            placeholder="http://original-site.com"
                        />
                    </div>
                    
                    <div class="url-rule-arrow">→</div>
                    
                    <div class="url-rule-field">
                        <label>URL Nueva:</label>
                        <input 
                            type="text" 
                            class="widefat url-rule-new"
                            data-index="${index}"
                            value="${this._escapeHtml(rule.new_value)}"
                            placeholder="http://new-site.com"
                        />
                    </div>
                </div>
                
                ${rule.auto_generated ? '<div class="url-rule-note">🤖 Regla generada automáticamente</div>' : ''}
            </div>
        `;
    }

    /**
     * Renderizar opciones de alcance
     * 
     * @private
     * @returns {string} HTML de opciones de alcance
     */
    _renderScopeOptions() {
        const defaultScope = {
            post_content: { enabled: true, label: 'Contenido de posts' },
            post_excerpt: { enabled: true, label: 'Extractos' },
            post_meta: { enabled: true, label: 'Custom fields' },
            options: { enabled: true, label: 'Opciones de WordPress' },
            widget_content: { enabled: true, label: 'Contenido de widgets' },
            menu_items: { enabled: true, label: 'URLs en menús' },
        };

        let html = '';
        for (const [key, item] of Object.entries(defaultScope)) {
            const isEnabled = this.replacements.scope[key]?.enabled ?? item.enabled;
            
            html += `
                <label class="url-scope-option">
                    <input 
                        type="checkbox" 
                        class="url-scope-checkbox"
                        data-scope="${key}"
                        ${isEnabled ? 'checked' : ''}
                    />
                    ${item.label}
                </label>
            `;
        }

        return html;
    }

    /**
     * Vincular eventos
     * 
     * @private
     */
    _bindEvents() {
        // Toggle principal
        const enabledCheckbox = document.getElementById('url-replacements-enabled');
        if (enabledCheckbox) {
            enabledCheckbox.addEventListener('change', (e) => {
                this.replacements.enabled = e.target.checked;
                const content = document.getElementById('url-replacements-content');
                if (content) {
                    content.style.display = e.target.checked ? '' : 'none';
                }
                this._notifyUpdate();
            });
        }

        // Agregar regla
        const addButton = document.getElementById('add-url-rule');
        if (addButton) {
            addButton.addEventListener('click', () => {
                this.addRule({
                    old_value: '',
                    new_value: '',
                    type: 'url',
                    enabled: true
                });
            });
        }

        // Preview
        const previewButton = document.getElementById('preview-url-replacements');
        if (previewButton) {
            previewButton.addEventListener('click', () => {
                this.showPreview();
            });
        }

        // Eventos delegados para reglas dinámicas
        this._bindDynamicEvents();
    }

    /**
     * Vincular eventos dinámicos (para elementos que se crean/destruyen)
     * 
     * @private
     */
    _bindDynamicEvents() {
        const rulesList = document.getElementById('url-rules-list');
        if (!rulesList) return;

        // Usar delegación de eventos
        rulesList.addEventListener('change', (e) => {
            const target = e.target;
            
            // Checkbox de enabled
            if (target.classList.contains('url-rule-enabled')) {
                const index = parseInt(target.dataset.index);
                this.replacements.rules[index].enabled = target.checked;
                this._notifyUpdate();
            }
            
            // Input de old_value
            if (target.classList.contains('url-rule-old')) {
                const index = parseInt(target.dataset.index);
                this.replacements.rules[index].old_value = target.value;
                this._notifyUpdate();
            }
            
            // Input de new_value
            if (target.classList.contains('url-rule-new')) {
                const index = parseInt(target.dataset.index);
                this.replacements.rules[index].new_value = target.value;
                this._notifyUpdate();
            }
        });

        // Click en delete
        rulesList.addEventListener('click', (e) => {
            const deleteButton = e.target.closest('.url-rule-delete');
            if (deleteButton) {
                const index = parseInt(deleteButton.dataset.index);
                this.deleteRule(index);
            }
        });

        // Scope checkboxes
        const scopeOptions = this.container.querySelectorAll('.url-scope-checkbox');
        scopeOptions.forEach(checkbox => {
            checkbox.addEventListener('change', (e) => {
                const scope = e.target.dataset.scope;
                if (!this.replacements.scope[scope]) {
                    this.replacements.scope[scope] = {};
                }
                this.replacements.scope[scope].enabled = e.target.checked;
                this._notifyUpdate();
            });
        });

        // Options checkboxes
        const optionCheckboxes = this.container.querySelectorAll('.url-option-checkbox');
        optionCheckboxes.forEach(checkbox => {
            checkbox.addEventListener('change', (e) => {
                const option = e.target.dataset.option;
                this.replacements.options[option] = e.target.checked;
                this._notifyUpdate();
            });
        });
    }

    /**
     * Agregar nueva regla
     * 
     * @param {Object} rule Datos de la regla
     */
    addRule(rule = {}) {
        const newRule = {
            id: rule.id || `rule_${Date.now()}`,
            old_value: rule.old_value || '',
            new_value: rule.new_value || '',
            type: rule.type || 'url',
            enabled: rule.enabled !== false,
            auto_generated: rule.auto_generated || false
        };

        this.replacements.rules.push(newRule);
        
        // Re-renderizar lista de reglas
        const rulesList = document.getElementById('url-rules-list');
        if (rulesList) {
            rulesList.innerHTML = this._renderRules();
            this._bindDynamicEvents();
        }
        
        this._notifyUpdate();
    }

    /**
     * Eliminar regla
     * 
     * @param {number} index Índice de la regla
     */
    deleteRule(index) {
        if (confirm('¿Estás seguro de eliminar esta regla?')) {
            this.replacements.rules.splice(index, 1);
            
            // Re-renderizar
            const rulesList = document.getElementById('url-rules-list');
            if (rulesList) {
                rulesList.innerHTML = this._renderRules();
                this._bindDynamicEvents();
            }
            
            this._notifyUpdate();
        }
    }

    /**
     * Mostrar vista previa de reemplazos
     */
    async showPreview() {
        const previewContainer = document.getElementById('url-preview-results');
        if (!previewContainer) return;

        if (this.replacements.rules.length === 0) {
            previewContainer.innerHTML = '<div class="notice notice-warning inline"><p>No hay reglas para previsualizar</p></div>';
            return;
        }

        previewContainer.innerHTML = '<div class="url-preview-loading">⏳ Cargando vista previa...</div>';

        try {
            const response = await fetch(srayWpcDbSync.ajaxUrl, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded',
                },
                body: new URLSearchParams({
                    action: 'sray_wpc_db_sync_preview_replacements',
                    nonce: srayWpcDbSync.nonce,
                    replacements: JSON.stringify(this.replacements)
                })
            });

            const data = await response.json();

            if (!data.success) {
                throw new Error(data.data || 'Failed to get preview');
            }

            this._renderPreview(data.data);

        } catch (error) {
            console.error('[URLReplacements] Preview error:', error);
            previewContainer.innerHTML = '<div class="notice notice-error inline"><p>Error al generar vista previa</p></div>';
        }
    }

    /**
     * Renderizar vista previa
     * 
     * @private
     * @param {Object} previewData Datos de la vista previa
     */
    _renderPreview(previewData) {
        const previewContainer = document.getElementById('url-preview-results');
        if (!previewContainer) return;

        if (!previewData.examples || previewData.examples.length === 0) {
            previewContainer.innerHTML = '<div class="notice notice-info inline"><p>No se encontraron coincidencias en el contenido de muestra</p></div>';
            return;
        }

        let html = `
            <div class="url-preview-content">
                <h4>Vista Previa de Cambios</h4>
                <p class="description">Muestra de ${previewData.examples.length} reemplazos encontrados</p>
        `;

        previewData.examples.forEach((example, i) => {
            html += `
                <div class="url-preview-example">
                    <div class="preview-rule">Regla: <code>${this._escapeHtml(example.rule)}</code></div>
                    <div class="preview-before">
                        <strong>Antes:</strong>
                        <code>${this._escapeHtml(example.before)}</code>
                    </div>
                    <div class="preview-after">
                        <strong>Después:</strong>
                        <code>${this._escapeHtml(example.after)}</code>
                    </div>
                </div>
            `;
        });

        html += `</div>`;

        previewContainer.innerHTML = html;
    }

    /**
     * Obtener configuración de reemplazos
     * 
     * @returns {Object} Configuración de reemplazos
     */
    getReplacements() {
        return this.replacements;
    }

    /**
     * Notificar actualización
     * 
     * @private
     */
    _notifyUpdate() {
        if (this.config.onUpdate) {
            this.config.onUpdate(this.getReplacements());
        }
    }

    /**
     * Escapar HTML
     * 
     * @private
     * @param {string} text Texto a escapar
     * @returns {string} Texto escapado
     */
    _escapeHtml(text) {
        const div = document.createElement('div');
        div.textContent = text;
        return div.innerHTML;
    }
}

// Exportar para uso global
window.URLReplacementsManager = URLReplacementsManager;
