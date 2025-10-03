# 📦 Guía Completa de Instalación - SRAY WP Cloner v1.0.1

## 📋 Requisitos del Sistema

### Requisitos Mínimos
- ✅ **WordPress:** 5.8 o superior
- ✅ **PHP:** 7.4 o superior (Compatible con 8.0, 8.1, 8.2)
- ✅ **MySQL:** 5.6 o superior
- ✅ **Memoria PHP:** 128MB mínimo (256MB recomendado)

### Extensiones PHP Requeridas
- `mysqli` - Conexión a base de datos
- `json` - Manejo de datos JSON
- `zlib` - Compresión de archivos
- `curl` - Conexiones remotas (recomendado)
- `openssl` - Seguridad SSL (recomendado)

---

## 🚀 Instalación en WordPress Limpio

### Paso 1: Subir el Plugin

**Opción A: Desde el Panel de WordPress**
1. Ve a **Plugins > Añadir nuevo**
2. Haz clic en **Subir plugin**
3. Selecciona el archivo ZIP
4. Haz clic en **Instalar ahora**

**Opción B: Manual (FTP/SFTP)**
1. Descomprime el archivo ZIP
2. Sube la carpeta `sray-wp-cloner` a `wp-content/plugins/`
3. Asegúrate de que la estructura sea: `wp-content/plugins/sray-wp-cloner/sray-wp-cloner.php`

### Paso 2: Activar el Plugin

1. Ve a **Plugins** en WordPress
2. Busca "SRAY WP Cloner"
3. Haz clic en **Activar**

### Paso 3: Verificar la Instalación

**Automático - Script de Verificación:**
```
http://tu-sitio.com/wp-content/plugins/sray-wp-cloner/verify-installation.php
```

Este script verificará:
- ✅ 8 tablas de base de datos creadas
- ✅ Todas las columnas necesarias
- ✅ 7 directorios de storage
- ✅ Permisos de escritura
- ✅ Configuración inicial
- ✅ Requisitos del sistema

---

## 📊 Tablas Creadas Automáticamente

Al activar el plugin, se crean 8 tablas:

| # | Tabla | Descripción | Registros Iniciales |
|---|-------|-------------|---------------------|
| 1 | `wp_sray_wpc_sync_logs` | Logs de sincronización | 0 |
| 2 | `wp_sray_wpc_scheduled_tasks` | Tareas programadas | 0 |
| 3 | `wp_sray_wpc_backups` | Backups del sistema | 0 |
| 4 | `wp_sray_wpc_remote_connections` | Conexiones remotas | 0 |
| 5 | `wp_sray_wpc_api_keys` | API Keys | 1 (Master Key) |
| 6 | `wp_sray_wpc_transfers` | Transferencias | 0 |
| 7 | `wp_sray_wpc_search_replace_templates` | Templates S&R | 0 |
| 8 | `wp_sray_wpc_search_replace_history` | Historial S&R | 0 |

---

## 📁 Estructura de Directorios

```
sray-wp-cloner/
├── app/                    # Controladores y vistas
├── assets/                 # CSS y JavaScript
├── core/                   # Núcleo del plugin
├── modules/                # Módulos funcionales
├── storage/                # Almacenamiento (se crea al activar)
│   ├── logs/              # Logs del plugin
│   ├── exports/           # Exportaciones de BD
│   ├── imports/           # Importaciones
│   ├── temp/              # Archivos temporales
│   ├── backups/           # Backups automáticos
│   └── cache/             # Caché del sistema
├── vendor/                 # Dependencias (opcional)
├── sray-wp-cloner.php     # Archivo principal
├── verify-installation.php # Script de verificación
├── migrate-database.php   # Script de migración
└── debug.php              # Script de diagnóstico
```

---

## ✅ Verificación Post-Instalación

### 1. Verificar Dashboard

Accede a:
```
wp-admin/admin.php?page=sray-wp-cloner
```

Deberías ver:
- ✅ Dashboard del plugin
- ✅ Estadísticas del sistema
- ✅ Módulos activos
- ✅ Sin errores

### 2. Verificar Menús

El plugin debe tener estos menús:
- 🏠 **Dashboard** - Página principal
- 💾 **Database Sync** - Sincronización de BD
- 📁 **File Sync** - Sincronización de archivos
- 🌐 **Remote** - Conexiones remotas
- 🔍 **Search & Replace** - Búsqueda y reemplazo
- ⚙️ **Settings** - Configuración

### 3. Verificar Tablas

Ejecuta en MySQL:
```sql
SHOW TABLES LIKE 'wp_sray_wpc_%';
```

Deberías ver 8 tablas.

### 4. Verificar Permisos

```bash
ls -la wp-content/plugins/sray-wp-cloner/storage/
```

Todos los directorios deben ser escribibles.

---

## 🔧 Solución de Problemas Comunes

### Problema 1: Tablas no creadas

**Síntoma:**
```
Error en la base de datos de WordPress: [Table 'wp_sray_wpc_xxx' doesn't exist]
```

**Solución:**
```
http://tu-sitio.com/wp-content/plugins/sray-wp-cloner/install-tables.php
```

O desactiva y reactiva el plugin.

### Problema 2: Columnas faltantes

**Síntoma:**
```
Error: [Unknown column 'xxx' in 'field list']
```

**Solución:**
```
http://tu-sitio.com/wp-content/plugins/sray-wp-cloner/migrate-database.php
```

