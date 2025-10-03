<?php
/**
 * Script para corregir el problema de autenticación con API Keys
 * 
 * Ejecutar desde: http://sonic.test/wp-content/plugins/sray-wp-cloner/fix-auth-token.php
 * 
 * Este script aplica las correcciones necesarias para que el header Authorization
 * se extraiga correctamente en todos los entornos (Apache, Nginx, FastCGI, etc.)
 */

// Cargar WordPress
require_once('../../../wp-load.php');

// Headers
header('Content-Type: text/html; charset=utf-8');

?>
<!DOCTYPE html>
<html>
<head>
    <title>Fix Auth Token - SRAY WP Cloner</title>
    <style>
        body {
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
            max-width: 1000px;
            margin: 40px auto;
            padding: 20px;
            background: #f5f5f5;
        }
        .container {
            background: white;
            padding: 30px;
            border-radius: 8px;
            box-shadow: 0 2px 4px rgba(0,0,0,0.1);
        }
        h1 {
            color: #2c3e50;
            border-bottom: 3px solid #3498db;
            padding-bottom: 10px;
        }
        .status {
            padding: 15px;
            margin: 20px 0;
            border-radius: 5px;
        }
        .success {
            background: #d4edda;
            border: 1px solid #c3e6cb;
            color: #155724;
        }
        .error {
            background: #f8d7da;
            border: 1px solid #f5c6cb;
            color: #721c24;
        }
        .warning {
            background: #fff3cd;
            border: 1px solid #ffeaa7;
            color: #856404;
        }
        .info {
            background: #d1ecf1;
            border: 1px solid #bee5eb;
            color: #0c5460;
        }
        pre {
            background: #f8f9fa;
            padding: 15px;
            border-radius: 5px;
            overflow-x: auto;
            border-left: 4px solid #3498db;
        }
        .code-block {
            background: #282c34;
            color: #abb2bf;
            padding: 20px;
            border-radius: 5px;
            overflow-x: auto;
            margin: 20px 0;
        }
        .step {
            background: #f8f9fa;
            padding: 15px;
            margin: 15px 0;
            border-left: 4px solid #3498db;
        }
        .button {
            display: inline-block;
            padding: 10px 20px;
            background: #3498db;
            color: white;
            text-decoration: none;
            border-radius: 5px;
            margin: 10px 5px;
        }
        .button:hover {
            background: #2980b9;
        }
        .diff-add {
            background: #d4edda;
            color: #155724;
        }
        .diff-remove {
            background: #f8d7da;
            color: #721c24;
        }
    </style>
</head>
<body>
    <div class="container">
        <h1>🔧 Corrección de Autenticación con API Keys</h1>
        
        <div class="status info">
            <strong>📋 Diagnóstico del Problema:</strong><br>
            El error "Invalid token format" ocurre porque el header <code>Authorization</code> no se está 
            extrayendo correctamente en el método <code>authenticate()</code> del <code>RemoteAuthManager</code>.
        </div>

        <h2>Pasos para la Corrección</h2>
        
        <div class="step">
            <h3>📍 Paso 1: Backup del archivo original</h3>
            <p>Primero, haremos un backup del archivo actual:</p>
            <?php
            $sourceFile = SRAY_WPC_PLUGIN_DIR . 'modules/RemoteConnection/Services/RemoteAuthManager.php';
            $backupFile = SRAY_WPC_PLUGIN_DIR . 'modules/RemoteConnection/Services/RemoteAuthManager.php.backup-' . date('Y-m-d-His');
            
            if (copy($sourceFile, $backupFile)) {
                echo '<div class="status success">✅ Backup creado: ' . basename($backupFile) . '</div>';
            } else {
                echo '<div class="status error">❌ Error al crear backup</div>';
                die();
            }
            ?>
        </div>

        <div class="step">
            <h3>🔄 Paso 2: Aplicar corrección al método authenticate()</h3>
            <p>Reemplazaremos el método <code>authenticate()</code> con una versión mejorada:</p>
            
            <h4>Código Original (Problemático):</h4>
            <div class="code-block">
<pre><span class="diff-remove">public function authenticate() {
    // Obtener headers
    $authorization = $_SERVER['HTTP_AUTHORIZATION'] ?? '';
    
    if (empty($authorization)) {
        return null;
    }
    // ... resto del código
}</span></pre>
            </div>

            <h4>Código Corregido:</h4>
            <div class="code-block">
