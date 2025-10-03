<?php

namespace SrayWpCloner\Modules\RemoteConnection\Services;

use SrayWpCloner\Core\Container;

/**
 * Monitor de Conexiones
 * 
 * Monitorea el estado y salud de las conexiones remotas,
 * detecta problemas y gestiona reconexiones automáticas.
 */
class ConnectionMonitor {
    
    /**
     * @var Container
     */
    private $container;
    
    /**
     * @var array Estado de conexiones
     */
    private $connectionStates = [];
    
    /**
     * @var int Intervalo de verificación en segundos
     */
    private $checkInterval = 300; // 5 minutos
    
    /**
     * @var int Timeout para ping en segundos
     */
    private $pingTimeout = 10;
    
    /**
     * Constructor
     * 
     * @param Container $container
     */
    public function __construct(Container $container) {
        $this->container = $container;
        $this->checkInterval = get_option('sray_wpc_monitor_interval', 300);
    }
    
    /**
     * Verificar todas las conexiones activas
     * 
     * @return array
     */
    public function checkAllConnections(): array {
        $connectionManager = $this->container->get('remote.connection_manager');
        $connections = $connectionManager->getAllConnections(['active_only' => true]);
        
        $results = [];
        
        foreach ($connections as $connection) {
            $results[$connection['id']] = $this->checkConnection($connection);
        }
        
        // Guardar resultados
        $this->saveCheckResults($results);
        
        // Enviar alertas si es necesario
        $this->processAlerts($results);
        
        $this->log('Connections checked', 'info', [
            'total' => count($connections),
            'results' => $results,
        ]);
        
        return $results;
    }
    
    /**
     * Verificar una conexión específica
     * 
     * @param array $connection
     * @return array
     */
    public function checkConnection(array $connection): array {
        $startTime = microtime(true);
        $result = [
            'connection_id' => $connection['id'],
            'connection_name' => $connection['name'],
            'checked_at' => time(),
            'online' => false,
            'latency' => null,
            'error' => null,
            'health_score' => 0,
            'details' => [],
        ];
        
        try {
            // Verificar conectividad básica
            $pingResult = $this->pingConnection($connection);
            $result['online'] = $pingResult['success'];
            $result['latency'] = $pingResult['latency'];
            
            if (!$pingResult['success']) {
                throw new \Exception('Connection offline: ' . ($pingResult['error'] ?? 'Unknown error'));
            }
            
            // Verificar API
            $apiCheck = $this->checkApi($connection);
            $result['details']['api'] = $apiCheck;
            
            // Verificar compatibilidad
            $compatibilityCheck = $this->checkCompatibility($connection);
            $result['details']['compatibility'] = $compatibilityCheck;
            
            // Verificar espacio en disco remoto
            $diskCheck = $this->checkDiskSpace($connection);
            $result['details']['disk_space'] = $diskCheck;
            
            // Verificar permisos
            $permissionsCheck = $this->checkPermissions($connection);
            $result['details']['permissions'] = $permissionsCheck;
            
            // Calcular puntuación de salud
            $result['health_score'] = $this->calculateHealthScore($result);
            
            // Actualizar estado en memoria
            $this->connectionStates[$connection['id']] = $result;
            
        } catch (\Exception $e) {
            $result['error'] = $e->getMessage();
            $result['health_score'] = 0;
            $this->connectionStates[$connection['id']] = $result;
        }
        
        $result['check_duration'] = round(microtime(true) - $startTime, 3);
        
        return $result;
    }
    
    /**
     * Ping a conexión
     * 
     * @param array $connection
     * @return array
     */
    private function pingConnection(array $connection): array {
        try {
            $apiKey = $this->decryptApiKey($connection['api_key_id']);
            $url = trailingslashit($connection['url']) . 'wp-json/sray-wp-cloner/v1/heartbeat';
            
            $startTime = microtime(true);
            
            $response = wp_remote_post($url, [
                'timeout' => $this->pingTimeout,
                'headers' => [
                    'Authorization' => 'Bearer ' . $apiKey,
                    'Content-Type' => 'application/json',
                ],
                'body' => json_encode(['timestamp' => time()]),
            ]);
            
            $latency = round((microtime(true) - $startTime) * 1000, 2); // En milisegundos
            
            if (is_wp_error($response)) {
                return [
                    'success' => false,
                    'error' => $response->get_error_message(),
                    'latency' => null,
                ];
            }
            
            $code = wp_remote_retrieve_response_code($response);
            
            if ($code !== 200) {
                return [
                    'success' => false,
                    'error' => 'HTTP ' . $code,
                    'latency' => $latency,
                ];
            }
            
            return [
                'success' => true,
                'latency' => $latency,
            ];
            
        } catch (\Exception $e) {
            return [
                'success' => false,
                'error' => $e->getMessage(),
                'latency' => null,
            ];
        }
    }
    