### Problema 3: Errores de permisos

**Síntoma:**
```
Warning: file_put_contents(): failed to open stream: Permission denied
```

**Solución:**
```bash
chmod -R 755 wp-content/plugins/sray-wp-cloner/storage/
chown -R www-data:www-data wp-content/plugins/sray-wp-cloner/storage/
```

### Problema 4: Notice de traducción (WordPress 6.7+)

**Síntoma:**
```
Notice: Function _load_textdomain_just_in_time was called incorrectly
```

**Solución:**
Ya está corregido en la versión actual. Si persiste, actualiza el plugin.

### Problema 5: Warnings de PHP 8.1+

**Síntoma:**
```
Deprecated: Passing null to parameter
```

**Solución:**
Ya está corregido en la versión actual. Asegúrate de tener la última versión.

---

## 🔄 Migración desde Versión Anterior

Si actualizas desde una versión anterior del plugin:

### Paso 1: Backup

Antes de actualizar:
```bash
# Backup de la base de datos
mysqldump -u usuario -p nombre_bd > backup_antes_actualizacion.sql

# Backup de archivos
cp -r wp-content/plugins/sray-wp-cloner wp-content/plugins/sray-wp-cloner.backup
```

### Paso 2: Actualizar

1. Desactiva el plugin (NO lo elimines)
2. Reemplaza los archivos con la nueva versión
3. Activa el plugin nuevamente

### Paso 3: Migrar Base de Datos

```
http://tu-sitio.com/wp-content/plugins/sray-wp-cloner/migrate-database.php
```

El script:
- ✅ Agrega columnas faltantes (`last_sync`, `reversible`, `status`)
- ✅ Crea tablas nuevas (`api_keys`, `transfers`, `search_replace_*`)
- ✅ Migra API keys desde `wp_options` a tabla
- ✅ Mantiene todos tus datos existentes

---

## 🗑️ Desinstalación

### Desinstalación Estándar

1. Ve a **Plugins** en WordPress
2. Desactiva "SRAY WP Cloner"
3. Haz clic en **Eliminar**

Esto eliminará:
- ✅ Todas las tablas
- ✅ Todas las opciones de configuración
- ✅ Logs y archivos temporales
- ⚠️ Se mantienen: exports, imports, backups (por seguridad)

### Desinstalación Completa (Manual)

Si necesitas eliminar TODO:

```sql
-- Eliminar todas las tablas
DROP TABLE IF EXISTS wp_sray_wpc_sync_logs;
DROP TABLE IF EXISTS wp_sray_wpc_scheduled_tasks;
DROP TABLE IF EXISTS wp_sray_wpc_backups;
DROP TABLE IF EXISTS wp_sray_wpc_remote_connections;
DROP TABLE IF EXISTS wp_sray_wpc_api_keys;
DROP TABLE IF EXISTS wp_sray_wpc_transfers;
DROP TABLE IF EXISTS wp_sray_wpc_search_replace_templates;
DROP TABLE IF EXISTS wp_sray_wpc_search_replace_history;

-- Eliminar opciones
DELETE FROM wp_options WHERE option_name LIKE 'sray_wpc_%';

-- Eliminar capacidades
-- (se eliminan automáticamente al desinstalar)
```

```bash
# Eliminar archivos
rm -rf wp-content/plugins/sray-wp-cloner/
```

---

## 📞 Scripts de Ayuda

El plugin incluye varios scripts de ayuda:

| Script | URL | Descripción |
|--------|-----|-------------|
| **Verificación** | `verify-installation.php` | Verifica instalación completa |
| **Migración** | `migrate-database.php` | Actualiza estructura de BD |
| **Instalación** | `install-tables.php` | Reinstala todas las tablas |
| **Diagnóstico** | `debug.php` | Diagnóstico completo del sistema |

---

## ✅ Checklist de Instalación Exitosa

Marca cada ítem después de verificarlo:

- [ ] Plugin activado sin errores
- [ ] 8 tablas creadas en la base de datos
- [ ] 7 directorios en `storage/` creados
- [ ] Permisos de escritura configurados
- [ ] Dashboard accesible sin errores
- [ ] Todos los menús visibles
- [ ] Script de verificación ejecutado
- [ ] Sin errores en `wp-content/debug.log`
- [ ] Sin warnings de PHP
- [ ] API key maestra guardada (si se mostró)

---

## 🎯 Próximos Pasos

Después de instalar correctamente:

1. **Configura el plugin:**
   ```
   wp-admin/admin.php?page=sray-wp-cloner-settings
   ```

2. **Genera API keys** (si necesitas conexiones remotas):
   ```
   wp-admin/admin.php?page=sray-wpc-remote&tab=api-keys
   ```

3. **Explora los módulos:**
   - Database Sync - Sincronización de base de datos
   - File Sync - Sincronización de archivos
   - Search & Replace - Búsqueda y reemplazo avanzado
   - Auto Backup - Backups automáticos

---

## 📚 Documentación Adicional

- `README.md` - Información general del plugin
- `FIXES-APPLIED.md` - Correcciones aplicadas
- `ADDITIONAL-FIXES.md` - Correcciones adicionales
- `PROJECT-STATUS.md` - Estado del proyecto
- `DEVELOPMENT-PHASES.md` - Fases de desarrollo

---

**Versión:** 1.0.1  
**Fecha:** 2025-09-29  
**Soporte:** Compatible con WordPress 5.8+ y PHP 7.4-8.2+
