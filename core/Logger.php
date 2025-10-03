<?php

namespace SrayWpCloner\Core;

/**
 * Sistema de logging para el plugin
 * 
 * Proporciona funcionalidad de registro de eventos, errores y depuración
 * con diferentes niveles de severidad.
 */
class Logger {
    
    /** @var string Directorio de logs */
    private $logDir;
    
    /** @var string Archivo de log actual */
    private $logFile;
    
    /** @var bool Modo debug */
    private $debug;
    
    /** @var array Niveles de log válidos */
    private const LOG_LEVELS = [
        'debug' => 0,
        'info' => 1,
        'notice' => 2,
        'warning' => 3,
        'error' => 4,
        'critical' => 5,
        'alert' => 6,
        'emergency' => 7,
    ];
    
    /**
     * Constructor
     * 
     * @param string $logDir Directorio para almacenar logs
     */
    public function __construct(string $logDir) {
        $this->logDir = trailingslashit($logDir);
        $this->debug = defined('WP_DEBUG') && WP_DEBUG;
        
        // Crear directorio si no existe
        if (!file_exists($this->logDir)) {
            wp_mkdir_p($this->logDir);
        }
        
        // Proteger directorio de logs
        $this->protectLogDirectory();
        
        // Establecer archivo de log
        $this->logFile = $this->logDir . 'sray-wpc-' . date('Y-m-d') . '.log';
        
        // Rotar logs antiguos
        $this->rotateLogs();
    }
    
    /**
     * Registrar un mensaje
     * 
     * @param string $level Nivel de log
     * @param string $message Mensaje a registrar
     * @param array $context Contexto adicional
     */
    public function log(string $level, string $message, array $context = []): void {
        // Validar nivel de log
        if (!isset(self::LOG_LEVELS[$level])) {
            $level = 'info';
        }
        
        // Solo registrar debug si está activado
        if ($level === 'debug' && !$this->debug) {
            return;
        }
        
        $timestamp = date('Y-m-d H:i:s');
        $formattedMessage = $this->formatMessage($level, $message, $context);
        
        // Construir línea de log
        $logLine = sprintf(
            "[%s] [%s] %s\n",
            $timestamp,
            strtoupper($level),
            $formattedMessage
        );
        
        // Escribir al archivo
        error_log($logLine, 3, $this->logFile);
        
        // Si es crítico, también enviar email al admin
        if (in_array($level, ['critical', 'alert', 'emergency'])) {
            $this->notifyAdmin($level, $message, $context);
        }
    }
    
    /**
     * Métodos de conveniencia para diferentes niveles
     */
    public function debug(string $message, array $context = []): void {
        $this->log('debug', $message, $context);
    }
    
    public function info(string $message, array $context = []): void {
        $this->log('info', $message, $context);
    }
    
    public function notice(string $message, array $context = []): void {
        $this->log('notice', $message, $context);
    }
    
    public function warning(string $message, array $context = []): void {
        $this->log('warning', $message, $context);
    }
    
    public function error(string $message, array $context = []): void {
        $this->log('error', $message, $context);
    }
    
    public function critical(string $message, array $context = []): void {
        $this->log('critical', $message, $context);
    }
    
    /**
     * Formatear mensaje con contexto
     * 
     * @param string $level
     * @param string $message
     * @param array $context
     * @return string
     */
    private function formatMessage(string $level, string $message, array $context): string {
        // Reemplazar placeholders en el mensaje
        if (strpos($message, '{') !== false) {
            foreach ($context as $key => $value) {
                $placeholder = '{' . $key . '}';
                if (strpos($message, $placeholder) !== false) {
                    $message = str_replace($placeholder, $this->stringify($value), $message);
                    unset($context[$key]);
                }
            }
        }
        
        // Agregar contexto restante si existe
        if (!empty($context)) {
            $message .= ' | Context: ' . json_encode($context);
        }
        
        return $message;
    }
    
    /**
     * Convertir valor a string
     * 
     * @param mixed $value
     * @return string
     */
    private function stringify($value): string {
        if (is_string($value)) {
            return $value;
        }
        
        if (is_numeric($value)) {
            return (string) $value;
        }
        
        if (is_bool($value)) {
            return $value ? 'true' : 'false';
        }
        
        if (is_null($value)) {
            return 'null';
        }
        
        if (is_array($value) || is_object($value)) {
            return json_encode($value);
        }
        
        return (string) $value;
    }
    
    /**
     * Proteger el directorio de logs
     */
    private function protectLogDirectory(): void {
        $htaccessFile = $this->logDir . '.htaccess';
        
        if (!file_exists($htaccessFile)) {
            $htaccessContent = "# Deny access to log files\n";
            $htaccessContent .= "Order deny,allow\n";
            $htaccessContent .= "Deny from all\n";
            
            file_put_contents($htaccessFile, $htaccessContent);
        }
        
        $indexFile = $this->logDir . 'index.php';
        
        if (!file_exists($indexFile)) {
            file_put_contents($indexFile, '<?php // Silence is golden');
        }
    }
    
    /**
     * Rotar logs antiguos
     * 
     * Mantiene solo los logs de los últimos 30 días
     */
    private function rotateLogs(): void {
        $files = glob($this->logDir . 'sray-wpc-*.log');
        
        if (!$files) {
            return;
        }
        
        $thirtyDaysAgo = strtotime('-30 days');
        
        foreach ($files as $file) {
            if (filemtime($file) < $thirtyDaysAgo) {
                unlink($file);
            }
        }
    }
    
    /**
     * Notificar al administrador sobre eventos críticos
     * 
     * @param string $level
     * @param string $message
     * @param array $context
     */
    private function notifyAdmin(string $level, string $message, array $context): void {
        $adminEmail = get_option('admin_email');
        
        if (!$adminEmail) {
            return;
        }
        
        $subject = sprintf(
            '[%s] SRAY WP Cloner - %s Event',
            get_bloginfo('name'),
            ucfirst($level)
        );
        
        $body = "A {$level} event has occurred in SRAY WP Cloner:\n\n";
        $body .= "Message: {$message}\n\n";
        
        if (!empty($context)) {
            $body .= "Context:\n" . print_r($context, true) . "\n\n";
        }
        
        $body .= "Time: " . date('Y-m-d H:i:s') . "\n";
        $body .= "Site: " . get_site_url() . "\n";
        
        wp_mail($adminEmail, $subject, $body);
    }
    
    /**
     * Obtener logs recientes
     * 
     * @param int $lines Número de líneas a obtener
     * @param string|null $level Filtrar por nivel específico
     * @return array
     */
    public function getRecentLogs(int $lines = 100, ?string $level = null): array {
        if (!file_exists($this->logFile)) {
            return [];
        }
        
        $logs = [];
        $file = new \SplFileObject($this->logFile, 'r');
        $file->seek(PHP_INT_MAX);
        $totalLines = $file->key();
        
        $startLine = max(0, $totalLines - $lines);
        $file->seek($startLine);
        
        while (!$file->eof()) {
            $line = $file->fgets();
            
            if (empty($line)) {
                continue;
            }
            
            // Parsear línea de log
            if (preg_match('/\[(.*?)\] \[(.*?)\] (.*)/', $line, $matches)) {
                $logEntry = [
                    'timestamp' => $matches[1],
                    'level' => strtolower($matches[2]),
                    'message' => $matches[3],
                ];
                
                // Filtrar por nivel si se especificó
                if ($level === null || $logEntry['level'] === $level) {
                    $logs[] = $logEntry;
                }
            }
        }
        
        return array_reverse($logs);
    }
}