    /**
     * Verificar API
     * 
     * @param array $connection
     * @return array
     */
    private function checkApi(array $connection): array {
        try {
            $apiClient = $this->container->get('remote.api_client');
            $apiKey = $this->decryptApiKey($connection['api_key_id']);
            
            $response = $apiClient->get($connection['url'], 'site/capabilities', [], $apiKey);
            
            return [
                'status' => 'ok',
                'capabilities' => $response['data'] ?? [],
            ];
            
        } catch (\Exception $e) {
            return [
                'status' => 'error',
                'error' => $e->getMessage(),
            ];
        }
    }
    
    /**
     * Verificar compatibilidad
     * 
     * @param array $connection
     * @return array
     */
    private function checkCompatibility(array $connection): array {
        try {
            $apiClient = $this->container->get('remote.api_client');
            $apiKey = $this->decryptApiKey($connection['api_key_id']);
            
            $response = $apiClient->get($connection['url'], 'site/info', [], $apiKey);
            $remoteSiteInfo = $response['data'] ?? [];
            
            $issues = [];
            $warnings = [];
            
            // Verificar versión del plugin
            if (isset($remoteSiteInfo['plugin_version'])) {
                if (version_compare(SRAY_WPC_VERSION, $remoteSiteInfo['plugin_version'], '<')) {
                    $warnings[] = 'Local plugin version is older';
                } elseif (version_compare(SRAY_WPC_VERSION, $remoteSiteInfo['plugin_version'], '>')) {
                    $warnings[] = 'Remote plugin version is older';
                }
            }
            
            // Verificar PHP
            if (isset($remoteSiteInfo['php_version'])) {
                $localPhpMajor = substr(PHP_VERSION, 0, 3);
                $remotePhpMajor = substr($remoteSiteInfo['php_version'], 0, 3);
                
                if ($localPhpMajor !== $remotePhpMajor) {
                    $warnings[] = 'Different PHP major versions';
                }
            }
            
            // Verificar WordPress
            if (isset($remoteSiteInfo['wp_version'])) {
                $localWp = get_bloginfo('version');
                if (version_compare($localWp, $remoteSiteInfo['wp_version'], '!=')) {
                    $warnings[] = 'Different WordPress versions';
                }
            }
            
            return [
                'compatible' => empty($issues),
                'issues' => $issues,
                'warnings' => $warnings,
            ];
            
        } catch (\Exception $e) {
            return [
                'compatible' => false,
                'error' => $e->getMessage(),
            ];
        }
    }
    
    /**
     * Verificar espacio en disco remoto
     * 
     * @param array $connection
     * @return array
     */
    private function checkDiskSpace(array $connection): array {
        try {
            $apiClient = $this->container->get('remote.api_client');
            $apiKey = $this->decryptApiKey($connection['api_key_id']);
            
            $response = $apiClient->get($connection['url'], 'system/disk-space', [], $apiKey);
            $diskInfo = $response['data'] ?? [];
            
            $freeSpace = $diskInfo['free'] ?? 0;
            $totalSpace = $diskInfo['total'] ?? 0;
            $usedPercent = $totalSpace > 0 ? round((($totalSpace - $freeSpace) / $totalSpace) * 100, 2) : 0;
            
            return [
                'free' => $freeSpace,
                'total' => $totalSpace,
                'used_percent' => $usedPercent,
                'warning' => $usedPercent > 90,
                'critical' => $usedPercent > 95,
            ];
            
        } catch (\Exception $e) {
            return [
                'error' => $e->getMessage(),
            ];
        }
    }
    