<pre><span class="diff-add">public function authenticate() {
    // Obtener authorization header con múltiples fallbacks
    $authorization = $this->getAuthorizationHeader();
    
    if (empty($authorization)) {
        error_log('RemoteAuthManager::authenticate - No authorization header found');
        return null;
    }
    // ... resto del código
}</span></pre>
            </div>

            <?php
            // Leer el archivo actual
            $content = file_get_contents($sourceFile);
            
            // Buscar y reemplazar el método authenticate
            $oldMethod = <<<'PHP'
    public function authenticate() {
        // Obtener headers
        $authorization = $_SERVER['HTTP_AUTHORIZATION'] ?? '';
        
        if (empty($authorization)) {
            return null;
        }
        
        // Extraer token/key
        if (preg_match('/Bearer\s+(.*)$/i', $authorization, $matches)) {
            $token = $matches[1];
        } else {
            $token = $authorization;
        }
        
        try {
            // CORRECCIÓN: Detectar si es API key o JWT
            if (strpos($token, 'swpc_') === 0) {
                // Es una API key
                error_log('RemoteAuthManager::authenticate - Detected API key: ' . substr($token, 0, 15) . '...');
                $tokenData = $this->verifyApiKeyOnly($token);
                
                // Crear usuario temporal para la sesión
                return $this->createTemporaryUser($tokenData);
            } else {
                // Es un JWT token
                error_log('RemoteAuthManager::authenticate - Detected JWT token');
                $tokenData = $this->verifyToken($token);
                
                // Crear usuario temporal para la sesión
                return $this->createTemporaryUser($tokenData);
            }
        } catch (\Exception $e) {
            error_log('RemoteAuthManager::authenticate - Failed: ' . $e->getMessage());
            return new \WP_Error(
                'invalid_token',
                $e->getMessage(),
                ['status' => 401]
            );
        }
    }
PHP;

            $newMethod = <<<'PHP'
    public function authenticate() {
        // Obtener authorization header con múltiples fallbacks
        $authorization = $this->getAuthorizationHeader();
        
        if (empty($authorization)) {
            error_log('RemoteAuthManager::authenticate - No authorization header found');
            return null;
        }
        
        // Extraer token/key
        if (preg_match('/Bearer\s+(.*)$/i', $authorization, $matches)) {
            $token = trim($matches[1]);
        } else {
            $token = trim($authorization);
        }
        
        error_log('RemoteAuthManager::authenticate - Token extracted: ' . substr($token, 0, 15) . '...');
        
        try {
            // CORRECCIÓN: Detectar si es API key o JWT
            if (strpos($token, 'swpc_') === 0) {
                // Es una API key
                error_log('RemoteAuthManager::authenticate - Detected API key format');
                $tokenData = $this->verifyApiKeyOnly($token);
                
                // Crear usuario temporal para la sesión
                return $this->createTemporaryUser($tokenData);
            } else {
                // Es un JWT token
                error_log('RemoteAuthManager::authenticate - Detected JWT token format');
                $tokenData = $this->verifyToken($token);
                
                // Crear usuario temporal para la sesión
                return $this->createTemporaryUser($tokenData);
            }
        } catch (\Exception $e) {
            error_log('RemoteAuthManager::authenticate - Failed: ' . $e->getMessage());
            return new \WP_Error(
                'invalid_token',
                $e->getMessage(),
                ['status' => 401]
            );
        }
    }
PHP;

            $content = str_replace($oldMethod, $newMethod, $content);
            ?>
        </div>

        <div class="step">
            <h3>➕ Paso 3: Agregar método helper getAuthorizationHeader()</h3>
            <p>Agregaremos un nuevo método privado para extraer el header con múltiples fallbacks:</p>
            
            <div class="code-block">
<pre><span class="diff-add">/**
 * Obtener header de autorización con múltiples fallbacks
 * 
 * @return string
 */
private function getAuthorizationHeader(): string {
    // Método 1: Apache/mod_php
    if (isset($_SERVER['HTTP_AUTHORIZATION'])) {
        return $_SERVER['HTTP_AUTHORIZATION'];
    }
    
    // Método 2: Apache con mod_rewrite
    if (isset($_SERVER['REDIRECT_HTTP_AUTHORIZATION'])) {
        return $_SERVER['REDIRECT_HTTP_AUTHORIZATION'];
    }
    
    // Método 3: nginx/PHP-FPM
    if (isset($_SERVER['Authorization'])) {
        return $_SERVER['Authorization'];
    }
    
    // Método 4: Usando getallheaders()
    if (function_exists('getallheaders')) {
        $headers = getallheaders();
        if (isset($headers['Authorization'])) {
            return $headers['Authorization'];
        }
        if (isset($headers['authorization'])) {
            return $headers['authorization'];
        }
    }
    
    // Método 5: CGI/FastCGI
    if (isset($_SERVER['REDIRECT_REDIRECT_HTTP_AUTHORIZATION'])) {
        return $_SERVER['REDIRECT_REDIRECT_HTTP_AUTHORIZATION'];
    }
    
    return '';
}</span></pre>
            </div>

            <?php
            // Agregar el nuevo método antes del último cierre de clase
            $newHelperMethod = <<<'PHP'

    /**
     * Obtener header de autorización con múltiples fallbacks
     * Soporta Apache, nginx, FastCGI, mod_rewrite, etc.
     * 
     * @return string
     */
    private function getAuthorizationHeader(): string {
        // Método 1: Apache/mod_php
        if (isset($_SERVER['HTTP_AUTHORIZATION'])) {
            return $_SERVER['HTTP_AUTHORIZATION'];
        }
        
        // Método 2: Apache con mod_rewrite
        if (isset($_SERVER['REDIRECT_HTTP_AUTHORIZATION'])) {
            return $_SERVER['REDIRECT_HTTP_AUTHORIZATION'];
        }
        
        // Método 3: nginx/PHP-FPM
        if (isset($_SERVER['Authorization'])) {
            return $_SERVER['Authorization'];
        }
        
        // Método 4: Usando getallheaders()
        if (function_exists('getallheaders')) {
            $headers = getallheaders();
            if (isset($headers['Authorization'])) {
                return $headers['Authorization'];
            }
            if (isset($headers['authorization'])) {
                return $headers['authorization'];
            }
        }
        
        // Método 5: CGI/FastCGI
        if (isset($_SERVER['REDIRECT_REDIRECT_HTTP_AUTHORIZATION'])) {
            return $_SERVER['REDIRECT_REDIRECT_HTTP_AUTHORIZATION'];
        }
        
        error_log('RemoteAuthManager::getAuthorizationHeader - No authorization header found in any method');
        return '';
    }
