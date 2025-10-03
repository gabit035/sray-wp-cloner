<?php
/**
 * Sync Logger Service
 * 
 * Logger especializado para operaciones de sincronización.
 * Extiende el logger principal con formato específico para sync.
 * 
 * @package SrayWpCloner
 * @subpackage DatabaseSync\Services
 */

namespace SrayWpCloner\Modules\DatabaseSync\Services;

use SrayWpCloner\Core\Container;

class SyncLogger {
    
    /** @var Container */
    private $container;
    
    /** @var string Contexto de logs */
    private $context = '[Sync]';
    
    /**
     * Constructor
     * 
     * @param Container $container
     */
    public function __construct(Container $container) {
        $this->container = $container;
    }
    
    /**
     * Log info
     * 
     * @param string $message Mensaje
     * @param array $context Contexto adicional
     */
    public function info(string $message, array $context = []): void {
        $this->log('info', $message, $context);
    }
    
    /**
     * Log success
     * 
     * @param string $message Mensaje
     * @param array $context Contexto adicional
     */
    public function success(string $message, array $context = []): void {
        $this->log('info', "✓ {$message}", $context);
    }
    
    /**
     * Log warning
     * 
     * @param string $message Mensaje
     * @param array $context Contexto adicional
     */
    public function warning(string $message, array $context = []): void {
        $this->log('warning', $message, $context);
    }
    
    /**
     * Log error
     * 
     * @param string $message Mensaje
     * @param array $context Contexto adicional
     */
    public function error(string $message, array $context = []): void {
        $this->log('error', $message, $context);
    }
    
    /**
     * Log con formato de progreso
     * 
     * @param string $message Mensaje
     * @param int $progress Porcentaje (0-100)
     */
    public function progress(string $message, int $progress): void {
        $bar = $this->getProgressBar($progress);
        $this->info("{$bar} {$progress}% - {$message}");
    }
    
    /**
     * Log con contexto de tabla
     * 
     * @param string $tableName Nombre de tabla
     * @param string $message Mensaje
     * @param array $stats Estadísticas opcionales
     */
    public function table(string $tableName, string $message, array $stats = []): void {
        $statsStr = '';
        if (!empty($stats)) {
            $statsStr = ' (' . implode(', ', array_map(
                fn($k, $v) => "{$k}: {$v}",
                array_keys($stats),
                $stats
            )) . ')';
        }
        
        $this->info("Table: {$tableName} - {$message}{$statsStr}");
    }
    
    /**
     * Log method privado
     * 
     * @param string $level Nivel
     * @param string $message Mensaje
     * @param array $context Contexto
     */
    private function log(string $level, string $message, array $context = []): void {
        if ($this->container->has('logger')) {
            $logger = $this->container->get('logger');
            $formattedMessage = $this->context . ' ' . $message;
            
            if (!empty($context)) {
                $formattedMessage .= ' ' . json_encode($context);
            }
            
            $logger->log($level, $formattedMessage);
        }
    }
    
    /**
     * Generar barra de progreso ASCII
     * 
     * @param int $progress Porcentaje (0-100)
     * @return string
     */
    private function getProgressBar(int $progress): string {
        $width = 20;
        $filled = round($width * $progress / 100);
        $empty = $width - $filled;
        
        return '[' . str_repeat('=', $filled) . str_repeat('-', $empty) . ']';
    }
}
