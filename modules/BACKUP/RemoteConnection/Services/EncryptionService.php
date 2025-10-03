<?php

namespace SrayWpCloner\Modules\RemoteConnection\Services;

use Exception;

/**
 * Servicio de Encriptación
 * 
 * Proporciona encriptación y desencriptación segura para
 * datos sensibles como API keys, credenciales y transferencias.
 */
class EncryptionService {
    
    /**
     * @var string Método de encriptación
     */
    private $method = 'AES-256-CBC';
    
    /**
     * @var string Clave de encriptación
     */
    private $key;
    
    /**
     * @var string Clave de firma
     */
    private $signingKey;
    
    /**
     * Constructor
     */
    public function __construct() {
        $this->initializeKeys();
    }
    
    /**
     * Encriptar datos
     * 
     * @param string $data Datos a encriptar
     * @param array $options Opciones adicionales
     * @return string Datos encriptados en base64
     * @throws Exception
     */
    public function encrypt(string $data, array $options = []): string {
        if (!extension_loaded('openssl')) {
            throw new Exception('OpenSSL extension is not available');
        }
        
        // Generar IV aleatorio
        $ivLength = openssl_cipher_iv_length($this->method);
        $iv = openssl_random_pseudo_bytes($ivLength);
        
        // Encriptar datos
        $encrypted = openssl_encrypt(
            $data,
            $this->method,
            $this->key,
            OPENSSL_RAW_DATA,
            $iv
        );
        
        if ($encrypted === false) {
            throw new Exception('Encryption failed');
        }
        
        // Agregar metadatos si se proporcionan
        $metadata = $options['metadata'] ?? [];
        $metadata['timestamp'] = time();
        $metadata['method'] = $this->method;
        
        // Crear payload
        $payload = [
            'iv' => base64_encode($iv),
            'data' => base64_encode($encrypted),
            'metadata' => $metadata,
        ];
        
        // Agregar firma para integridad
        if ($options['sign'] ?? true) {
            $payload['signature'] = $this->sign(json_encode($payload));
        }
        
        // Codificar payload completo
        return base64_encode(json_encode($payload));
    }
    
    /**
     * Desencriptar datos
     * 
     * @param string $encryptedData Datos encriptados en base64
     * @param array $options Opciones adicionales
     * @return string Datos desencriptados
     * @throws Exception
     */
    public function decrypt(string $encryptedData, array $options = []): string {
        if (!extension_loaded('openssl')) {
            throw new Exception('OpenSSL extension is not available');
        }
        
        // Decodificar payload
        $payload = json_decode(base64_decode($encryptedData), true);
        
        if (!$payload || !isset($payload['iv']) || !isset($payload['data'])) {
            throw new Exception('Invalid encrypted data format');
        }
        
        // Verificar firma si existe
        if (isset($payload['signature'])) {
            $payloadWithoutSignature = $payload;
            unset($payloadWithoutSignature['signature']);
            
            if (!$this->verify(json_encode($payloadWithoutSignature), $payload['signature'])) {
                throw new Exception('Signature verification failed');
            }
        }
        
        // Verificar expiración si está configurada
        if ($options['max_age'] ?? null) {
            $age = time() - ($payload['metadata']['timestamp'] ?? 0);
            if ($age > $options['max_age']) {
                throw new Exception('Encrypted data has expired');
            }
        }
        
        // Decodificar componentes
        $iv = base64_decode($payload['iv']);
        $encrypted = base64_decode($payload['data']);
        
        // Desencriptar
        $decrypted = openssl_decrypt(
            $encrypted,
            $this->method,
            $this->key,
            OPENSSL_RAW_DATA,
            $iv
        );
        
        if ($decrypted === false) {
            throw new Exception('Decryption failed');
        }
        
        return $decrypted;
    }
    
    /**
     * Encriptar archivo
     * 
     * @param string $inputFile Archivo a encriptar
     * @param string $outputFile Archivo de salida
     * @param array $options Opciones adicionales
     * @return bool
     * @throws Exception
     */
    public function encryptFile(string $inputFile, string $outputFile, array $options = []): bool {
        if (!file_exists($inputFile)) {
            throw new Exception('Input file not found');
        }
        
        if (!extension_loaded('openssl')) {
            throw new Exception('OpenSSL extension is not available');
        }
        
        $chunkSize = $options['chunk_size'] ?? 1048576; // 1MB chunks
        $ivLength = openssl_cipher_iv_length($this->method);
        $iv = openssl_random_pseudo_bytes($ivLength);
        
        $inputHandle = fopen($inputFile, 'rb');
        $outputHandle = fopen($outputFile, 'wb');
        
        if (!$inputHandle || !$outputHandle) {
            throw new Exception('Cannot open files');
        }
        
        // Escribir IV al inicio del archivo
        fwrite($outputHandle, $iv);
        
        // Encriptar por chunks
        while (!feof($inputHandle)) {
            $chunk = fread($inputHandle, $chunkSize);
            
            $encrypted = openssl_encrypt(
                $chunk,
                $this->method,
                $this->key,
                OPENSSL_RAW_DATA,
                $iv
            );
            
            if ($encrypted === false) {
                fclose($inputHandle);
                fclose($outputHandle);
                @unlink($outputFile);
                throw new Exception('File encryption failed');
            }
            
            fwrite($outputHandle, $encrypted);
        }
        
        fclose($inputHandle);
        fclose($outputHandle);
        
        // Agregar firma al final del archivo si está habilitada
        if ($options['sign'] ?? false) {
            $signature = $this->signFile($outputFile);
            file_put_contents($outputFile . '.sig', $signature);
        }
        
        return true;
    }
    
