<?php
/**
 * Connection Manager Service
 * 
 * Gestor principal de conexiones remotas.
 * Administra el CRUD de conexiones y su estado.
 * 
 * @package SrayWpCloner
 * @subpackage Modules\RemoteConnection\Services
 */

namespace SrayWpCloner\Modules\RemoteConnection\Services;

use SrayWpCloner\Core\Container;
use WP_Error;

/**
 * Gestor de conexiones remotas
 */
class ConnectionManager {
    
    /** @var Container */
    private $container;
    
    /** @var string Nombre de la tabla */
    private $table;
    
    /**
     * Constructor
     * 
     * @param Container $container
     */
    public function __construct(Container $container) {
        $this->container = $container;
        
        global $wpdb;
        $this->table = $wpdb->prefix . 'sray_wpc_connections';
    }
    
    /**
     * Crear nueva conexión
     * 
     * @param array $data Datos de la conexión
     * @return array|WP_Error Conexión creada o error
     */
    public function create(array $data) {
        global $wpdb;
        
        try {
            // Validar datos requeridos
            $validation = $this->validateConnectionData($data);
            if (is_wp_error($validation)) {
                return $validation;
            }
            
            // Encriptar API key
            $encryption = $this->container->get('remote.encryption');
            $encryptedApiKey = $encryption->encrypt($data['api_key']);
            
            // Preparar datos para insertar
            $insertData = [
                'name' => sanitize_text_field($data['name']),
                'url' => esc_url_raw($data['url']),
                'api_key' => $encryptedApiKey,
                'status' => 'pending',
                'created_at' => current_time('mysql'),
                'created_by' => get_current_user_id(),
            ];
            
            // Insertar en base de datos
            $result = $wpdb->insert(
                $this->table,
                $insertData,
                ['%s', '%s', '%s', '%s', '%s', '%d']
            );
            
            if ($result === false) {
                throw new \Exception('Failed to insert connection into database');
            }
            
            $connectionId = $wpdb->insert_id;
            
            $this->log("Connection created: {$data['name']} (ID: {$connectionId})", 'info');
            
            // Retornar conexión completa
            return $this->get($connectionId);
            
        } catch (\Exception $e) {
            $this->log('Error creating connection: ' . $e->getMessage(), 'error');
            return new WP_Error('create_error', $e->getMessage());
        }
    }
    
