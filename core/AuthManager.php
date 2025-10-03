<?php

namespace SrayWpCloner\Core;

/**
 * Gestor de autenticación y autorización
 * 
 * Maneja la generación y validación de API keys, tokens y
 * permisos de acceso para operaciones remotas.
 */
class AuthManager {
    
    /** @var string Opción donde se guardan las API keys */
    private const API_KEYS_OPTION = 'sray_wpc_api_keys';
    
    /** @var string Opción para tokens temporales */
    private const TOKENS_OPTION = 'sray_wpc_tokens';
    
    /** @var \wpdb */
    private $wpdb;
    
    /** @var string Tabla de API keys */
    private $apiKeysTable;
    
    /**
     * Constructor
     */
    public function __construct() {
        global $wpdb;
        $this->wpdb = $wpdb;
        $this->apiKeysTable = $wpdb->prefix . 'sray_wpc_api_keys';
    }
    
    /**
     * Generar nueva API key
     * 
     * @param string $name Nombre identificativo
     * @param array $permissions Permisos asociados
     * @return array Datos de la API key
     */
    public function generateApiKey(string $name, array $permissions = []): array {
        $key = $this->generateSecureToken(32);
        $keyId = uniqid('key_');
        
        $keyData = [
            'name' => $name,
            'api_key' => $key,
            'api_secret' => hash('sha256', $key . wp_salt()),
            'permissions' => json_encode($permissions ?: ['read', 'write']),
            'last_used_at' => null,
            'expires_at' => null,
            'status' => 'active',
            'created_at' => current_time('mysql'),
        ];
        
        // Guardar en la base de datos
        $this->wpdb->insert($this->apiKeysTable, $keyData);
        
        // Retornar datos con ID de inserción
        $keyData['id'] = $this->wpdb->insert_id;
        $keyData['key'] = $key;
        $keyData['permissions'] = $permissions ?: ['read', 'write'];
        
        return $keyData;
    }
    
    /**
     * Validar API key
     * 
     * @param string $apiKey API key a validar
     * @return bool|array False si es inválida, datos si es válida
     */
    public function validateApiKey(string $apiKey) {
        $result = $this->wpdb->get_row(
            $this->wpdb->prepare(
                "SELECT * FROM {$this->apiKeysTable} WHERE api_key = %s AND status = 'active' AND (expires_at IS NULL OR expires_at > NOW())",
                $apiKey
            ),
            ARRAY_A
        );
        
        if ($result) {
            // Actualizar último uso
            $this->wpdb->update(
                $this->apiKeysTable,
                ['last_used_at' => current_time('mysql')],
                ['id' => $result['id']]
            );
            
            // Decodificar permisos
            $result['permissions'] = json_decode($result['permissions'], true);
            
            return $result;
        }
        
        return false;
    }
    
    /**
     * Revocar API key
     * 
     * @param string $keyId ID de la key
     * @return bool
     */
    public function revokeApiKey(string $keyId): bool {
        $result = $this->wpdb->update(
            $this->apiKeysTable,
            ['status' => 'revoked'],
            ['key_id' => $keyId]
        );
        
        return $result !== false;
    }
    
    /**
     * Generar token temporal
     * 
     * @param int $expiry Tiempo de expiración en segundos
     * @param array $data Datos adicionales del token
     * @return string
     */
    public function generateToken(int $expiry = 3600, array $data = []): string {
        $token = $this->generateSecureToken(24);
        
        $tokenData = [
            'token' => $token,
            'expires_at' => time() + $expiry,
            'data' => $data,
            'created_at' => time(),
        ];
        
        // Guardar token
        $tokens = get_transient(self::TOKENS_OPTION) ?: [];
        $tokens[$token] = $tokenData;
        set_transient(self::TOKENS_OPTION, $tokens, $expiry);
        
        return $token;
    }
    
    /**
     * Validar token temporal
     * 
     * @param string $token
     * @return bool|array
     */
    public function validateToken(string $token) {
        $tokens = get_transient(self::TOKENS_OPTION) ?: [];
        
        if (isset($tokens[$token])) {
            $tokenData = $tokens[$token];
            
            // Verificar expiración
            if ($tokenData['expires_at'] > time()) {
                return $tokenData['data'];
            }
            
            // Token expirado, eliminar
            unset($tokens[$token]);
            set_transient(self::TOKENS_OPTION, $tokens);
        }
        
        return false;
    }
    
    /**
     * Verificar permiso
     * 
     * @param array $keyData Datos de la API key
     * @param string $permission Permiso a verificar
     * @return bool
     */
    public function hasPermission(array $keyData, string $permission): bool {
        if (in_array('*', $keyData['permissions'])) {
            return true; // Permisos totales
        }
        
        return in_array($permission, $keyData['permissions']);
    }
    
