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
        
        // Nuevos endpoints para componentes y URLs
        add_action('wp_ajax_sray_wpc_db_sync_get_components', [$this, 'handleGetComponents']);
        add_action('wp_ajax_sray_wpc_db_sync_get_sync_summary', [$this, 'handleGetSyncSummary']);
        add_action('wp_ajax_sray_wpc_db_sync_validate_urls', [$this, 'handleValidateUrls']);
        add_action('wp_ajax_sray_wpc_db_sync_preview_replacements', [$this, 'handlePreviewReplacements']);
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
            'components' => 'array',
            'backup_first' => 'bool',
            'update_urls' => 'bool',
        ]);
        
        if (is_wp_error($params)) {
            wp_send_json_error($params->get_error_message(), 400);
        }
        
        // NUEVO: Procesar componentes si se especificaron
        if (!empty($params['components']) && empty($params['tables'])) {
            $componentsManager = $this->container->get('database_sync.components_manager');
            
            // Validar componentes
            $validation = $componentsManager->validateComponents($params['components']);
            if (is_wp_error($validation)) {
                wp_send_json_error($validation->get_error_message(), 400);
            }
            
            // Convertir componentes a tablas
            $params['tables'] = $componentsManager->getTablesToSync($params['components']);
            
            // Obtener filtros de exportación
            $params['export_filters'] = $componentsManager->getExportFilters($params['components']);
            
            // Log para debug
            error_log('[SyncAjaxHandler] Componentes procesados: ' . count($params['tables']) . ' tablas');
            error_log('[SyncAjaxHandler] Tablas: ' . implode(', ', $params['tables']));
        }
        
        // Si no se especificaron tablas NI componentes, obtener todas las de WordPress
        if (empty($params['tables'])) {
            global $wpdb;
            $params['tables'] = $wpdb->get_col("SHOW TABLES");
            error_log('[SyncAjaxHandler] No se especificaron tablas ni componentes, usando todas: ' . count($params['tables']));
        }
        
        // Dirección por defecto: push
        if (empty($params['direction'])) {
            $params['direction'] = 'push';
        }
        
        // Log información de sincronización
        error_log(sprintf(
            '[SyncAjaxHandler] Iniciando sync - Dirección: %s, Tablas: %d, Connection: %d',
            $params['direction'],
            count($params['tables']),
            $params['connection_id']
        ));
        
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
            'tables_count' => count($params['tables']),
            'components_used' => !empty($params['components']),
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
                    } elseif (is_string($value)) {
                        // Si es un string, intentar decodificar JSON
                        $decoded = json_decode(stripslashes($value), true);
                        if (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) {
                            $params[$key] = $decoded;
                        } else {
                            $params[$key] = [];
                        }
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
    
    /**
     * Handler: Obtener componentes disponibles
     */
    public function handleGetComponents(): void {
        // Verificar nonce
        if (!$this->verifyNonce('get_components')) {
            wp_send_json_error('Invalid nonce', 403);
        }
        
        // Verificar permisos
        if (!current_user_can('manage_options')) {
            wp_send_json_error('Insufficient permissions', 403);
        }
        
        $componentsManager = $this->container->get('database_sync.components_manager');
        $components = \SrayWpCloner\Modules\DatabaseSync\Services\SyncComponentsManager::getDefaultComponents();
        
        wp_send_json_success($components);
    }
    
    /**
     * Handler: Obtener resumen de sincronización
     */
    public function handleGetSyncSummary(): void {
        // Verificar nonce
        if (!$this->verifyNonce('get_summary')) {
            wp_send_json_error('Invalid nonce', 403);
        }
        
        // Verificar permisos
        if (!current_user_can('manage_options')) {
            wp_send_json_error('Insufficient permissions', 403);
        }
        
        // Obtener componentes del POST y decodificar JSON
        $componentsRaw = isset($_POST['components']) ? $_POST['components'] : '';
        
        // Log para debugging
        error_log('[SyncAjaxHandler][GetSummary] Raw components: ' . substr($componentsRaw, 0, 200));
        
        if (empty($componentsRaw)) {
            wp_send_json_error('No components provided', 400);
        }
        
        // Decodificar JSON
        $components = json_decode(stripslashes($componentsRaw), true);
        
        if (json_last_error() !== JSON_ERROR_NONE) {
            error_log('[SyncAjaxHandler][GetSummary] JSON decode error: ' . json_last_error_msg());
            wp_send_json_error('Invalid JSON in components: ' . json_last_error_msg(), 400);
        }
        
        if (!is_array($components)) {
            error_log('[SyncAjaxHandler][GetSummary] Components is not an array after decode');
            wp_send_json_error('Components must be an array', 400);
        }
        
        error_log('[SyncAjaxHandler][GetSummary] Decoded components: ' . print_r(array_keys($components), true));
        
        try {
            $componentsManager = $this->container->get('database_sync.components_manager');
            $summary = $componentsManager->getSyncSummary($components);
            
            error_log('[SyncAjaxHandler][GetSummary] Summary generated - Tables: ' . count($summary['tables']) . ', Rows: ' . $summary['estimated_rows']);
            
            // Formatear tamaño
            $summary['estimated_size_formatted'] = size_format($summary['estimated_size']);
            
            // Estimar tiempo (1 segundo por cada 1000 filas)
            $estimatedSeconds = ceil($summary['estimated_rows'] / 1000);
            $summary['estimated_time'] = $this->formatTime($estimatedSeconds);
            
            wp_send_json_success($summary);
            
        } catch (\Exception $e) {
            error_log('[SyncAjaxHandler][GetSummary] Exception: ' . $e->getMessage());
            wp_send_json_error($e->getMessage(), 500);
        }
    }
    
    /**
     * Handler: Validar reglas de URLs
     */
    public function handleValidateUrls(): void {
        // Verificar nonce
        if (!$this->verifyNonce('validate_urls')) {
            wp_send_json_error('Invalid nonce', 403);
        }
        
        // Verificar permisos
        if (!current_user_can('manage_options')) {
            wp_send_json_error('Insufficient permissions', 403);
        }
        
        // Obtener configuración de URLs
        $replacements = isset($_POST['replacements']) ? $_POST['replacements'] : [];
        
        try {
            $urlManager = $this->container->get('database_sync.url_replacement');
            $validation = $urlManager->validateReplacements($replacements);
            
            if (is_wp_error($validation)) {
                wp_send_json_error($validation->get_error_message(), 400);
            }
            
            wp_send_json_success(['valid' => true]);
            
        } catch (\Exception $e) {
            wp_send_json_error($e->getMessage(), 500);
        }
    }
    
    /**
     * Handler: Vista previa de reemplazos
     */
    public function handlePreviewReplacements(): void {
        // Verificar nonce
        if (!$this->verifyNonce('preview_replacements')) {
            wp_send_json_error('Invalid nonce', 403);
        }
        
        // Verificar permisos
        if (!current_user_can('manage_options')) {
            wp_send_json_error('Insufficient permissions', 403);
        }
        
        // Obtener configuración
        $replacements = isset($_POST['replacements']) ? $_POST['replacements'] : [];
        
        try {
            global $wpdb;
            
            // Obtener contenido de muestra de la base de datos
            $sampleContent = '';
            
            // Sample de posts
            $posts = $wpdb->get_results(
                "SELECT post_content FROM {$wpdb->posts} 
                WHERE post_status = 'publish' 
                AND post_type IN ('post', 'page')
                LIMIT 5"
            );
            
            foreach ($posts as $post) {
                $sampleContent .= $post->post_content . "\n";
            }
            
            // Sample de opciones
            $options = $wpdb->get_results(
                "SELECT option_value FROM {$wpdb->options} 
                WHERE option_name IN ('siteurl', 'home', 'upload_url_path')"
            );
            
            foreach ($options as $option) {
                $sampleContent .= $option->option_value . "\n";
            }
            
            $urlManager = $this->container->get('database_sync.url_replacement');
            $preview = $urlManager->previewReplacements($sampleContent, $replacements, 5);
            
            wp_send_json_success([
                'examples' => $preview,
                'sample_analyzed' => strlen($sampleContent) . ' bytes',
            ]);
            
        } catch (\Exception $e) {
            wp_send_json_error($e->getMessage(), 500);
        }
    }
}
