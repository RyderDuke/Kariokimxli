# 🚀 KARIOKIMXLI - Guía de Instalación Rápida

## Caso Práctico: Karina en Mesa 2

**Escenario:** Karina llega al bar, se sienta en la Mesa 2, escanea el QR y pide 3 canciones.

### Paso a Paso del Flujo

```
1. Karina escanea QR → https://kariokimxli.local/modules/client/?table={qr_token}
2. Sistema identifica: Mesa 2, Venue "Karaoke Bar Central"
3. Karina llena formulario:
   - Nombre: "Karina"
   - Tipo: Solo
   - Canciones: 
     * La Bikina - Luis Miguel
     * El Triste - José José
     * Amor Eterno - Juan Gabriel
4. Sistema valida:
   ✓ Mesa 2 tiene 0 solicitudes activas (límite: 2)
   ✓ Karina no tiene solicitudes activas (límite: 1)
   ✓ Karina nunca ha cantado → Sin cooldown
   ✓ Karina es nueva → +5 de prioridad
5. Se crean 3 registros en song_requests:
   - singer_id: 1 (Karina, creada automáticamente)
   - table_id: 2
   - status: 'pending' (espera aprobación del DJ)
   - priority: 5 (boost por nuevo cantante)
6. DJ recibe notificación: "Nueva solicitud de Karina desde Mesa 2"
7. DJ revisa panel y aprueba las 3 canciones
8. Sistema calcula posición: #3 (hay 2 canciones antes)
9. Karina ve en su celular: "Estás en posición 3, espera ~12 minutos"
10. Cuando faltan 2 turnos, Karina recibe notificación: "¡Prepárate!"
11. DJ marca como "Siguiente" → Karina aparece en pantalla pública
12. DJ marca como "Reproduciendo" → Suena la canción
13. DJ marca como "Completada" → Se actualizan métricas
```

---

## Requisitos del Sistema

### Mínimos
- PHP 7.4 o superior
- MySQL 5.7 o MariaDB 10.3
- 512 MB RAM
- 1 GB de almacenamiento
- Servidor web (Apache/Nginx)

### Recomendados
- PHP 8.1+
- MySQL 8.0 o MariaDB 10.6
- 2 GB RAM
- 5 GB almacenamiento (para logs y métricas)
- SSL/TLS para producción

---

## Instalación Paso a Paso

### 1. Clonar/Descargar el Proyecto

```bash
cd /var/www/html
# Si usas git:
git clone <repo-url> kariokimxli
# O copia los archivos manualmente a:
# /workspace/kariokimxli/
```

### 2. Crear Base de Datos

```bash
mysql -u root -p
```

```sql
CREATE DATABASE kariokimxli CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER 'karioki_user'@'localhost' IDENTIFIED BY 'tu_password_seguro';
GRANT ALL PRIVILEGES ON kariokimxli.* TO 'karioki_user'@'localhost';
FLUSH PRIVILEGES;
EXIT;
```

### 3. Importar Esquema

```bash
mysql -u karioki_user -p kariokimxli < /workspace/kariokimxli/database/schema.sql
```

### 4. Configurar Conexión a BD

Crea el archivo `config/database.php`:

```php
<?php
return [
    'host' => 'localhost',
    'port' => '3306',
    'database' => 'kariokimxli',
    'username' => 'karioki_user',
    'password' => 'tu_password_seguro',
    'charset' => 'utf8mb4',
    'options' => [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]
];
```

### 5. Configurar Servidor Web

#### Apache (.htaccess)

Crea `public/.htaccess`:

```apache
RewriteEngine On
RewriteCond %{REQUEST_FILENAME} !-f
RewriteCond %{REQUEST_FILENAME} !-d
RewriteRule ^(.*)$ index.php?url=$1 [QSA,L]
```

#### Nginx

```nginx
server {
    listen 80;
    server_name kariokimxli.local;
    root /workspace/kariokimxli/public;
    index index.php;

    location / {
        try_files $uri $uri/ /index.php?$query_string;
    }

    location ~ \.php$ {
        fastcgi_pass unix:/var/run/php/php8.1-fpm.sock;
        fastcgi_index index.php;
        include fastcgi_params;
    }
}
```

### 6. Generar QRs para Mesas

Los QRs ya están creados en el seed. Para generar nuevos:

```php
<?php
require_once 'core/Database.php';
use KariokiMXLI\Core\Database;

$db = Database::getInstance();

// Generar QR para nueva mesa
$tableNumber = '6';
$qrToken = hash('sha256', 'mesa6_' . time() . '_random');

$db->execute(
    "INSERT INTO tables (venue_id, table_number, qr_code, zone) VALUES (?, ?, ?, ?)",
    [1, $tableNumber, $qrToken, 'Principal']
);

// URL para el QR
$qrUrl = "https://kariokimxli.local/modules/client/?table={$qrToken}";
echo "QR para Mesa {$tableNumber}: {$qrUrl}";
```

