<?php
/**
 * Health Monitor Service
 * 
 * Monitor de salud de las conexiones remotas.
 * Verifica periódicamente el estado de las conexiones y envía alertas.
 * 
 * @package SrayWpCloner
 * @subpackage Modules\RemoteConnection\Services
 */

namespace SrayWpCloner\Modules\RemoteConnection\Services;

use SrayWpCloner\Core\Container;

/**
 * Monitor de salud de conexiones
 */
class HealthMonitor {
    
    /** @var Container */
    private $container;
    
    /**
     * Constructor
     * 
     * @param Container $container
     */
    public function __construct(Container $container) {
        $this->container = $container;
    }
    
    /**
     * Verificar todas las conexiones activas
     * 
     * @return array Resultados del health check
     */
    public function checkAllConnections(): array {
        $connManager = $this->container->get('remote.connection_manager');
        $connections = $connManager->list(['status' => 'active']);
        
        $results = [
            'total' => count($connections),
            'healthy' => 0,
            'unhealthy' => 0,
            'details' => []
        ];
        
        foreach ($connections as $connection) {
            $result = $this->checkConnection($connection['id']);
            $results['details'][$connection['id']] = $result;
            
            if ($result['success']) {
                $results['healthy']++;
            } else {
                $results['unhealthy']++;
            }
        }
        
        $this->log("Health check completed: {$results['healthy']}/{$results['total']} healthy", 'info');
        
        return $results;
    }
    
    /**
     * Verificar una conexión específica
     * 
     * @param int $connectionId ID de la conexión
     * @return array Resultado del check
     */
    public function checkConnection(int $connectionId): array {
        $connManager = $this->container->get('remote.connection_manager');
        
        return $connManager->testConnection($connectionId);
    }
    
    /**
     * Obtener estadísticas de conexiones
     * 
     * @return array Estadísticas generales
     */
    public function getStats(): array {
        global $wpdb;
        
        $connManager = $this->container->get('remote.connection_manager');
        $allConnections = $connManager->list();
        
        $stats = [
            'total' => count($allConnections),
            'active' => 0,
            'pending' => 0,
            'error' => 0,
            'last_check' => null,
        ];
        
        foreach ($allConnections as $conn) {
            $stats[$conn['status']]++;
            
            if ($conn['last_checked'] && (!$stats['last_check'] || $conn['last_checked'] > $stats['last_check'])) {
                $stats['last_check'] = $conn['last_checked'];
            }
        }
        
        return $stats;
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
            $logger->log($level, '[HealthMonitor] ' . $message);
        }
    }
}
