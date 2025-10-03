/**
 * Database Sync - API Client
 * 
 * Cliente AJAX modular para comunicarse con el backend.
 * Maneja todas las llamadas HTTP y errores de conexión.
 * 
 * @package SRayWPCloner
 * @subpackage DatabaseSync
 * @since 1.0.0
 */

class SyncApiClient {
    constructor() {
        this.ajaxUrl = window.srayWpcDbSync?.ajaxUrl || '/wp-admin/admin-ajax.php';
        this.nonce = window.srayWpcDbSync?.nonce || '';
    }

    /**
     * Inicia la sincronización
     * 
     * @param {number} connectionId - ID de la conexión remota
     * @param {Object} options - Opciones de sincronización
     * @returns {Promise<Object>}
     */
    async startSync(connectionId, options = {}) {
        return this._request('start_sync', {
            connection_id: connectionId,
            options: options
        });
    }

    /**
     * Obtiene el estado actual de la sincronización
     * 
     * @param {string} syncId - ID de la sincronización
     * @returns {Promise<Object>}
     */
    async getStatus(syncId) {
        return this._request('get_sync_status', {
            sync_id: syncId
        });
    }

    /**
     * Cancela una sincronización en progreso
     * 
     * @param {string} syncId - ID de la sincronización
     * @returns {Promise<Object>}
     */
    async cancelSync(syncId) {
        return this._request('cancel_sync', {
            sync_id: syncId
        });
    }

    /**
     * Realiza una petición AJAX genérica
     * 
     * @private
     * @param {string} action - Nombre de la acción AJAX
     * @param {Object} data - Datos a enviar
     * @returns {Promise<Object>}
     */
    async _request(action, data = {}) {
        try {
            const response = await fetch(this.ajaxUrl, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded',
                },
                body: new URLSearchParams({
                    action: `sray_wpc_db_sync_${action}`,
                    nonce: this.nonce,
                    ...data
                })
            });

            if (!response.ok) {
                throw new Error(`HTTP ${response.status}: ${response.statusText}`);
            }

            const result = await response.json();

            if (!result.success) {
                throw new Error(result.data?.message || 'Error desconocido');
            }

            return result.data;

        } catch (error) {
            console.error(`[SyncAPI] Error en ${action}:`, error);
            throw error;
        }
    }

    /**
     * Valida que el cliente tenga nonce válido
     * 
     * @returns {boolean}
     */
    hasValidNonce() {
        return this.nonce && this.nonce.length > 0;
    }
}

// Exportar para uso global
window.SyncApiClient = SyncApiClient;