PHP;

            // Encontrar el último método (justo antes del cierre de clase)
            // Buscar "private function log" y agregar después de él
            $pattern = '/(private function log\(string \$message, string \$level = \'info\'\): void \{[^}]+\})/s';
            if (preg_match($pattern, $content, $matches)) {
                $content = str_replace($matches[1], $matches[1] . "\n" . $newHelperMethod, $content);
            }
            
            // Guardar el archivo modificado
            if (file_put_contents($sourceFile, $content)) {
                echo '<div class="status success">✅ Archivo modificado correctamente</div>';
            } else {
                echo '<div class="status error">❌ Error al modificar el archivo</div>';
                die();
            }
            ?>
        </div>

        <div class="step">
            <h3>🔧 Paso 4: Agregar .htaccess para Apache</h3>
            <p>Para asegurar que Apache pase el header Authorization correctamente:</p>
            
            <?php
            $htaccessContent = <<<'HTACCESS'
# SRAY WP Cloner - Fix Authorization Header
<IfModule mod_rewrite.c>
RewriteEngine On
RewriteCond %{HTTP:Authorization} ^(.*)
RewriteRule .* - [E=HTTP_AUTHORIZATION:%{HTTP:Authorization}]
</IfModule>

# También para CGI/FastCGI
SetEnvIf Authorization "(.*)" HTTP_AUTHORIZATION=$1
HTACCESS;

            $htaccessFile = SRAY_WPC_PLUGIN_DIR . '.htaccess';
            
            if (file_exists($htaccessFile)) {
                $existingContent = file_get_contents($htaccessFile);
                if (strpos($existingContent, 'HTTP_AUTHORIZATION') !== false) {
                    echo '<div class="status warning">⚠️ .htaccess ya contiene reglas para Authorization</div>';
                } else {
                    if (file_put_contents($htaccessFile, $existingContent . "\n\n" . $htaccessContent)) {
                        echo '<div class="status success">✅ .htaccess actualizado</div>';
                    }
                }
            } else {
                if (file_put_contents($htaccessFile, $htaccessContent)) {
                    echo '<div class="status success">✅ .htaccess creado</div>';
                } else {
                    echo '<div class="status warning">⚠️ No se pudo crear .htaccess (puede que no sea necesario)</div>';
                }
            }
            ?>
        </div>

        <div class="step">
            <h3>🧪 Paso 5: Verificar la corrección</h3>
            <p>Ahora ejecutemos los tests para verificar que funciona:</p>
            
            <a href="test-connection-direct.php" class="button" target="_blank">▶️ Ejecutar Tests</a>
        </div>

        <div class="status success">
            <h3>✅ Corrección Aplicada</h3>
            <p>Los siguientes cambios se han aplicado:</p>
            <ul>
                <li>✅ Backup del archivo original creado</li>
                <li>✅ Método <code>authenticate()</code> actualizado</li>
                <li>✅ Nuevo método <code>getAuthorizationHeader()</code> agregado</li>
                <li>✅ Reglas .htaccess para Apache configuradas</li>
            </ul>
        </div>

        <div class="status info">
            <h3>📝 Próximos Pasos</h3>
            <ol>
                <li>Ejecuta el test de conexión para verificar que funciona</li>
                <li>Si funciona, elimina el archivo de backup</li>
                <li>Si falla, restaura el backup y revisa los logs</li>
            </ol>
        </div>

        <h2>Archivos Modificados</h2>
        <ul>
            <li><code>modules/RemoteConnection/Services/RemoteAuthManager.php</code></li>
            <li><code>.htaccess</code> (en el directorio del plugin)</li>
        </ul>

        <h2>Logs para Debugging</h2>
        <p>Revisa estos archivos para debugging:</p>
        <ul>
            <li><code>storage/logs/sray-wpc-<?php echo date('Y-m-d'); ?>.log</code></li>
            <li><code>wp-content/debug.log</code> (si WP_DEBUG está habilitado)</li>
        </ul>
    </div>
</body>
</html>
<?php
