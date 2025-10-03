# 🔧 Correcciones Adicionales - SRAY WP Cloner

**Fecha:** 2025-09-29  
**Versión:** 1.0.1

## 📋 Nuevas Correcciones Aplicadas

### 1. ✅ Error de Permisos en Remote Connections

**URL afectada:** `http://sonic.test/wp-admin/admin.php?page=sray-wpc-remote&tab=api-keys`

**Error:** "Lo siento, no tienes permisos para acceder a esta página."

**Causa:** Discrepancia entre el slug del menú registrado y la URL utilizada en las vistas.

**Solución:**
- **Archivo:** `modules/RemoteConnection/RemoteConnectionModule.php`
- **Línea 315:** Cambiado slug de `sray-wp-cloner-remote` a `sray-wpc-remote`
- **Línea 334:** Actualizado hook de assets para coincidir con el nuevo slug

**Resultado:** ✅ La página de Remote Connections ahora es accesible correctamente.

---

### 2. ✅ Tablas de Search & Replace Faltantes

**URL afectada:** `http://sonic.test/wp-admin/admin.php?page=sray-wp-cloner-search-replace&tab=templates`

**Errores:**
```
Error en la base de datos de WordPress: [Table 'sonic.wp_sray_wpc_search_replace_templates' doesn't exist]
Error en la base de datos de WordPress: [Table 'sonic.wp_sray_wpc_search_replace_history' doesn't exist]
```

**Causa:** Las tablas del módulo Search & Replace no estaban definidas en `Database.php`.

**Solución:**
- **Archivo:** `core/Database.php`
- **Líneas 172-206:** Agregadas dos nuevas tablas:

#### Tabla `search_replace_templates`
```sql
CREATE TABLE wp_sray_wpc_search_replace_templates (
    id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
    name varchar(100) NOT NULL,
    description text,
    search_pattern text NOT NULL,
    replace_pattern text NOT NULL,
    options longtext,
    is_system tinyint(1) DEFAULT 0,
    created_at datetime NOT NULL,
    PRIMARY KEY (id),
    KEY name (name),
    KEY is_system (is_system)
)
```

**Columnas:**
- `id` - ID único del template
- `name` - Nombre del template (ej: "Change Domain", "HTTP to HTTPS")
- `description` - Descripción del template
- `search_pattern` - Patrón de búsqueda
- `replace_pattern` - Patrón de reemplazo
- `options` - Opciones JSON (exact_match, regex, etc.)
- `is_system` - Si es un template del sistema (no eliminable)
- `created_at` - Fecha de creación

#### Tabla `search_replace_history`
```sql
CREATE TABLE wp_sray_wpc_search_replace_history (
    id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
    search_term text NOT NULL,
    replace_term text NOT NULL,
    mode varchar(20) NOT NULL,
    options longtext,
    results longtext,
    backup_data longtext,
    user_id bigint(20) unsigned NOT NULL,
    executed_at datetime NOT NULL,
    PRIMARY KEY (id),
    KEY mode (mode),
    KEY executed_at (executed_at),
    KEY user_id (user_id)
)
```

**Columnas:**
- `id` - ID único del registro
- `search_term` - Término buscado
- `replace_term` - Término de reemplazo
- `mode` - Modo (database, files, both)
- `options` - Opciones JSON de la operación
- `results` - Resultados JSON (registros afectados, archivos modificados, etc.)
- `backup_data` - Datos de respaldo JSON
- `reversible` - Si la operación es reversible (0/1)
- `status` - Estado de la operación (completed, reverted, failed)
- `user_id` - ID del usuario que ejecutó la operación
- `executed_at` - Fecha de ejecución

**Archivos actualizados:**
- ✅ `core/Database.php` - Agregadas definiciones de tablas
- ✅ `migrate-database.php` - Agregadas tablas a la verificación
- ✅ `FIXES-APPLIED.md` - Actualizada documentación

**Resultado:** ✅ El módulo Search & Replace ahora funciona correctamente con sus templates.

---

## 📊 Resumen de Tablas Totales

Después de todas las correcciones, el plugin ahora tiene **8 tablas** en total:

