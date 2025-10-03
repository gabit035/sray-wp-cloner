<?php

namespace SrayWpCloner\Modules\RemoteConnection\Services;

use SrayWpCloner\Core\Container;
use Exception;

/**
 * Gestor de Conexiones Remotas
 * 
 * Maneja el registro, configuración y administración de conexiones
 * con sitios WordPress remotos.
 */
class ConnectionManager {
    
    /**
     * @var Container
     */
    private $container;
    
    /**
     * @var \wpdb
     */
    private $wpdb;
    
    /**
     * @var string Tabla de conexiones
     */
    private $connectionsTable;
    
    /**
     * @var array Cache de conexiones
     */
    private $cache = [];
    
    /**
     * Constructor
     * 
     * @param Container $container
     */
    public function __construct(Container $container) {
        global $wpdb;
        $this->container = $container;
        $this->wpdb = $wpdb;
        $this->connectionsTable = $wpdb->prefix . 'sray_wpc_remote_connections';
    }
    
    /**
     * Guardar una conexión
     * 
     * @param array $data
     * @return int ID de la conexión
     * @throws Exception
     */
    public function saveConnection(array $data): int {
        // Validar datos requeridos
        if (empty($data['name']) || empty($data['url']) || empty($data['api_key'])) {
            throw new Exception('Name, URL and API key are required');
        }
        
        // Verificar si ya existe una conexión con ese nombre
        $existing = $this->getConnectionByName($data['name']);
        
        if ($existing && (!isset($data['id']) || $existing['id'] != $data['id'])) {
            throw new Exception('A connection with this name already exists');
        }
        
        // Validar URL
        if (!filter_var($data['url'], FILTER_VALIDATE_URL)) {
            throw new Exception('Invalid URL format');
        }
        
        // Probar la conexión antes de guardar
        $testResult = $this->testConnection($data['url'], $data['api_key']);
        
        if (!$testResult['success']) {
            throw new Exception('Connection test failed: ' . $testResult['message']);
        }
        
        // Encriptar API key
        $encryptionService = $this->container->get('remote.encryption');
        $encryptedApiKey = $encryptionService->encrypt($data['api_key']);
        
        // Preparar datos para guardar
        $connectionData = [
            'name' => sanitize_text_field($data['name']),
            'url' => esc_url_raw($data['url']),
            'api_key_id' => $encryptedApiKey,
            'status' => 'active',
            'config' => json_encode([
                'description' => sanitize_textarea_field($data['description'] ?? ''),
                'sync_database' => !empty($data['sync_database']),
                'sync_files' => !empty($data['sync_files']),
                'sync_plugins' => !empty($data['sync_plugins']),
                'sync_themes' => !empty($data['sync_themes']),
                'sync_uploads' => !empty($data['sync_uploads']),
                'auto_sync' => !empty($data['auto_sync']),
                'sync_interval' => $data['sync_interval'] ?? 'daily',
                'compression' => $data['compression'] ?? true,
                'chunk_size' => $data['chunk_size'] ?? 5242880, // 5MB
                'timeout' => $data['timeout'] ?? 300,
                'retry_attempts' => $data['retry_attempts'] ?? 3,
                'exclude_tables' => $data['exclude_tables'] ?? [],
                'exclude_folders' => $data['exclude_folders'] ?? [],
                'site_info' => $testResult['site_info'] ?? [],
            ]),
            'last_connected' => current_time('mysql'),
            'updated_at' => current_time('mysql'),
        ];
        
        // Si es una actualización
        if (!empty($data['id'])) {
            $result = $this->wpdb->update(
                $this->connectionsTable,
                $connectionData,
                ['id' => intval($data['id'])]
            );
            
            if ($result === false) {
                throw new Exception('Failed to update connection');
            }
            
            $connectionId = intval($data['id']);
            
            // Log
            $this->log('Connection updated', 'info', ['id' => $connectionId]);
            
        } else {
            // Nueva conexión
            $connectionData['created_at'] = current_time('mysql');
            
            $result = $this->wpdb->insert($this->connectionsTable, $connectionData);
            
            if ($result === false) {
                throw new Exception('Failed to save connection');
            }
            
            $connectionId = $this->wpdb->insert_id;
            
            // Log
            $this->log('New connection created', 'info', ['id' => $connectionId]);
        }
        
        // Limpiar cache
        $this->clearCache();
        
        // Programar sincronización automática si está habilitada
        if (!empty($data['auto_sync'])) {
            $this->scheduleAutoSync($connectionId, $data['sync_interval'] ?? 'daily');
        }
        
        return $connectionId;
    }
    