    /**
     * Desencriptar archivo
     * 
     * @param string $inputFile Archivo encriptado
     * @param string $outputFile Archivo de salida
     * @param array $options Opciones adicionales
     * @return bool
     * @throws Exception
     */
    public function decryptFile(string $inputFile, string $outputFile, array $options = []): bool {
        if (!file_exists($inputFile)) {
            throw new Exception('Input file not found');
        }
        
        if (!extension_loaded('openssl')) {
            throw new Exception('OpenSSL extension is not available');
        }
        
        // Verificar firma si existe
        if (file_exists($inputFile . '.sig')) {
            $signature = file_get_contents($inputFile . '.sig');
            if (!$this->verifyFile($inputFile, $signature)) {
                throw new Exception('File signature verification failed');
            }
        }
        
        $chunkSize = $options['chunk_size'] ?? 1048576; // 1MB chunks
        $ivLength = openssl_cipher_iv_length($this->method);
        
        $inputHandle = fopen($inputFile, 'rb');
        $outputHandle = fopen($outputFile, 'wb');
        
        if (!$inputHandle || !$outputHandle) {
            throw new Exception('Cannot open files');
        }
        
        // Leer IV del inicio del archivo
        $iv = fread($inputHandle, $ivLength);
        
        // Desencriptar por chunks
        while (!feof($inputHandle)) {
            $chunk = fread($inputHandle, $chunkSize + 16); // +16 for padding
            
            if (empty($chunk)) {
                break;
            }
            
            $decrypted = openssl_decrypt(
                $chunk,
                $this->method,
                $this->key,
                OPENSSL_RAW_DATA,
                $iv
            );
            
            if ($decrypted === false) {
                fclose($inputHandle);
                fclose($outputHandle);
                @unlink($outputFile);
                throw new Exception('File decryption failed');
            }
            
            fwrite($outputHandle, $decrypted);
        }
        
        fclose($inputHandle);
        fclose($outputHandle);
        
        return true;
    }
    
    /**
     * Generar hash seguro
     * 
     * @param string $data
     * @param string $algorithm
     * @return string
     */
    public function hash(string $data, string $algorithm = 'sha256'): string {
        return hash($algorithm, $data . $this->key);
    }
    
    /**
     * Verificar hash
     * 
     * @param string $data
     * @param string $hash
     * @param string $algorithm
     * @return bool
     */
    public function verifyHash(string $data, string $hash, string $algorithm = 'sha256'): bool {
        return hash_equals($hash, $this->hash($data, $algorithm));
    }
    
    /**
     * Firmar datos
     * 
     * @param string $data
     * @return string Firma en base64
     */
    public function sign(string $data): string {
        return base64_encode(hash_hmac('sha256', $data, $this->signingKey, true));
    }
    
    /**
     * Verificar firma
     * 
     * @param string $data
     * @param string $signature
     * @return bool
     */
    public function verify(string $data, string $signature): bool {
        $expected = $this->sign($data);
        return hash_equals($expected, $signature);
    }
    
    /**
     * Firmar archivo
     * 
     * @param string $file
     * @return string Firma en base64
     */
    public function signFile(string $file): string {
        if (!file_exists($file)) {
            throw new Exception('File not found');
        }
        
        $hash = hash_file('sha256', $file);
        return $this->sign($hash);
    }
    
    /**
     * Verificar firma de archivo
     * 
     * @param string $file
     * @param string $signature
     * @return bool
     */
    public function verifyFile(string $file, string $signature): bool {
        if (!file_exists($file)) {
            return false;
        }
        
        $hash = hash_file('sha256', $file);
        return $this->verify($hash, $signature);
    }
    
    /**
     * Generar clave aleatoria
     * 
     * @param int $length Longitud en bytes
     * @return string Clave en hexadecimal
     */
    public function generateKey(int $length = 32): string {
        return bin2hex(random_bytes($length));
    }
    