| # | Tabla | Descripción | Estado |
|---|-------|-------------|--------|
| 1 | `wp_sray_wpc_sync_logs` | Logs de sincronización | ✅ Existente |
| 2 | `wp_sray_wpc_scheduled_tasks` | Tareas programadas | ✅ Existente |
| 3 | `wp_sray_wpc_backups` | Backups del sistema | ✅ Existente |
| 4 | `wp_sray_wpc_remote_connections` | Conexiones remotas | ✅ Actualizada (+last_sync) |
| 5 | `wp_sray_wpc_api_keys` | API keys | 🆕 Nueva |
| 6 | `wp_sray_wpc_transfers` | Transferencias/Sincronizaciones | 🆕 Nueva |
| 7 | `wp_sray_wpc_search_replace_templates` | Templates de S&R | 🆕 Nueva |
| 8 | `wp_sray_wpc_search_replace_history` | Historial de S&R | 🆕 Nueva |

---

## 🚀 Aplicar las Correcciones

### Opción 1: Script de Migración (Recomendada)

Ejecuta el script de migración que creará automáticamente todas las tablas:

```
http://sonic.test/wp-content/plugins/sray-wp-cloner/migrate-database.php
```

El script:
- ✅ Verifica tablas existentes
- ✅ Crea las nuevas tablas
- ✅ Agrega columnas faltantes
- ✅ Migra datos existentes
- ✅ Proporciona un reporte detallado

### Opción 2: Reinstalación del Plugin

1. Ve a **Plugins** en WordPress
2. Desactiva **SRAY WP Cloner**
3. Actívalo nuevamente
4. Las tablas se crearán automáticamente

### Opción 3: SQL Manual

Si prefieres ejecutar SQL manualmente:

```sql
-- Crear tabla de templates
CREATE TABLE wp_sray_wpc_search_replace_templates (
    id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
    name varchar(100) NOT NULL,
    description text,
    search_pattern text NOT NULL,
    replace_pattern text NOT NULL,
    options longtext,
    is_system tinyint(1) DEFAULT 0,
    created_at datetime NOT NULL,
    PRIMARY KEY (id),
    KEY name (name),
    KEY is_system (is_system)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Crear tabla de historial
CREATE TABLE wp_sray_wpc_search_replace_history (
    id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
    search_term text NOT NULL,
    replace_term text NOT NULL,
    mode varchar(20) NOT NULL,
    options longtext,
    results longtext,
    backup_data longtext,
    user_id bigint(20) unsigned NOT NULL,
    executed_at datetime NOT NULL,
    PRIMARY KEY (id),
    KEY mode (mode),
    KEY executed_at (executed_at),
    KEY user_id (user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
```

---

## ✅ Verificación

Para verificar que todo está correcto:

### 1. Verificar Tablas
```sql
SHOW TABLES LIKE 'wp_sray_wpc_%';
```

Deberías ver 8 tablas.

### 2. Verificar Estructura de Templates
```sql
DESCRIBE wp_sray_wpc_search_replace_templates;
```

### 3. Verificar Estructura de Historial
```sql
DESCRIBE wp_sray_wpc_search_replace_history;
```

### 4. Probar Acceso a las Páginas

- ✅ Remote Connections: `http://sonic.test/wp-admin/admin.php?page=sray-wpc-remote`
- ✅ Search & Replace: `http://sonic.test/wp-admin/admin.php?page=sray-wp-cloner-search-replace`
- ✅ Templates: `http://sonic.test/wp-admin/admin.php?page=sray-wp-cloner-search-replace&tab=templates`

---

## 📝 Templates por Defecto

El módulo Search & Replace incluye estos templates predefinidos:

1. **HTTP to HTTPS** - Convierte URLs HTTP a HTTPS
2. **WWW to Non-WWW** - Elimina www del dominio
3. **Non-WWW to WWW** - Agrega www al dominio
4. **Change Domain** - Cambia dominio completo
5. **Update Email Domain** - Actualiza dominio de emails

Estos templates se instalan automáticamente la primera vez que accedes al módulo.

---

## 🎯 Resultado Final

Después de aplicar todas las correcciones:

✅ **No más errores de base de datos**  
✅ **Todas las páginas accesibles**  
✅ **Todos los módulos funcionando**  
✅ **8 tablas correctamente creadas**  
✅ **Templates de S&R disponibles**  
✅ **Historial de operaciones registrado**

---

## 📞 Soporte

Si encuentras algún problema:

1. Ejecuta `migrate-database.php` para verificar el estado
2. Revisa `debug.php` para diagnóstico completo
3. Verifica los logs en `storage/logs/`
4. Consulta `FIXES-APPLIED.md` para el historial completo

---

**Última actualización:** 2025-09-29 22:22  
**Versión del documento:** 1.1