    /**
     * Verificar permisos
     * 
     * @param array $connection
     * @return array
     */
    private function checkPermissions(array $connection): array {
        try {
            $apiClient = $this->container->get('remote.api_client');
            $apiKey = $this->decryptApiKey($connection['api_key_id']);
            
            // Verificar permisos de escritura
            $response = $apiClient->post($connection['url'], 'system/test-permissions', [], $apiKey);
            
            return $response['data'] ?? ['status' => 'ok'];
            
        } catch (\Exception $e) {
            return [
                'status' => 'error',
                'error' => $e->getMessage(),
            ];
        }
    }
    
    /**
     * Calcular puntuación de salud
     * 
     * @param array $checkResult
     * @return int Score de 0 a 100
     */
    private function calculateHealthScore(array $checkResult): int {
        $score = 0;
        $weights = [
            'online' => 40,
            'latency' => 20,
            'api' => 15,
            'compatibility' => 15,
            'disk_space' => 10,
        ];
        
        // Online status
        if ($checkResult['online']) {
            $score += $weights['online'];
        } else {
            return 0; // Si está offline, salud es 0
        }
        
        // Latency
        if ($checkResult['latency'] !== null) {
            if ($checkResult['latency'] < 100) {
                $score += $weights['latency'];
            } elseif ($checkResult['latency'] < 500) {
                $score += $weights['latency'] * 0.7;
            } elseif ($checkResult['latency'] < 1000) {
                $score += $weights['latency'] * 0.4;
            }
        }
        
        // API
        if (isset($checkResult['details']['api']) && $checkResult['details']['api']['status'] === 'ok') {
            $score += $weights['api'];
        }
        
        // Compatibility
        if (isset($checkResult['details']['compatibility'])) {
            $compat = $checkResult['details']['compatibility'];
            if ($compat['compatible']) {
                if (empty($compat['warnings'])) {
                    $score += $weights['compatibility'];
                } else {
                    $score += $weights['compatibility'] * 0.7;
                }
            }
        }
        
        // Disk space
        if (isset($checkResult['details']['disk_space']) && !isset($checkResult['details']['disk_space']['error'])) {
            $disk = $checkResult['details']['disk_space'];
            if (!$disk['critical']) {
                if (!$disk['warning']) {
                    $score += $weights['disk_space'];
                } else {
                    $score += $weights['disk_space'] * 0.5;
                }
            }
        }
        
        return min(100, round($score));
    }
    
    /**
     * Guardar resultados de verificación
     * 
     * @param array $results
     */
    private function saveCheckResults(array $results): void {
        global $wpdb;
        
        foreach ($results as $connectionId => $result) {
            // Actualizar última verificación
            $wpdb->update(
                $wpdb->prefix . 'sray_wpc_remote_connections',
                ['last_connected' => current_time('mysql')],
                ['id' => $connectionId]
            );
            
            // Guardar en transient para historial
            $history = get_transient('sray_wpc_monitor_history_' . $connectionId) ?: [];
            $history[] = [
                'timestamp' => $result['checked_at'],
                'health_score' => $result['health_score'],
                'latency' => $result['latency'],
                'online' => $result['online'],
            ];
            
            // Mantener solo últimas 24 horas
            $history = array_filter($history, function($item) {
                return $item['timestamp'] > (time() - DAY_IN_SECONDS);
            });
            
            set_transient('sray_wpc_monitor_history_' . $connectionId, $history, DAY_IN_SECONDS);
        }
        
        // Guardar resumen general
        update_option('sray_wpc_monitor_last_check', [
            'timestamp' => time(),
            'results' => $results,
        ]);
    }
    
    /**
     * Procesar alertas
     * 
     * @param array $results
     */
    private function processAlerts(array $results): void {
        $alerts = [];
        
        foreach ($results as $connectionId => $result) {
            // Alerta si está offline
            if (!$result['online']) {
                $alerts[] = [
                    'type' => 'offline',
                    'connection' => $result['connection_name'],
                    'message' => 'Connection is offline',
                ];
            }
            
            // Alerta si salud es baja
            elseif ($result['health_score'] < 50) {
                $alerts[] = [
                    'type' => 'low_health',
                    'connection' => $result['connection_name'],
                    'health_score' => $result['health_score'],
                    'message' => 'Connection health is low',
                ];
            }
            
            // Alerta si disco está lleno
            elseif (isset($result['details']['disk_space']['critical']) && $result['details']['disk_space']['critical']) {
                $alerts[] = [
                    'type' => 'disk_critical',
                    'connection' => $result['connection_name'],
                    'message' => 'Remote disk space is critical',
                ];
            }
        }
        
        if (!empty($alerts)) {
            $this->sendAlertNotification($alerts);
        }
    }
    