    /**
     * Generar par de claves para encriptación asimétrica
     * 
     * @param array $options
     * @return array
     * @throws Exception
     */
    public function generateKeyPair(array $options = []): array {
        if (!extension_loaded('openssl')) {
            throw new Exception('OpenSSL extension is not available');
        }
        
        $config = [
            'private_key_bits' => $options['bits'] ?? 2048,
            'private_key_type' => OPENSSL_KEYTYPE_RSA,
        ];
        
        $resource = openssl_pkey_new($config);
        
        if (!$resource) {
            throw new Exception('Failed to generate key pair');
        }
        
        // Extraer clave privada
        $privateKey = '';
        openssl_pkey_export($resource, $privateKey);
        
        // Extraer clave pública
        $details = openssl_pkey_get_details($resource);
        $publicKey = $details['key'];
        
        return [
            'private' => $privateKey,
            'public' => $publicKey,
        ];
    }
    
    /**
     * Encriptar con clave pública
     * 
     * @param string $data
     * @param string $publicKey
     * @return string Datos encriptados en base64
     * @throws Exception
     */
    public function encryptWithPublicKey(string $data, string $publicKey): string {
        if (!extension_loaded('openssl')) {
            throw new Exception('OpenSSL extension is not available');
        }
        
        $encrypted = '';
        $success = openssl_public_encrypt($data, $encrypted, $publicKey);
        
        if (!$success) {
            throw new Exception('Public key encryption failed');
        }
        
        return base64_encode($encrypted);
    }
    
    /**
     * Desencriptar con clave privada
     * 
     * @param string $encryptedData Datos encriptados en base64
     * @param string $privateKey
     * @return string
     * @throws Exception
     */
    public function decryptWithPrivateKey(string $encryptedData, string $privateKey): string {
        if (!extension_loaded('openssl')) {
            throw new Exception('OpenSSL extension is not available');
        }
        
        $encrypted = base64_decode($encryptedData);
        $decrypted = '';
        
        $success = openssl_private_decrypt($encrypted, $decrypted, $privateKey);
        
        if (!$success) {
            throw new Exception('Private key decryption failed');
        }
        
        return $decrypted;
    }
    
    /**
     * Rotar claves de encriptación
     * 
     * @return bool
     */
    public function rotateKeys(): bool {
        // Generar nuevas claves
        $newKey = $this->generateKey();
        $newSigningKey = $this->generateKey();
        
        // Guardar claves antiguas para re-encriptación
        $oldKey = get_option('sray_wpc_encryption_key');
        $oldSigningKey = get_option('sray_wpc_signing_key');
        
        // Actualizar claves
        update_option('sray_wpc_encryption_key', $newKey);
        update_option('sray_wpc_signing_key', $newSigningKey);
        update_option('sray_wpc_key_rotated_at', time());
        
        // Guardar claves antiguas temporalmente para re-encriptación
        set_transient('sray_wpc_old_encryption_key', $oldKey, DAY_IN_SECONDS);
        set_transient('sray_wpc_old_signing_key', $oldSigningKey, DAY_IN_SECONDS);
        
        // Reinicializar claves en memoria
        $this->initializeKeys();
        
        return true;
    }
    
    /**
     * Inicializar claves de encriptación
     */
    private function initializeKeys(): void {
        // Obtener o generar clave de encriptación
        $this->key = get_option('sray_wpc_encryption_key');
        
        if (!$this->key) {
            $this->key = $this->generateKey();
            update_option('sray_wpc_encryption_key', $this->key);
        }
        
        // Convertir de hex a binario
        $this->key = hex2bin($this->key);
        
        // Obtener o generar clave de firma
        $signingKey = get_option('sray_wpc_signing_key');
        
        if (!$signingKey) {
            $signingKey = $this->generateKey();
            update_option('sray_wpc_signing_key', $signingKey);
        }
        
        $this->signingKey = $signingKey;
    }
    
    /**
     * Obtener información sobre el sistema de encriptación
     * 
     * @return array
     */
    public function getInfo(): array {
        return [
            'method' => $this->method,
            'openssl_available' => extension_loaded('openssl'),
            'openssl_version' => extension_loaded('openssl') ? OPENSSL_VERSION_TEXT : null,
            'key_length' => strlen($this->key) * 8, // En bits
            'key_rotated_at' => get_option('sray_wpc_key_rotated_at'),
            'supported_algorithms' => openssl_get_cipher_methods(),
        ];
    }
    
    /**
     * Sanitizar datos antes de encriptar
     * 
     * @param mixed $data
     * @return string
     */
    public function sanitize($data): string {
        if (is_array($data) || is_object($data)) {
            return json_encode($data);
        }
        
        return (string) $data;
    }
    
    /**
     * Generar token seguro
     * 
     * @param int $length
     * @return string
     */
    public function generateToken(int $length = 32): string {
        return bin2hex(random_bytes($length));
    }
}