    /**
     * Obtener una conexión por ID
     * 
     * @param int $id
     * @return array|null
     */
    public function getConnection(int $id): ?array {
        // Verificar cache
        if (isset($this->cache[$id])) {
            return $this->cache[$id];
        }
        
        $connection = $this->wpdb->get_row(
            $this->wpdb->prepare(
                "SELECT * FROM {$this->connectionsTable} WHERE id = %d",
                $id
            ),
            ARRAY_A
        );
        
        if (!$connection) {
            return null;
        }
        
        // Procesar conexión
        $connection = $this->processConnection($connection);
        
        // Guardar en cache
        $this->cache[$id] = $connection;
        
        return $connection;
    }
    
    /**
     * Obtener conexión por nombre
     * 
     * @param string $name
     * @return array|null
     */
    public function getConnectionByName(string $name): ?array {
        $connection = $this->wpdb->get_row(
            $this->wpdb->prepare(
                "SELECT * FROM {$this->connectionsTable} WHERE name = %s",
                $name
            ),
            ARRAY_A
        );
        
        if (!$connection) {
            return null;
        }
        
        return $this->processConnection($connection);
    }
    
    /**
     * Obtener todas las conexiones
     * 
     * @param array $filters
     * @return array
     */
    public function getAllConnections(array $filters = []): array {
        $where = ['1=1'];
        $params = [];
        
        // Filtrar por estado
        if (!empty($filters['status'])) {
            $where[] = 'status = %s';
            $params[] = $filters['status'];
        }
        
        // Filtrar por auto sync
        if (isset($filters['auto_sync'])) {
            $where[] = "config LIKE %s";
            $params[] = '%"auto_sync":' . ($filters['auto_sync'] ? 'true' : 'false') . '%';
        }
        
        $whereClause = implode(' AND ', $where);
        
        $query = "SELECT * FROM {$this->connectionsTable} WHERE {$whereClause} ORDER BY name ASC";
        
        if (!empty($params)) {
            $query = $this->wpdb->prepare($query, $params);
        }
        
        $connections = $this->wpdb->get_results($query, ARRAY_A);
        
        // Procesar conexiones
        foreach ($connections as &$connection) {
            $connection = $this->processConnection($connection);
        }
        
        return $connections;
    }
    
    /**
     * Eliminar una conexión
     * 
     * @param int $id
     * @return bool
     */
    public function deleteConnection(int $id): bool {
        // Obtener conexión
        $connection = $this->getConnection($id);
        
        if (!$connection) {
            throw new Exception('Connection not found');
        }
        
        // Desprogramar sincronización automática
        $this->unscheduleAutoSync($id);
        
        // Eliminar transferencias asociadas
        $this->wpdb->delete(
            $this->wpdb->prefix . 'sray_wpc_transfers',
            ['connection_id' => $id]
        );
        
        // Eliminar conexión
        $result = $this->wpdb->delete(
            $this->connectionsTable,
            ['id' => $id]
        );
        
        if ($result === false) {
            throw new Exception('Failed to delete connection');
        }
        
        // Limpiar cache
        unset($this->cache[$id]);
        
        // Log
        $this->log('Connection deleted', 'info', ['id' => $id, 'name' => $connection['name']]);
        
        return true;
    }
    
