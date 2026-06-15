# KARIOKIMXLI - Sistema de Gestión de Karaoke por QR

## 🎤 Descripción

Sistema modular de gestión de karaoke para bares y eventos, donde cada mesa escanea un QR, captura nombre del cantante y canciones, y eso entra a una cola central que el DJ administra desde un panel.

**Propuesta de valor:**
- ✅ Elimina papelitos perdidos o ilegibles
- ✅ Reduce errores de lectura y tiempos muertos
- ✅ Muestra la fila en tiempo real
- ✅ Aplica rotación justa con reglas de cooldown
- ✅ Proporciona métricas valiosas para el dueño del local

---

## 🏗️ Arquitectura Modular

Cada herramienta en su carpeta independiente con composición mediante "mandar llamar":

```
kariokimxli/
├── config/           # Configuraciones globales (DB, reglas de negocio)
├── core/             # Núcleo del sistema (Database, Queue, Validator)
├── modules/          # Módulos por actor
│   ├── client/       # Vista cliente (QR desde mesa)
│   ├── dj/           # Panel del DJ/KJ
│   ├── public-screen/# Pantalla pública de cola
│   └── admin/        # Administración y métricas
├── api/              # API REST para comunicación
├── includes/         # Funciones auxiliares compartidas
├── database/         # Esquema SQL y migraciones
├── storage/          # Logs y caché
└── assets/           # CSS, JS, imágenes
```

### Principio de Composición

Los módulos "mandan llamar" lo que necesitan del core:

```php
// Ejemplo: Cliente solicita canción
modules/client/index.php
    ↓ requiere
includes/security.php (sanitizar datos)
    ↓ requiere
core/Database.php (conectar)
    ↓ instancia
modules/client/SongRequest.php
    ↓ usa reglas de
config/rules.php
    ↓ verifica cooldown en
core/CooldownManager.php
    ↓ guarda en DB
    ↓ retorna vista
modules/client/views/confirmation.php
```

---

## 📋 Estado Actual del Desarrollo

### ✅ Completado

1. **Arquitectura definida** (`ARQUITECTURA.md`)
   - Estructura de directorios modular
   - Flujo de composición "mandar llamar"
   - Principios de diseño claros

2. **Esquema de base de datos** (`database/schema.sql`)
   - Tablas principales: venues, tables, songs, singers, song_requests
   - Tablas de configuración: venue_rules, singer_cooldowns
   - Tablas de métricas: performances, daily_metrics, activity_logs
   - Vistas útiles para consultas frecuentes
   - Triggers para automatización
   - Seeds iniciales con datos de ejemplo

3. **Core del sistema**
   - `core/Database.php` - Singleton de conexión MySQL con PDO
   - `config/rules.php` - Reglas de negocio configurables

4. **Módulo de Cliente (Mesa QR)**
   - `modules/client/index.php` - Formulario de solicitud
   - `modules/client/SongRequest.php` - Procesamiento con validaciones

### 🚧 En Progreso

- [ ] Módulo del DJ (panel de control)
- [ ] Pantalla pública
- [ ] Módulo de administración
- [ ] API REST completa
- [ ] Sistema de notificaciones en tiempo real
- [ ] Modo offline

### 📅 Pendiente (Fase 2+)

- [ ] Búsqueda inteligente de canciones con autocompletado
- [ ] Atajos de teclado para DJ
- [ ] Integración con software de karaoke existente
- [ ] Propinas digitales
- [ ] Gamificación y rankings
- [ ] Dashboard ejecutivo avanzado

---

## 🔧 Instalación Rápida

### Requisitos

- PHP 8.0+
- MySQL 5.7+ o MariaDB 10.3+
- Apache/Nginx con mod_rewrite
- Extensiones: PDO, JSON, MBString

### Pasos

1. **Clonar o copiar el proyecto**
   ```bash
   cd /workspace/kariokimxli
   ```

2. **Configurar base de datos**
   ```bash
   mysql -u root -p < database/schema.sql
   ```

3. **Crear archivo de configuración** (opcional, tiene defaults)
   ```php
   // config/database.php
   return [
       'host' => 'localhost',
       'port' => '3306',
       'database' => 'kariokimxli',
       'username' => 'tu_usuario',
       'password' => 'tu_password',
       'charset' => 'utf8mb4',
   ];
   ```

4. **Generar QRs para las mesas**
   ```sql
   -- Cada mesa ya tiene un qr_token único generado automáticamente
   -- El QR debe apuntar a: https://tudominio.com/modules/client/index.php?table={qr_token}
   SELECT table_number, CONCAT('https://tudominio.com/modules/client/index.php?table=', qr_token) as qr_url
   FROM tables WHERE venue_id = 1;
   ```

5. **Acceder al sistema**
   - **Cliente:** Escanear QR desde la mesa
   - **DJ:** `https://tudominio.com/modules/dj/`
   - **Pantalla pública:** `https://tudominio.com/modules/public-screen/`
   - **Admin:** `https://tudominio.com/modules/admin/`

