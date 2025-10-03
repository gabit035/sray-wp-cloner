<?php
/**
 * Sync AJAX Handler
 * 
 * Maneja todas las peticiones AJAX relacionadas con sincronización.
 * Endpoints: start_sync, get_sync_status, cancel_sync
 * 
 * @package SrayWpCloner
 * @subpackage DatabaseSync\Ajax
 */

namespace SrayWpCloner\Modules\DatabaseSync\Ajax;

use SrayWpCloner\Core\Container;
use SrayWpCloner\Modules\DatabaseSync\Services\SyncOrchestrator;

class SyncAjaxHandler {
    
    /** @var Container */
    private $container;
    
    /** @var SyncOrchestrator */
    private $orchestrator;
    
    /**
     * Constructor
     * 
     * @param Container $container
     */
    public function __construct(Container $container) {
        $this->container = $container;
        $this->orchestrator = new SyncOrchestrator($container);
    }
    
    /**
     * Registrar hooks AJAX
     */
    public function register(): void {
        add_action('wp_ajax_sray_wpc_db_sync_start_sync', [$this, 'handleStartSync']);
        add_action('wp_ajax_sray_wpc_db_sync_get_sync_status', [$this, 'handleGetStatus']);
        add_action('wp_ajax_sray_wpc_db_sync_cancel_sync', [$this, 'handleCancelSync']);
    }
    
    /**
     * Handler: Iniciar sincronización
     */
    public function handleStartSync(): void {
        // Verificar nonce
        if (!$this->verifyNonce('start_sync')) {
            wp_send_json_error('Invalid nonce', 403);
        }
        
        // Verificar permisos
        if (!current_user_can('manage_options')) {
            wp_send_json_error('Insufficient permissions', 403);
        }
        
        // Obtener y validar parámetros
        $params = $this->getParams([
            'connection_id' => 'int',
            'direction' => 'string',
            'tables' => 'array',
            'backup_first' => 'bool',
            'update_urls' => 'bool',
        ]);
        
        if (is_wp_error($params)) {
            wp_send_json_error($params->get_error_message(), 400);
        }
        
        // Si no se especificaron tablas, obtener todas las de WordPress
        if (empty($params['tables'])) {
            global $wpdb;
            $params['tables'] = $wpdb->get_col("SHOW TABLES");
        }
        
        // Dirección por defecto: push
        if (empty($params['direction'])) {
            $params['direction'] = 'push';
        }
        
        // Ejecutar sincronización (en background)
        $result = $this->orchestrator->execute($params);
        
        if (is_wp_error($result)) {
            wp_send_json_error([
                'message' => $result->get_error_message(),
                'code' => $result->get_error_code(),
            ], 500);
        }
        
        wp_send_json_success([
            'message' => 'Synchronization started',
            'sync_id' => $result['sync_id'],
            'data' => $result,
        ]);
    }
    
    /**
     * Handler: Obtener estado de sincronización
     */
    public function handleGetStatus(): void {
        // Verificar nonce
        if (!$this->verifyNonce('get_status')) {
            wp_send_json_error('Invalid nonce', 403);
        }
        
        // Verificar permisos
        if (!current_user_can('manage_options')) {
            wp_send_json_error('Insufficient permissions', 403);
        }
        
        // Obtener sync_id
        $syncId = isset($_POST['sync_id']) ? sanitize_text_field($_POST['sync_id']) : '';
        
        if (empty($syncId)) {
            wp_send_json_error('Sync ID is required', 400);
        }
        
        // Obtener ProgressTracker directamente para tener más control
        $progressTracker = $this->container->get('database_sync.progress_tracker');
        
        // Obtener estado con clearNewLogs=true para obtener solo logs nuevos
        $status = $progressTracker->get($syncId, true);
        
        if (!$status) {
            wp_send_json_error('Sync not found', 404);
        }
        
        // Asegurar que new_logs siempre sea un array (incluso vacío)
        if (!isset($status['new_logs'])) {
            $status['new_logs'] = [];
        }
        
        // Formatear tiempos para ser más legibles
        $status['elapsed_time_formatted'] = $this->formatTime($status['elapsed_time'] ?? 0);
        $status['estimated_remaining_formatted'] = $this->formatTime($status['estimated_remaining'] ?? 0);
        
        wp_send_json_success($status);
    }
    
    /**
     * Handler: Cancelar sincronización
     */
    public function handleCancelSync(): void {
        // Verificar nonce
        if (!$this->verifyNonce('cancel_sync')) {
            wp_send_json_error('Invalid nonce', 403);
        }
        
        // Verificar permisos
        if (!current_user_can('manage_options')) {
            wp_send_json_error('Insufficient permissions', 403);
        }
        
        // Obtener sync_id
        $syncId = isset($_POST['sync_id']) ? sanitize_text_field($_POST['sync_id']) : '';
        
        if (empty($syncId)) {
            wp_send_json_error('Sync ID is required', 400);
        }
        
        // TODO: Implementar cancelación real
        // Por ahora solo limpiamos el progreso
        $progressTracker = new \SrayWpCloner\Modules\DatabaseSync\Services\ProgressTracker();
        $progressTracker->fail($syncId, 'Cancelled by user');
        
        wp_send_json_success([
            'message' => 'Sync cancelled',
        ]);
    }
    
    /**
     * Verificar nonce
     * 
     * @param string $action Acción (no usado, mantenido por compatibilidad)
     * @return bool
     */
    private function verifyNonce(string $action = ''): bool {
        $nonce = isset($_POST['nonce']) ? $_POST['nonce'] : '';
        // Usar nonce genérico consistente con el JS
        return wp_verify_nonce($nonce, 'sray_wpc_db_sync');
    }
    
    /**
     * Obtener y sanitizar parámetros
     * 
     * @param array $schema Schema de parámetros
     * @return array|\WP_Error
     */
    private function getParams(array $schema) {
        $params = [];
        
        foreach ($schema as $key => $type) {
            $value = isset($_POST[$key]) ? $_POST[$key] : null;
            
            // Sanitizar según tipo
            switch ($type) {
                case 'int':
                    $params[$key] = $value !== null ? intval($value) : null;
                    break;
                    
                case 'string':
                    $params[$key] = $value !== null ? sanitize_text_field($value) : null;
                    break;
                    
                case 'bool':
                    $params[$key] = isset($_POST[$key]) && $_POST[$key];
                    break;
                    
                case 'array':
                    if (is_array($value)) {
                        $params[$key] = array_map('sanitize_text_field', $value);
                    } else {
                        $params[$key] = [];
                    }
                    break;
            }
        }
        
        return $params;
    }
    
    /**
     * Formatear segundos a tiempo legible
     * 
     * @param int $seconds Segundos
     * @return string
     */
    private function formatTime(int $seconds): string {
        if ($seconds < 60) {
            return $seconds . 's';
        } else if ($seconds < 3600) {
            $minutes = floor($seconds / 60);
            $secs = $seconds % 60;
            return $minutes . 'm ' . $secs . 's';
        } else {
            $hours = floor($seconds / 3600);
            $minutes = floor(($seconds % 3600) / 60);
            return $hours . 'h ' . $minutes . 'm';
        }
    }
}