    /**
     * Enviar notificación de alerta
     * 
     * @param array $alerts
     */
    private function sendAlertNotification(array $alerts): void {
        $email = get_option('sray_wpc_monitor_email', get_option('admin_email'));
        
        if (!$email) {
            return;
        }
        
        // Verificar cooldown para evitar spam
        $lastAlert = get_transient('sray_wpc_last_alert_sent');
        if ($lastAlert && (time() - $lastAlert) < HOUR_IN_SECONDS) {
            return; // No enviar más de una alerta por hora
        }
        
        $subject = __('SRAY WP Cloner - Connection Alert', 'sray-wp-cloner');
        
        $message = __("The following connection issues have been detected:\n\n", 'sray-wp-cloner');
        
        foreach ($alerts as $alert) {
            $message .= sprintf(
                "• %s: %s\n",
                $alert['connection'],
                $alert['message']
            );
            
            if (isset($alert['health_score'])) {
                $message .= sprintf("  Health Score: %d/100\n", $alert['health_score']);
            }
        }
        
        $message .= "\n" . __('Please check your remote connections.', 'sray-wp-cloner');
        
        wp_mail($email, $subject, $message);
        
        set_transient('sray_wpc_last_alert_sent', time(), HOUR_IN_SECONDS);
        
        $this->log('Alert notification sent', 'warning', ['alerts' => $alerts]);
    }
    
    /**
     * Obtener historial de una conexión
     * 
     * @param int $connectionId
     * @param int $hours Horas de historial
     * @return array
     */
    public function getConnectionHistory(int $connectionId, int $hours = 24): array {
        $history = get_transient('sray_wpc_monitor_history_' . $connectionId) ?: [];
        
        $cutoff = time() - ($hours * HOUR_IN_SECONDS);
        
        return array_filter($history, function($item) use ($cutoff) {
            return $item['timestamp'] > $cutoff;
        });
    }
    
    /**
     * Obtener estadísticas de uptime
     * 
     * @param int $connectionId
     * @return array
     */
    public function getUptimeStats(int $connectionId): array {
        $history = $this->getConnectionHistory($connectionId, 24);
        
        if (empty($history)) {
            return [
                'uptime_percent' => 0,
                'average_latency' => 0,
                'average_health' => 0,
                'total_checks' => 0,
            ];
        }
        
        $onlineCount = 0;
        $totalLatency = 0;
        $totalHealth = 0;
        $latencyCount = 0;
        
        foreach ($history as $item) {
            if ($item['online']) {
                $onlineCount++;
            }
            if ($item['latency'] !== null) {
                $totalLatency += $item['latency'];
                $latencyCount++;
            }
            $totalHealth += $item['health_score'];
        }
        
        $totalChecks = count($history);
        
        return [
            'uptime_percent' => round(($onlineCount / $totalChecks) * 100, 2),
            'average_latency' => $latencyCount > 0 ? round($totalLatency / $latencyCount, 2) : 0,
            'average_health' => round($totalHealth / $totalChecks, 2),
            'total_checks' => $totalChecks,
        ];
    }
    
    /**
     * Programar verificaciones automáticas
     */
    public function scheduleChecks(): void {
        if (!wp_next_scheduled('sray_wpc_monitor_connections')) {
            wp_schedule_event(time(), 'sray_wpc_monitor_interval', 'sray_wpc_monitor_connections');
        }
    }
    
    /**
     * Desprogramar verificaciones
     */
    public function unscheduleChecks(): void {
        wp_clear_scheduled_hook('sray_wpc_monitor_connections');
    }
    
    /**
     * Decrypt API key
     * 
     * @param string $encryptedKey
     * @return string
     */
    private function decryptApiKey(string $encryptedKey): string {
        if ($this->container->has('remote.encryption')) {
            $encryption = $this->container->get('remote.encryption');
            return $encryption->decrypt($encryptedKey);
        }
        
        // Fallback
        $salt = wp_salt('auth');
        $decrypted = base64_decode($encryptedKey);
        return str_replace($salt, '', $decrypted);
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
            $context['component'] = 'ConnectionMonitor';
            $logger->log($level, $message, $context);
        }
    }
}
