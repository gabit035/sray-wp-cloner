<?php
/**
 * Encryption Service
 * 
 * Servicio para encriptación y desencriptación de datos sensibles.
 * Usa AES-256-CBC para máxima seguridad.
 * 
 * @package SrayWpCloner
 * @subpackage Modules\RemoteConnection\Services
 */

namespace SrayWpCloner\Modules\RemoteConnection\Services;

use SrayWpCloner\Core\Container;

/**
 * Servicio de encriptación
 */
class EncryptionService {
    
    /** @var Container */
    private $container;
    
    /** @var string Método de encriptación */
    private $cipher = 'AES-256-CBC';
    
    /** @var string Clave de encriptación */
    private $key;
    
    /**
     * Constructor
     * 
     * @param Container $container
     */
    public function __construct(Container $container) {
        $this->container = $container;
        $this->key = $this->getEncryptionKey();
    }
    
    /**
     * Obtener o generar clave de encriptación
     * 
     * @return string
     */
    private function getEncryptionKey(): string {
        $key = get_option('sray_wpc_encryption_key');
        
        if (!$key) {
            // Generar nueva clave basada en constantes de WP
            $key = hash('sha256', AUTH_KEY . SECURE_AUTH_KEY . LOGGED_IN_KEY . NONCE_KEY);
            update_option('sray_wpc_encryption_key', $key, false);
        }
        
        return $key;
    }
    
    /**
     * Encriptar datos
     * 
     * @param string $data Datos a encriptar
     * @return string Datos encriptados en base64
     * @throws \Exception Si falla la encriptación
     */
    public function encrypt(string $data): string {
        if (empty($data)) {
            return '';
        }
        
        try {
            // Generar IV aleatorio
            $ivLength = openssl_cipher_iv_length($this->cipher);
            $iv = openssl_random_pseudo_bytes($ivLength);
            
            // Encriptar datos
            $encrypted = openssl_encrypt(
                $data,
                $this->cipher,
                $this->key,
                OPENSSL_RAW_DATA,
                $iv
            );
            
            if ($encrypted === false) {
                throw new \Exception('Encryption failed');
            }
            
            // Combinar IV + datos encriptados y codificar en base64
            return base64_encode($iv . $encrypted);
            
        } catch (\Exception $e) {
            $this->log('Encryption error: ' . $e->getMessage(), 'error');
            throw $e;
        }
    }
    
    /**
     * Desencriptar datos
     * 
     * @param string $encryptedData Datos encriptados en base64
     * @return string Datos desencriptados
     * @throws \Exception Si falla la desencriptación
     */
    public function decrypt(string $encryptedData): string {
        if (empty($encryptedData)) {
            return '';
        }
        
        try {
            // Decodificar de base64
            $data = base64_decode($encryptedData);
            
            if ($data === false) {
                throw new \Exception('Invalid encrypted data format');
            }
            
            // Extraer IV
            $ivLength = openssl_cipher_iv_length($this->cipher);
            $iv = substr($data, 0, $ivLength);
            $encrypted = substr($data, $ivLength);
            
            // Desencriptar
            $decrypted = openssl_decrypt(
                $encrypted,
                $this->cipher,
                $this->key,
                OPENSSL_RAW_DATA,
                $iv
            );
            
            if ($decrypted === false) {
                throw new \Exception('Decryption failed');
            }
            
            return $decrypted;
            
        } catch (\Exception $e) {
            $this->log('Decryption error: ' . $e->getMessage(), 'error');
            throw $e;
        }
    }
    
    /**
     * Generar hash seguro
     * 
     * @param string $data Datos a hashear
     * @return string Hash
     */
    public function hash(string $data): string {
        return hash_hmac('sha256', $data, $this->key);
    }
    
    /**
     * Verificar hash
     * 
     * @param string $data Datos originales
     * @param string $hash Hash a verificar
     * @return bool
     */
    public function verifyHash(string $data, string $hash): bool {
        $expected = $this->hash($data);
        return hash_equals($expected, $hash);
    }
    
    /**
     * Generar token aleatorio seguro
     * 
     * @param int $length Longitud del token
     * @return string Token en hexadecimal
     */
    public function generateToken(int $length = 32): string {
        return bin2hex(random_bytes($length));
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
            $logger->log($level, '[Encryption] ' . $message);
        }
    }
}
