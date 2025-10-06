#!/usr/bin/env php
<?php
/**
 * Script para corregir la respuesta del endpoint de exportación
 * 
 * El problema es que el endpoint está devolviendo:
 * {
 *   "success": true,
 *   "data": {
 *     "file_url": "..."
 *   }
 * }
 * 
 * Pero WP_REST_Response ya envuelve esto, causando doble anidamiento.
 * 
 * La solución es devolver directamente los datos sin el wrapper "data".
 */

echo "🔧 Corrección del Endpoint de Exportación\n";
echo str_repeat("=", 50) . "\n\n";

// Ruta al archivo DatabaseSyncModule
$filePath = __DIR__ . '/modules/DatabaseSync/DatabaseSyncModule.php';

if (!file_exists($filePath)) {
    echo "❌ Error: No se encuentra el archivo DatabaseSyncModule.php\n";
    exit(1);
}

echo "📁 Archivo encontrado: DatabaseSyncModule.php\n";

// Leer contenido del archivo
$content = file_get_contents($filePath);

// Buscar el método handleExportRequest
$pattern = '/return new \\\\WP_REST_Response\(\[\s*[\'"]success[\'"]\s*=>\s*true,\s*[\'"]data[\'"]\s*=>\s*\$response,\s*\],\s*200\);/';

if (preg_match($pattern, $content)) {
    echo "✅ Patrón encontrado en el método handleExportRequest\n";
    
    // Reemplazar para devolver directamente el contenido de $response
    $replacement = 'return new \\WP_REST_Response($response, 200);';
    
    $newContent = preg_replace($pattern, $replacement, $content);
    
    // Verificar que el reemplazo funcionó
    if ($newContent !== $content) {
        // Crear backup
        $backupPath = $filePath . '.backup-' . date('Y-m-d-His');
        copy($filePath, $backupPath);
        echo "📦 Backup creado: " . basename($backupPath) . "\n";
        
        // Guardar el archivo corregido
        file_put_contents($filePath, $newContent);
        echo "✅ Archivo corregido exitosamente\n\n";
        
        echo "🔍 Cambio realizado:\n";
        echo "   ANTES: return new \\WP_REST_Response(['success' => true, 'data' => \$response], 200);\n";
        echo "   DESPUÉS: return new \\WP_REST_Response(\$response, 200);\n\n";
        
        echo "📋 Resumen:\n";
        echo "   • Se eliminó el wrapper ['success' => true, 'data' => ...]\n";
        echo "   • Ahora el endpoint devuelve directamente el contenido de \$response\n";
        echo "   • Esto evita el doble anidamiento del objeto 'data'\n\n";
        
        echo "⚠️  IMPORTANTE: Debes hacer lo mismo en AMBOS sitios (sonic y cloner)\n\n";
        echo "Para aplicar en el sitio cloner, copia este script a:\n";
        echo "C:\\Laragon\\www\\cloner\\wp-content\\plugins\\sray-wp-cloner\\\n";
        echo "Y ejecútalo allí también.\n\n";
        
        echo "✅ Corrección completada!\n";
        
    } else {
        echo "❌ Error: No se pudo aplicar el reemplazo\n";
        exit(1);
    }
} else {
    echo "❌ Error: No se encontró el patrón esperado\n";
    echo "   El método handleExportRequest puede haber sido modificado\n";
    exit(1);
}
