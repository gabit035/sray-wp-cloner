# 🚀 Activación del Módulo Auto Backup - Guía Rápida

## ⚡ Inicio Rápido (3 minutos)

### Paso 1: Verificar Instalación ✅

El módulo **AutoBackup** se ha instalado correctamente en:
```
/wp-content/plugins/sray-wp-cloner/modules/AutoBackup/
```

### Paso 2: Activar el Plugin (si no está activo)

1. Ir a **WordPress Admin → Plugins**
2. Buscar "SRAY WP Cloner"
3. Hacer clic en **Activar**

✅ La tabla `wp_sray_wpc_backups` se creará automáticamente.

### Paso 3: Acceder al Módulo

1. En el menú lateral de WordPress, buscar **WP Cloner**
2. Hacer clic en **Auto Backup**

---

## 🎯 Configuración Inicial Recomendada

### A. Configurar Schedule (Backups Automáticos)

**Tab: Schedule**

1. ✅ Activar "Enable automatic scheduled backups"
2. Seleccionar frecuencia: **Daily** (Diario)
3. Marcar contenido a respaldar:
   - ✅ Database
   - ✅ Files
   - ⬜ Plugins (opcional)
   - ⬜ Themes (opcional)
4. Formato de compresión: **GZIP**
5. Hacer clic en **Save Schedule Settings**

🎉 ¡Listo! Tu sitio ahora hace backups automáticos cada día.

### B. Configurar Retención (Tab: Settings)

1. Ir al **Tab: Settings**
2. En "Retention Policy":
   - **Keep backups for:** `30` días
   - **Maximum number of backups:** `10` backups
3. En "Email Notifications":
   - ✅ Activar notificaciones
   - Email: Tu email de administrador
   - ✅ Marcar "Send notification on backup failure"
4. **Save All Settings**

### C. Crear tu Primer Backup Manual

1. En el dashboard principal, hacer clic en **Create Backup Now**
2. Seleccionar:
   - ✅ Database
   - ✅ Files
3. Agregar descripción (opcional): "Mi primer backup"
4. Hacer clic en **Create Backup**

⏱️ Espera unos segundos... ¡Backup creado!

---

## 📊 Verificación de Funcionamiento

### Verificar que el módulo está activo:

```php
// En cualquier archivo PHP de WordPress
$plugin = \SrayWpCloner\Core\Plugin::getInstance();
$moduleManager = $plugin->getModuleManager();

if ($moduleManager->isActive('auto_backup')) {
    echo "✅ AutoBackup está activo!";
} else {
    echo "❌ AutoBackup NO está activo";
}
```

### Verificar la tabla en la base de datos:

```sql
-- Ejecutar en phpMyAdmin o tu cliente SQL
SHOW TABLES LIKE '%sray_wpc_backups%';

-- Ver backups creados
SELECT backup_id, type, created_at, size 
FROM wp_sray_wpc_backups 
ORDER BY created_at DESC 
LIMIT 5;
```

### Verificar el próximo backup programado:

```php
// Ver cuándo se ejecutará el próximo backup
$timestamp = wp_next_scheduled('sray_wpc_scheduled_backup');
echo 'Próximo backup: ' . date('Y-m-d H:i:s', $timestamp);
```

---

## 🛠️ Solución de Problemas Comunes

### Problema 1: La tabla no se crea automáticamente

**Solución:**
```bash
# Acceder a este archivo desde el navegador:
http://tu-sitio.com/wp-content/plugins/sray-wp-cloner/modules/AutoBackup/install-autobackup-table.php

# O ejecutar manualmente el SQL:
CREATE TABLE wp_sray_wpc_backups (
    id bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT,
    backup_id varchar(100) NOT NULL,
    type varchar(20) NOT NULL DEFAULT 'manual',
    filename varchar(255) NOT NULL,
    filepath text NOT NULL,
    size bigint(20) UNSIGNED NOT NULL DEFAULT 0,
    checksum varchar(64) NOT NULL,
    compression varchar(20) NOT NULL DEFAULT 'gzip',
    description text,
    metadata longtext,
    created_at datetime NOT NULL,
    duration decimal(10,2) DEFAULT NULL,
    status varchar(20) NOT NULL DEFAULT 'completed',
    PRIMARY KEY (id),
    UNIQUE KEY backup_id (backup_id),
    KEY type (type),
    KEY created_at (created_at),
    KEY status (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
```

### Problema 2: No aparece el menú "Auto Backup"

**Solución:**
1. Verificar que el módulo está registrado en `core/Plugin.php`
2. Verificar permisos: El usuario debe tener rol **Administrator**
3. Limpiar caché de WordPress:
```php
// En wp-config.php temporalmente:
define('WP_DEBUG', true);
```
4. Reactivar el plugin

### Problema 3: Los backups no se crean automáticamente

**Solución:**
1. Verificar que WP-Cron está habilitado:
```php
// En wp-config.php, esta línea NO debe existir o debe ser false:
define('DISABLE_WP_CRON', false);
```