    /**
     * Probar una conexión
     * 
     * @param string $url
     * @param string $apiKey
     * @param array $options
     * @return array
     */
    public function testConnection(string $url, string $apiKey, array $options = []): array {
        $result = [
            'success' => false,
            'message' => '',
            'site_info' => [],
            'latency' => 0,
            'capabilities' => [],
        ];
        
        try {
            // Medir latencia
            $startTime = microtime(true);
            
            // Verificar si es una conexión a sí mismo (para testing)
            $currentSiteUrl = untrailingslashit(get_site_url());
            $targetUrl = untrailingslashit($url);
            $isSelfConnection = ($currentSiteUrl === $targetUrl);
            
            if ($isSelfConnection) {
                $this->log('Testing self-connection', 'info', ['url' => $url]);
            }
            
            // Crear cliente API
            $apiClient = $this->container->get('remote.api_client');
            
            // Primero intentar obtener información del sitio sin autenticación para verificar que la API funciona
            try {
                $basicTest = wp_remote_get($url . '/wp-json/sray-wp-cloner/v1/site/info', [
                    'timeout' => 10,
                    'headers' => ['Accept' => 'application/json']
                ]);
                
                $basicTestCode = wp_remote_retrieve_response_code($basicTest);
                $this->log('Basic API test', 'info', [
                    'url' => $url . '/wp-json/sray-wp-cloner/v1/site/info',
                    'response_code' => $basicTestCode,
                    'body' => wp_remote_retrieve_body($basicTest)
                ]);
                
                if ($basicTestCode === 404) {
                    throw new Exception('API routes not found (404). The plugin may not be active on the target site.');
                }
                if ($basicTestCode >= 500) {
                    throw new Exception('Server error (500+) on target site. Check the target site\'s error logs.');
                }
            } catch (Exception $e) {
                $this->log('Basic API test failed', 'error', ['error' => $e->getMessage()]);
            }
            
            // CORRECCIÓN: Verificar autenticación - NO pasar apiKey como 4to parámetro
            // El apiKey debe ir SOLO en el body para /auth/verify
            $authResult = $apiClient->post($url, '/auth/verify', [
                'api_key' => $apiKey,
                'timestamp' => time(),
            ]);
            
            $this->log('Auth result', 'info', ['result' => $authResult]);
            
            if (!isset($authResult['data']['success']) || !$authResult['data']['success']) {
                $authError = $authResult['data']['message'] ?? $authResult['data']['error'] ?? 'Authentication failed';
                throw new Exception('Authentication failed: ' . $authError);
            }
            
            // Obtener información del sitio
            $siteInfo = $apiClient->get($url, '/site/info', [], $apiKey);
            
            if (!isset($siteInfo['data'])) {
                throw new Exception('Failed to retrieve site information');
            }
            
            $result['site_info'] = $siteInfo['data'];
            
            // Obtener capacidades
            $capabilities = $apiClient->get($url, '/site/capabilities', [], $apiKey);
            
            if (isset($capabilities['data'])) {
                $result['capabilities'] = $capabilities['data'];
            }
            
            // Calcular latencia
            $result['latency'] = round((microtime(true) - $startTime) * 1000, 2); // ms
            
            // Verificar compatibilidad
            $compatibility = $this->checkCompatibility($result['site_info'], $result['capabilities']);
            
            if (!$compatibility['compatible']) {
                throw new Exception('Incompatible site: ' . implode(', ', $compatibility['issues']));
            }
            
            $result['success'] = true;
            $result['message'] = sprintf(
                'Connected to %s (WP %s, Plugin %s)',
                $result['site_info']['site_name'] ?? 'Unknown',
                $result['site_info']['wp_version'] ?? 'Unknown',
                $result['site_info']['plugin_version'] ?? 'Unknown'
            );
            
        } catch (Exception $e) {
            $result['error'] = $e->getMessage();
            $result['message'] = $e->getMessage(); // Mantener compatibilidad
            $this->log('Connection test failed', 'error', [
                'url' => $url,
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);
        }
        
        return $result;
    }
    
    /**
     * Actualizar estado de conexión
     * 
     * @param int $id
     * @param string $status
     * @return bool
     */
    public function updateConnectionStatus(int $id, string $status): bool {
        $validStatuses = ['active', 'inactive', 'error', 'suspended'];
        
        if (!in_array($status, $validStatuses)) {
            throw new Exception('Invalid status');
        }
        
        $result = $this->wpdb->update(
            $this->connectionsTable,
            [
                'status' => $status,
                'updated_at' => current_time('mysql'),
            ],
            ['id' => $id]
        );
        
        // Limpiar cache
        unset($this->cache[$id]);
        
        return $result !== false;
    }
    
    /**
     * Actualizar última conexión
     * 
     * @param int $id
     * @return bool
     */
    public function updateLastConnected(int $id): bool {
        $result = $this->wpdb->update(
            $this->connectionsTable,
            ['last_connected' => current_time('mysql')],
            ['id' => $id]
        );
        
        // Limpiar cache
        unset($this->cache[$id]);
        
        return $result !== false;
    }
    
    /**
     * Actualizar última sincronización
     * 
     * @param int $id
     * @return bool
     */
    public function updateLastSync(int $id): bool {
        $result = $this->wpdb->update(
            $this->connectionsTable,
            [
                'last_sync' => current_time('mysql'),
                'updated_at' => current_time('mysql'),
            ],
            ['id' => $id]
        );
        
        // Limpiar cache
        unset($this->cache[$id]);
        
        return $result !== false;
    }
    
    /**
     * Obtener estadísticas de conexiones
     * 
     * @return array
     */
    public function getStatistics(): array {
        $stats = [
            'total' => 0,
            'active' => 0,
            'inactive' => 0,
            'error' => 0,
            'auto_sync_enabled' => 0,
            'last_sync_times' => [],
        ];
        
        // Total de conexiones
        $stats['total'] = $this->wpdb->get_var(
            "SELECT COUNT(*) FROM {$this->connectionsTable}"
        );
        
        // Por estado
        $statusCounts = $this->wpdb->get_results(
            "SELECT status, COUNT(*) as count 
             FROM {$this->connectionsTable} 
             GROUP BY status",
            ARRAY_A
        );
        
        foreach ($statusCounts as $statusCount) {
            $stats[$statusCount['status']] = intval($statusCount['count']);
        }
        
        // Con auto sync
        $stats['auto_sync_enabled'] = $this->wpdb->get_var(
            "SELECT COUNT(*) FROM {$this->connectionsTable} 
             WHERE config LIKE '%\"auto_sync\":true%'"
        );
        
        // Últimas sincronizaciones
        $recentSyncs = $this->wpdb->get_results(
            "SELECT name, last_sync 
             FROM {$this->connectionsTable} 
             WHERE last_sync IS NOT NULL 
             ORDER BY last_sync DESC 
             LIMIT 5",
            ARRAY_A
        );
        
        $stats['last_sync_times'] = $recentSyncs;
        
        return $stats;
    }
    
    /**
     * Cerrar todas las conexiones
     */
    public function closeAll(): void {
        // Actualizar estado de todas las conexiones activas
        $this->wpdb->update(
            $this->connectionsTable,
            ['status' => 'inactive'],
            ['status' => 'active']
        );
        
        // Limpiar cache
        $this->clearCache();
        
        // Log
        $this->log('All connections closed', 'info');
    }
    
    /**
     * Procesar conexión
     * 
     * @param array $connection
     * @return array
     */
    private function processConnection(array $connection): array {
        // Decodificar configuración
        if (is_string($connection['config'])) {
            $connection['config'] = json_decode($connection['config'], true) ?? [];
        }
        
        // Desencriptar API key (solo para uso interno, no se expone)
        // La clave real solo se obtiene cuando es necesaria para operaciones
        unset($connection['api_key_id']); // No exponer el campo encriptado
        
        // Formatear fechas
        $connection['last_connected_formatted'] = $connection['last_connected'] 
            ? date_i18n(get_option('date_format') . ' ' . get_option('time_format'), strtotime($connection['last_connected']))
            : 'Never';
            
        $connection['last_sync_formatted'] = $connection['last_sync']
            ? date_i18n(get_option('date_format') . ' ' . get_option('time_format'), strtotime($connection['last_sync']))
            : 'Never';
        
        // Estado legible
        $statusLabels = [
            'active' => __('Active', 'sray-wp-cloner'),
            'inactive' => __('Inactive', 'sray-wp-cloner'),
            'error' => __('Error', 'sray-wp-cloner'),
            'suspended' => __('Suspended', 'sray-wp-cloner'),
        ];
        
        $connection['status_label'] = $statusLabels[$connection['status']] ?? $connection['status'];
        
        // Información del sitio remoto
        $connection['site_info'] = $connection['config']['site_info'] ?? [];
        
        return $connection;
    }
    
    /**
     * Verificar compatibilidad
     * 
     * @param array $siteInfo
     * @param array $capabilities
     * @return array
     */
    private function checkCompatibility(array $siteInfo, array $capabilities): array {
        $result = [
            'compatible' => true,
            'issues' => [],
            'warnings' => [],
        ];
        
        // Verificar versión del plugin
        if (!empty($siteInfo['plugin_version'])) {
            $localVersion = SRAY_WPC_VERSION;
            $remoteVersion = $siteInfo['plugin_version'];
            
            if (version_compare($localVersion, $remoteVersion, '<')) {
                $result['warnings'][] = 'Remote site has newer plugin version';
            } elseif (version_compare($localVersion, $remoteVersion, '>')) {
                // Verificar compatibilidad hacia atrás
                $majorLocal = explode('.', $localVersion)[0];
                $majorRemote = explode('.', $remoteVersion)[0];
                
                if ($majorLocal != $majorRemote) {
                    $result['compatible'] = false;
                    $result['issues'][] = 'Major version mismatch';
                }
            }
        }
        
        // Verificar capacidades requeridas
        $requiredCapabilities = ['database', 'files'];
        
        foreach ($requiredCapabilities as $capability) {
            if (empty($capabilities[$capability])) {
                $result['compatible'] = false;
                $result['issues'][] = "Missing capability: $capability";
            }
        }
        
        // Verificar PHP version
        if (!empty($siteInfo['php_version'])) {
            if (version_compare($siteInfo['php_version'], '7.4', '<')) {
                $result['compatible'] = false;
                $result['issues'][] = 'PHP version too old (minimum 7.4)';
            }
        }
        
        // Verificar multisite
        if ($siteInfo['multisite'] ?? false) {
            $result['warnings'][] = 'Remote site is multisite - limited functionality';
        }
        
        return $result;
    }
    
    /**
     * Programar sincronización automática
     * 
     * @param int $connectionId
     * @param string $interval
     */
    private function scheduleAutoSync(int $connectionId, string $interval): void {
        $hook = 'sray_wpc_auto_sync_' . $connectionId;
        
        // Desprogramar existente
        wp_clear_scheduled_hook($hook, [$connectionId]);
        
        // Programar nuevo
        $schedules = [
            'hourly' => 'hourly',
            'twice_daily' => 'twicedaily',
            'daily' => 'daily',
            'weekly' => 'weekly',
        ];
        
        $schedule = $schedules[$interval] ?? 'daily';
        
        wp_schedule_event(time(), $schedule, $hook, [$connectionId]);
        
        // Registrar action handler
        add_action($hook, [$this, 'executeAutoSync']);
    }
    
    /**
     * Desprogramar sincronización automática
     * 
     * @param int $connectionId
     */
    private function unscheduleAutoSync(int $connectionId): void {
        $hook = 'sray_wpc_auto_sync_' . $connectionId;
        wp_clear_scheduled_hook($hook, [$connectionId]);
    }
    
    /**
     * Ejecutar sincronización automática
     * 
     * @param int $connectionId
     */
    public function executeAutoSync(int $connectionId): void {
        try {
            $connection = $this->getConnection($connectionId);
            
            if (!$connection || $connection['status'] !== 'active') {
                return;
            }
            
            $synchronizer = $this->container->get('remote.synchronizer');
            $synchronizer->startSync($connectionId, 'push', [
                'auto_sync' => true,
                'sync_database' => $connection['config']['sync_database'] ?? false,
                'sync_files' => $connection['config']['sync_files'] ?? false,
                'sync_plugins' => $connection['config']['sync_plugins'] ?? false,
                'sync_themes' => $connection['config']['sync_themes'] ?? false,
                'sync_uploads' => $connection['config']['sync_uploads'] ?? false,
            ]);
            
            $this->log('Auto sync executed', 'info', ['connection_id' => $connectionId]);
            
        } catch (Exception $e) {
            $this->log('Auto sync failed', 'error', [
                'connection_id' => $connectionId,
                'error' => $e->getMessage()
            ]);
        }
    }
    
    /**
     * Obtener API key desencriptada
     * 
     * @param int $connectionId
     * @return string|null
     */
    public function getApiKey(int $connectionId): ?string {
        $connection = $this->wpdb->get_row(
            $this->wpdb->prepare(
                "SELECT api_key_id FROM {$this->connectionsTable} WHERE id = %d",
                $connectionId
            ),
            ARRAY_A
        );
        
        if (!$connection || empty($connection['api_key_id'])) {
            return null;
        }
        
        $encryptionService = $this->container->get('remote.encryption');
        return $encryptionService->decrypt($connection['api_key_id']);
    }
    
    /**
     * Limpiar cache
     */
    private function clearCache(): void {
        $this->cache = [];
    }
    
    /**
     * Log helper
     * 
     * @param string $message
     * @param string $level
     * @param array $context
     */
    private function log(string $message, string $level = 'info', array $context = []): void {
        if ($this->container->has('logger')) {
            $logger = $this->container->get('logger');
            $context['module'] = 'ConnectionManager';
            $logger->log($level, $message, $context);
        }
    }
}