    /**
     * Verificar capacidad de WordPress
     * 
     * @param string $capability
     * @param int|null $userId
     * @return bool
     */
    public function canUser(string $capability, ?int $userId = null): bool {
        if ($userId === null) {
            return current_user_can($capability);
        }
        
        return user_can($userId, $capability);
    }
    
    /**
     * Verificar IP permitida
     * 
     * @param string $ip
     * @return bool
     */
    public function isIpAllowed(string $ip): bool {
        $config = new Config();
        
        // Verificar IPs bloqueadas
        $blockedIps = $config->get('security.blocked_ips', []);
        if (in_array($ip, $blockedIps)) {
            return false;
        }
        
        // Si hay IPs permitidas configuradas, verificar
        $allowedIps = $config->get('security.allowed_ips', []);
        if (!empty($allowedIps)) {
            return in_array($ip, $allowedIps);
        }
        
        return true; // Por defecto, permitir todas las IPs
    }
    
    /**
     * Obtener IP del cliente
     * 
     * @return string
     */
    public function getClientIp(): string {
        $ipKeys = ['HTTP_X_FORWARDED_FOR', 'HTTP_X_REAL_IP', 'REMOTE_ADDR'];
        
        foreach ($ipKeys as $key) {
            if (!empty($_SERVER[$key])) {
                $ip = $_SERVER[$key];
                
                // Si hay múltiples IPs (proxy), tomar la primera
                if (strpos($ip, ',') !== false) {
                    $ip = explode(',', $ip)[0];
                }
                
                $ip = trim($ip);
                
                // Validar formato IP
                if (filter_var($ip, FILTER_VALIDATE_IP)) {
                    return $ip;
                }
            }
        }
        
        return '0.0.0.0';
    }
    
    /**
     * Generar token seguro
     * 
     * @param int $length Longitud del token
     * @return string
     */
    private function generateSecureToken(int $length = 32): string {
        if (function_exists('random_bytes')) {
            return bin2hex(random_bytes($length));
        }
        
        // Fallback para versiones antiguas de PHP
        return wp_generate_password($length * 2, false, false);
    }
    
    /**
     * Hashear API key
     * 
     * @param string $key
     * @return string
     */
    private function hashApiKey(string $key): string {
        return wp_hash($key);
    }
    
    /**
     * Verificar API key contra hash
     * 
     * @param string $key
     * @param string $hash
     * @return bool
     */
    private function verifyApiKey(string $key, string $hash): bool {
        return wp_hash($key) === $hash;
    }
    
    /**
     * Limpiar tokens expirados
     */
    public function cleanupExpiredTokens(): void {
        $tokens = get_transient(self::TOKENS_OPTION) ?: [];
        $now = time();
        
        $activeTokens = array_filter($tokens, function($tokenData) use ($now) {
            return $tokenData['expires_at'] > $now;
        });
        
        if (count($activeTokens) !== count($tokens)) {
            set_transient(self::TOKENS_OPTION, $activeTokens);
        }
    }
    
    /**
     * Obtener todas las API keys
     * 
     * @param bool $activeOnly Solo keys activas
     * @return array
     */
    public function getApiKeys(bool $activeOnly = false): array {
        $sql = "SELECT id, name, api_key, permissions, last_used_at, expires_at, status, created_at FROM {$this->apiKeysTable}";
        
        if ($activeOnly) {
            $sql .= " WHERE status = 'active' AND (expires_at IS NULL OR expires_at > NOW())";
        }
        
        $sql .= " ORDER BY created_at DESC";
        
        $results = $this->wpdb->get_results($sql, ARRAY_A);
        
        // Decodificar permisos
        foreach ($results as &$result) {
            $result['permissions'] = json_decode($result['permissions'], true);
        }
        
        return $results;
    }
    
    /**
     * Registrar intento de acceso
     * 
     * @param string $action Acción intentada
     * @param bool $success Si fue exitoso
     * @param array $context Contexto adicional
     */
    public function logAccessAttempt(string $action, bool $success, array $context = []): void {
        $log = [
            'action' => $action,
            'success' => $success,
            'ip' => $this->getClientIp(),
            'user_id' => get_current_user_id(),
            'timestamp' => current_time('timestamp'),
            'context' => $context,
        ];
        
        // Guardar en logs transitorios (últimas 24 horas)
        $logs = get_transient('sray_wpc_access_logs') ?: [];
        $logs[] = $log;
        
        // Mantener solo los últimos 1000 registros
        if (count($logs) > 1000) {
            $logs = array_slice($logs, -1000);
        }
        
        set_transient('sray_wpc_access_logs', $logs, DAY_IN_SECONDS);
    }
}