Usa una librería como [phpqrcode](https://github.com/t0k4rt/phpqrcode) para generar el código QR visual.

### 7. Permisos de Archivos

```bash
chmod -R 755 /workspace/kariokimxli
chmod -R 777 /workspace/kariokimxli/storage/logs
```

### 8. Verificar Instalación

Accede a:
- **Cliente (QR):** `http://kariokimxli.local/modules/client/?table={qr_token}`
- **DJ Panel:** `http://kariokimxli.local/modules/dj/?demo=1`
- **Pantalla Pública:** `http://kariokimxli.local/modules/public-screen/`
- **Admin:** `http://kariokimxli.local/modules/admin/?demo=1`

---

## URLs de Ejemplo con Datos de Prueba

### Mesas Disponibles (del seed)

| Mesa | Token QR (simplificado) | URL |
|------|------------------------|-----|
| 1 | `mesa1_central` | `?table=abc123...` (hash completo) |
| 2 | `mesa2_central` | `?table=def456...` ← **Karina usa esta** |
| 3 | `mesa3_central` | `?table=ghi789...` |
| 4 | `mesa4_central` (VIP) | `?table=jkl012...` |
| 5 | `mesa5_central` (VIP) | `?table=mno345...` |

Para obtener el hash exacto:

```sql
SELECT table_number, qr_code FROM tables WHERE venue_id = 1;
```

---

## Configuración de Reglas Personalizadas

Edita `config/rules.php` para ajustar:

```php
'max_solicitudes_por_mesa' => 2,        // Cambiar límite por mesa
'cooldown_turnos' => 3,                 // Turnos entre repetición
'prioridad_nuevos_cantantes' => true,   // Activar/desactivar boost
'tiempo_promedio_cancion_segundos' => 240, // Para cálculo de espera
```

O usa la tabla `venue_rules` en BD para reglas por venue:

```sql
INSERT INTO venue_rules (venue_id, rule_key, rule_value, rule_type)
VALUES (1, 'max_requests_per_table', '3', 'int');
```

---

## Comandos Útiles

### Ver cola actual

```sql
SELECT * FROM v_current_queue WHERE venue_id = 1;
```

### Resetear cola del día

```sql
UPDATE song_requests 
SET status = 'cancelled' 
WHERE venue_id = 1 
AND DATE(requested_at) = CURDATE() 
AND status NOT IN ('sung', 'skipped');
```

### Exportar métricas del día

```sql
SELECT * FROM performances 
WHERE venue_id = 1 
AND DATE(performed_at) = CURDATE();
```

### Limpiar logs antiguos

```sql
DELETE FROM activity_logs 
WHERE created_at < DATE_SUB(NOW(), INTERVAL 90 DAY);
```

---

## Solución de Problemas

### Error: "Database connection failed"

1. Verifica que MySQL esté corriendo: `systemctl status mysql`
2. Revisa credenciales en `config/database.php`
3. Confirma que el usuario tenga permisos: `SHOW GRANTS FOR 'karioki_user'@'localhost';`

### Error: "Mesa no encontrada"

1. Verifica que el QR token sea correcto
2. Confirma que la mesa esté activa: `SELECT * FROM tables WHERE qr_code = '...'`
3. Revisa que el venue esté activo

### El DJ no ve las solicitudes

1. Verifica el estado: `SELECT status FROM song_requests WHERE id = ...`
2. Confirma que requiera aprobación: `SELECT rule_value FROM venue_rules WHERE rule_key = 'auto_approve'`
3. Revisa notificaciones del DJ en la tabla `notifications`

### Las canciones no aparecen en pantalla pública

1. Verifica que haya al menos una con status 'playing' o 'ready'
2. Revisa el refresh de la página (meta tag http-equiv)
3. Confirma que el venue esté configurado correctamente

---

## Siguientes Pasos

1. **Personalizar branding:** Edita colores y logo en `venues.config`
2. **Agregar catálogo:** Importa canciones desde CSV o usa el formulario admin
3. **Configurar notificaciones:** Integra con WhatsApp/SMS si lo necesitas
4. **Capacitar al DJ:** Usa la guía de atajos de teclado
5. **Probar en vivo:** Haz una prueba con 2-3 mesas antes del lanzamiento

---

## Soporte

Para dudas o problemas:
- Revisa `DOCUMENTO_FUNCIONAL.md` para especificaciones completas
- Consulta `ARQUITECTURA.md` para entender el diseño
- Revisa los logs en `storage/logs/`

---

**¡Listo! Tu sistema KARIOKIMXLI está operativo.** 🎤🎉
