<?php
/**
 * Download Handler via AJAX
 * 
 * Handler para descargas de archivos exportados vía AJAX
 * Compatible con el método antiguo de admin-ajax.php
 * 
 * @package SrayWpCloner
 * @subpackage DatabaseSync\Ajax
 */

namespace SrayWpCloner\Modules\DatabaseSync\Ajax;

use SrayWpCloner\Core\Container;

class DownloadHandler {
    
    /** @var Container */
    private $container;
    
    /**
     * Constructor
     * 
     * @param Container $container
     */
    public function __construct(Container $container) {
        $this->container = $container;
        error_log('[DownloadHandler] Instance created');
    }
    
    /**
     * Registrar hooks de AJAX
     */
    public function registerHooks(): void {
        error_log('[DownloadHandler] Registering AJAX hooks');
        
        // Público y privado para mayor compatibilidad
        add_action('wp_ajax_sray_wpc_download_export', [$this, 'handleDownload']);
        add_action('wp_ajax_nopriv_sray_wpc_download_export', [$this, 'handleDownload']);
        
        error_log('[DownloadHandler] AJAX hooks registered successfully');
    }
    
    /**
     * Manejar descarga de archivo
     */
    public function handleDownload(): void {
        error_log('[DownloadHandler] handleDownload called');
        error_log('[DownloadHandler] $_GET: ' . print_r($_GET, true));
        
        try {
            // Verificar token de seguridad
            $token = $_GET['token'] ?? '';
            
            error_log('[DownloadHandler] Token received: ' . substr($token, 0, 8) . '...');
            
            if (empty($token)) {
                error_log('[DownloadHandler] Error: Missing token');
                status_header(400);
                die('Missing token');
            }
            
            $filePath = null;
            $tokenData = null;
            $tokensDir = SRAY_WPC_PLUGIN_DIR . 'storage/tokens';
            $tokenFile = $tokensDir . '/' . $token . '.json';
            
            // 1. Intentar obtener del transient (método antiguo)
            $transientKey = 'sray_wpc_download_' . $token;
            $filePath = get_transient($transientKey);
            
            if ($filePath) {
                error_log('[DownloadHandler] Found token in transient');
                // Eliminar transient ya que es de un solo uso
                delete_transient($transientKey);
                
                // Crear estructura de tokenData compatible
                $tokenData = [
                    'file_path' => $filePath,
                    'expires_at' => time() + HOUR_IN_SECONDS, // Asumir 1 hora de expiración
                    'source' => 'legacy_transient',
                    'remote_addr' => $_SERVER['REMOTE_ADDR'] ?? 'unknown',
                    'http_user_agent' => $_SERVER['HTTP_USER_AGENT'] ?? 'unknown'
                ];
            } 
            // 2. Si no está en el transient, buscar en archivo JSON
            elseif (file_exists($tokenFile)) {
                error_log('[DownloadHandler] Token file exists, reading...');
                
                // Leer metadata del token
                $tokenData = json_decode(file_get_contents($tokenFile), true);
                error_log('[DownloadHandler] Token data: ' . print_r($tokenData, true));
                
                if ($tokenData && !empty($tokenData['file_path'])) {
                    $filePath = $tokenData['file_path'];
                    
                    // Verificar expiración (si existe el campo)
                    if (isset($tokenData['expires_at']) && time() > $tokenData['expires_at']) {
                        error_log('[DownloadHandler] Error: Token expired');
                        @unlink($tokenFile);
                        status_header(401);
                        die('Token expired');
                    }
                    
                    // Eliminar archivo de token (un solo uso)
                    @unlink($tokenFile);
                }
            }
            
            // Si no se encontró en ningún lugar, error
            if (!$filePath || !$tokenData) {
                error_log('[DownloadHandler] Error: Invalid or expired token');
                status_header(401);
                die('Invalid or expired token');
            }
            
            error_log('[DownloadHandler] File path: ' . $filePath);
            error_log('[DownloadHandler] File exists: ' . (file_exists($filePath) ? 'YES' : 'NO'));
            
            // Verificar que el archivo existe
            if (!file_exists($filePath)) {
                error_log('[DownloadHandler] Error: File not found');
                status_header(404);
                die('File not found');
            }
            
            error_log('[DownloadHandler] Starting file download: ' . basename($filePath));
            
            // Limpiar cualquier output buffer
            if (ob_get_level()) {
                ob_end_clean();
            }
            
            // Establecer headers para descarga
            header('Content-Type: application/gzip');
            header('Content-Disposition: attachment; filename="' . basename($filePath) . '"');
            header('Content-Length: ' . filesize($filePath));
            header('Cache-Control: no-cache, must-revalidate');
            header('Pragma: public');
            
            // Enviar archivo
            readfile($filePath);
            
            // Limpiar token (un solo uso)
            @unlink($tokenFile);
            
            error_log('[DownloadHandler] Download completed successfully');
            
            exit;
            
        } catch (\Exception $e) {
            error_log('[DownloadHandler] Exception: ' . $e->getMessage());
            status_header(500);
            die('Download error: ' . $e->getMessage());
        }
    }
}