2. Verificar que el schedule está activo:
```php
// Ver tareas programadas
$cron = _get_cron_array();
print_r($cron);
```

3. Forzar ejecución manual:
```php
do_action('sray_wpc_scheduled_backup');
```

### Problema 4: Error de permisos al crear backup

**Solución:**
```bash
# Dar permisos al directorio de backups
chmod 755 wp-content/plugins/sray-wp-cloner/storage
chmod 755 wp-content/plugins/sray-wp-cloner/storage/backups
```

### Problema 5: Backup muy lento o timeout

**Solución:**
```php
// En wp-config.php, aumentar límites:
define('WP_MEMORY_LIMIT', '512M');
set_time_limit(600); // 10 minutos

// O en Settings del módulo:
Max Execution Time: 600 segundos
Memory Limit: 512 MB
```

---

## 🔍 Logs y Debugging

### Ver logs del módulo:

```bash
# Ubicación de logs
/wp-content/plugins/sray-wp-cloner/storage/logs/

# Ver último log
tail -f wp-content/plugins/sray-wp-cloner/storage/logs/sray-wpc-YYYY-MM-DD.log
```

### Activar modo debug:

```php
// En wp-config.php
define('WP_DEBUG', true);
define('WP_DEBUG_LOG', true);
define('WP_DEBUG_DISPLAY', false);

// Los errores se guardarán en:
// wp-content/debug.log
```

---

## ✅ Checklist de Activación

- [ ] Plugin activado en WordPress
- [ ] Módulo AutoBackup visible en menú
- [ ] Tabla `wp_sray_wpc_backups` creada
- [ ] Schedule configurado (si deseas backups automáticos)
- [ ] Política de retención configurada
- [ ] Email de notificaciones configurado
- [ ] Primer backup manual creado exitosamente
- [ ] Verificado que WP-Cron está activo
- [ ] Permisos de escritura en `/storage/backups/`

---

## 🎯 Comandos Útiles de Verificación

### Verificar estado completo:

```php
<?php
// Crear archivo: wp-content/plugins/sray-wp-cloner/check-autobackup.php

require_once('../../../wp-load.php');

if (!current_user_can('manage_options')) {
    die('Access denied');
}

echo "<h1>AutoBackup Status Check</h1>";

// 1. Verificar módulo
$plugin = \SrayWpCloner\Core\Plugin::getInstance();
$moduleManager = $plugin->getModuleManager();
echo "<p>Módulo activo: " . ($moduleManager->isActive('auto_backup') ? '✅ SÍ' : '❌ NO') . "</p>";

// 2. Verificar tabla
global $wpdb;
$table = $wpdb->prefix . 'sray_wpc_backups';
$exists = $wpdb->get_var("SHOW TABLES LIKE '$table'") === $table;
echo "<p>Tabla existente: " . ($exists ? '✅ SÍ' : '❌ NO') . "</p>";

// 3. Contar backups
if ($exists) {
    $count = $wpdb->get_var("SELECT COUNT(*) FROM $table");
    echo "<p>Total de backups: <strong>$count</strong></p>";
}

// 4. Verificar cron
$next = wp_next_scheduled('sray_wpc_scheduled_backup');
echo "<p>Próximo backup programado: ";
if ($next) {
    echo "✅ " . date('Y-m-d H:i:s', $next);
} else {
    echo "❌ No programado";
}
echo "</p>";

// 5. Verificar directorio
$backupDir = SRAY_WPC_PLUGIN_DIR . 'storage/backups/';
$writable = is_writable($backupDir);
echo "<p>Directorio escribible: " . ($writable ? '✅ SÍ' : '❌ NO') . "</p>";

echo "<hr>";
echo "<p><strong>Si todos los checks son ✅, ¡todo está funcionando correctamente!</strong></p>";
```

Luego acceder a: `http://tu-sitio.com/wp-content/plugins/sray-wp-cloner/check-autobackup.php`

---

## 📞 ¿Necesitas Ayuda?

Si después de seguir esta guía sigues teniendo problemas:

1. **Revisa los logs** en `/storage/logs/`
2. **Activa WP_DEBUG** temporalmente
3. **Verifica los requisitos del sistema**:
   - PHP 7.4+
   - MySQL 5.7+
   - Memoria: 256MB+
   - Extensiones: mysqli, json, zlib

---

## 🎉 ¡Listo para Usar!

Una vez completados todos los pasos, tu sitio tendrá:

✅ **Backups automáticos diarios**  
✅ **Retención inteligente de backups**  
✅ **Notificaciones por email**  
✅ **Restauración con 1 click**  
✅ **Validación de integridad**  
✅ **Múltiples destinos de almacenamiento**

**¡Disfruta de la tranquilidad de tener backups automáticos!** 🚀

---

*Última actualización: ${new Date().toLocaleDateString('es-ES')}*