    /**
     * Obtener conexión por ID
     * 
     * @param int $id ID de la conexión
     * @param bool $decrypt Si se debe desencriptar la API key
     * @return array|null
     */
    public function get(int $id, bool $decrypt = false): ?array {
        global $wpdb;
        
        $connection = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$this->table} WHERE id = %d",
            $id
        ), ARRAY_A);
        
        if (!$connection) {
            return null;
        }
        
        // Desencriptar API key si se solicita
        if ($decrypt && !empty($connection['api_key'])) {
            try {
                $encryption = $this->container->get('remote.encryption');
                $connection['api_key_decrypted'] = $encryption->decrypt($connection['api_key']);
            } catch (\Exception $e) {
                $this->log('Error decrypting API key: ' . $e->getMessage(), 'error');
            }
        }
        
        // No exponer la API key encriptada
        if (!$decrypt) {
            unset($connection['api_key']);
        }
        
        return $connection;
    }
    
    /**
     * Listar todas las conexiones
     * 
     * @param array $args Argumentos de filtrado
     * @return array
     */
    public function list(array $args = []): array {
        global $wpdb;
        
        $where = '1=1';
        $values = [];
        
        if (!empty($args['status'])) {
            $where .= ' AND status = %s';
            $values[] = $args['status'];
        }
        
        $query = "SELECT * FROM {$this->table} WHERE {$where} ORDER BY created_at DESC";
        
        if (!empty($values)) {
            $query = $wpdb->prepare($query, $values);
        }
        
        $connections = $wpdb->get_results($query, ARRAY_A) ?: [];
        
        // No exponer API keys encriptadas
        foreach ($connections as &$connection) {
            unset($connection['api_key']);
        }
        
        return $connections;
    }
    
    /**
     * Actualizar conexión
     * 
     * @param int $id ID de la conexión
     * @param array $data Datos a actualizar
     * @return bool|WP_Error
     */
    public function update(int $id, array $data) {
        global $wpdb;
        
        try {
            $updateData = [];
            $formats = [];
            
            // Campos permitidos para actualizar
            $allowedFields = ['name', 'url', 'api_key', 'status'];
            
            foreach ($allowedFields as $field) {
                if (isset($data[$field])) {
                    if ($field === 'api_key') {
                        // Encriptar nueva API key
                        $encryption = $this->container->get('remote.encryption');
                        $updateData[$field] = $encryption->encrypt($data[$field]);
                    } elseif ($field === 'url') {
                        $updateData[$field] = esc_url_raw($data[$field]);
                    } else {
                        $updateData[$field] = sanitize_text_field($data[$field]);
                    }
                    $formats[] = '%s';
                }
            }
            
            if (empty($updateData)) {
                return new WP_Error('no_data', __('No data to update', 'sray-wp-cloner'));
            }
            
            $result = $wpdb->update(
                $this->table,
                $updateData,
                ['id' => $id],
                $formats,
                ['%d']
            );
            
            if ($result === false) {
                throw new \Exception('Failed to update connection');
            }
            
            $this->log("Connection updated: ID {$id}", 'info');
            
            return true;
            
        } catch (\Exception $e) {
            $this->log('Error updating connection: ' . $e->getMessage(), 'error');
            return new WP_Error('update_error', $e->getMessage());
        }
    }
    
    /**
     * Eliminar conexión
     * 
     * @param int $id ID de la conexión
     * @return bool|WP_Error
     */
    public function delete(int $id) {
        global $wpdb;
        
        try {
            $result = $wpdb->delete(
                $this->table,
                ['id' => $id],
                ['%d']
            );
            
            if ($result === false) {
                throw new \Exception('Failed to delete connection');
            }
            
            $this->log("Connection deleted: ID {$id}", 'info');
            
            return true;
            
        } catch (\Exception $e) {
            $this->log('Error deleting connection: ' . $e->getMessage(), 'error');
            return new WP_Error('delete_error', $e->getMessage());
        }
    }
    
    /**
     * Actualizar estado de conexión
     * 
     * @param int $id ID de la conexión
     * @param string $status Nuevo estado (active|error|pending)
     * @param string $message Mensaje opcional
     * @return bool
     */
    public function updateStatus(int $id, string $status, string $message = ''): bool {
        global $wpdb;
        
        $updateData = [
            'status' => $status,
            'last_checked' => current_time('mysql'),
        ];
        
        if (!empty($message)) {
            $updateData['last_error'] = $message;
        }
        
        $result = $wpdb->update(
            $this->table,
            $updateData,
            ['id' => $id],
            ['%s', '%s', '%s'],
            ['%d']
        );
        
        $this->log("Connection status updated: ID {$id} -> {$status}", 'info');
        
        return $result !== false;
    }
    
    /**
     * Test de conexión
     * 
     * @param int $id ID de la conexión
     * @return array Resultado del test
     */
    public function testConnection(int $id): array {
        $connection = $this->get($id, true);
        
        if (!$connection) {
            return [
                'success' => false,
                'error' => __('Connection not found', 'sray-wp-cloner')
            ];
        }
        
        try {
            $apiClient = $this->container->get('remote.api_client');
            
            // Medir tiempo de inicio
            $start_time = microtime(true);
            
            $result = $apiClient->testConnection(
                $connection['url'],
                $connection['api_key_decrypted']
            );
            
            // Calcular latencia
            $elapsed_ms = round((microtime(true) - $start_time) * 1000);
            
            // Agregar información de latencia al resultado
            if ($result['success']) {
                $result['elapsed_ms'] = $elapsed_ms;
                $result['data'] = $result['data'] ?? [];
                $result['data']['latency_ms'] = $elapsed_ms;
            }
            
            // Actualizar estado según resultado
            if ($result['success']) {
                $this->updateStatus($id, 'active');
            } else {
                $this->updateStatus($id, 'error', $result['error'] ?? 'Unknown error');
            }
            
            return $result;
            
        } catch (\Exception $e) {
            $this->updateStatus($id, 'error', $e->getMessage());
            
            return [
                'success' => false,
                'error' => $e->getMessage()
            ];
        }
    }
    
    /**
     * Validar datos de conexión
     * 
     * @param array $data
     * @return bool|WP_Error
     */
    private function validateConnectionData(array $data) {
        if (empty($data['name'])) {
            return new WP_Error('invalid_name', __('Connection name is required', 'sray-wp-cloner'));
        }
        
        if (empty($data['url']) || !filter_var($data['url'], FILTER_VALIDATE_URL)) {
            return new WP_Error('invalid_url', __('Valid URL is required', 'sray-wp-cloner'));
        }
        
        if (empty($data['api_key'])) {
            return new WP_Error('invalid_api_key', __('API key is required', 'sray-wp-cloner'));
        }
        
        return true;
    }
    
    /**
     * Log de mensajes
     * 
     * @param string $message
     * @param string $level
     */
    private function log(string $message, string $level = 'info'): void {
        if ($this->container->has('logger')) {
            $logger = $this->container->get('logger');
            $logger->log($level, '[ConnectionManager] ' . $message);
        }
    }
}