---

## 📊 Reglas de Negocio Predeterminadas

| Regla | Valor | Descripción |
|-------|-------|-------------|
| `max_requests_per_table` | 2 | Máximo solicitudes activas por mesa |
| `max_songs_per_request` | 3 | Máximo canciones por solicitud |
| `max_requests_per_singer` | 1 | Máximo solicitudes activas por persona |
| `cooldown_turns` | 3 | Turnos de espera antes de repetir |
| `auto_approve` | false | DJ debe aprobar manualmente |
| `new_singer_priority` | true | Priorizar cantantes nuevos |
| `request_expiry_minutes` | 30 | Expiración de pendientes |

Estas reglas pueden modificarse por establecimiento en la tabla `venue_rules`.

---

## 🎯 Caso de Uso Principal

### Escenario: Karina en Mesa 2

1. **Karina escanea QR** de su mesa
2. **Formulario muestra:**
   - Venue: "Karaoke Bar Demo"
   - Mesa: "Mesa 2"
   - Límite: 2 solicitudes activas disponibles

3. **Karina llena datos:**
   - Nombre: "Karina"
   - Tipo: Solo
   - Canciones: 
     1. "La Bikina" - Luis Miguel
     2. "Amor Eterno" - Juan Gabriel
     3. "El Rey" - Vicente Fernández

4. **Sistema valida:**
   - ✅ Karina no está en cooldown
   - ✅ No tiene solicitudes activas
   - ✅ Mesa tiene cupo disponible

5. **Sistema procesa:**
   - Crea/actualiza registro de cantante "Karina"
   - Inserta 3 solicitudes en estado "pending"
   - Calcula prioridad automática (+5 si es nueva)
   - Notifica al DJ

6. **Respuesta a Karina:**
   ```
   ✅ ¡Solicitud enviada!
   Cantante: Karina
   Canción: La Bikina - Luis Miguel
   ⏳ El DJ revisará tu solicitud pronto.
   ⏱️ Tiempo estimado: 12 min
   ```

7. **DJ recibe en panel:**
   ```
   🆕 Nueva solicitud
   Mesa 2 - Karina
   🎵 La Bikina - Luis Miguel
   [Aprobar] [Rechazar] [Ver más]
   ```

8. **DJ aprueba** → Solicitudes pasan a "approved" y se posicionan en cola

9. **Pantalla pública muestra:**
   ```
   🎤 Ahora: Juan - Mesa 5
   ⏭️ Sigue: María - Mesa 3
   📋 En espera:
      3. Karina - Mesa 2 (La Bikina)
      4. Pedro - Mesa 1 (Bohemian Rhapsody)
      ...
   ```

---

## 📈 Métricas Disponibles

El sistema genera automáticamente:

- **Por noche:** Total de solicitudes, canciones cantadas, participantes únicos
- **Por mesa:** Actividad, consumo implícito (si canta más, consume más)
- **Por cantante:** Frecuencia, preferencias, tiempo entre participaciones
- **De cola:** Tiempo promedio de espera, horas pico
- **De catálogo:** Canciones más pedidas, géneros populares

---

## 🔐 Seguridad

- Sanitización de todas las entradas
- Prepared statements (SQL injection prevention)
- Tokens únicos por mesa (no IDs secuenciales expuestos)
- Límites por IP para prevenir abuso
- Logs de auditoría de todas las acciones importantes

---

## 📝 Próximos Pasos Inmediatos

1. **Crear módulo del DJ** (`modules/dj/`)
   - Vista de cola pendiente de aprobación
   - Acciones: aprobar, rechazar, reordenar, priorizar
   - Atajos de teclado
   - Historial de la noche

2. **Crear pantalla pública** (`modules/public-screen/`)
   - Auto-refresh cada 5 segundos
   - Vista actual/siguiente/en espera
   - Diseño atractivo y personalizable

3. **Implementar API básica** (`api/`)
   - GET /queue - Obtener cola actual
   - POST /requests - Crear solicitud
   - PUT /requests/{id}/status - Cambiar estado
   - GET /songs/search - Buscar canciones

4. **Crear archivos de estilo** (`assets/css/`)
   - client.css - Móvil primero
   - dj.css - Desktop optimizado
   - public.css - Pantallas grandes

---

## 🤝 Contribución

Este proyecto sigue principios de:
- **Código modular**: Cada feature en su archivo
- **Bajo acoplamiento**: Los módulos no dependen entre sí directamente
- **Alta cohesión**: Todo lo relacionado está junto
- **Composición sobre herencia**: "Mandar llamar" en lugar de heredar

---

## 📄 Licencia

Proyecto desarrollado para implementación comercial en Mexicali y zona fronteriza.

---

**KARIOKIMXLI** - Sistema de gestión de karaoke por QR para mesas y DJ  
🎤 Hecho en PHP + MySQL con arquitectura modular
