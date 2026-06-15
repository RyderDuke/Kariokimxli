# KARIOKIMXLI - Arquitectura Modular PHP/MySQL

## Principio de Diseño
Cada herramienta/módulo en su carpeta independiente con composición mediante "mandar llamar" para satisfacer necesidades específicas de forma rápida y mantenible.

## Estructura de Directorios

```
kariokimxli/
├── config/                      # Configuraciones globales
│   ├── database.php             # Conexión a MySQL
│   ├── app.php                  # Constantes y configuración general
│   └── rules.php                # Reglas de negocio (cooldown, límites, etc.)
│
├── core/                        # Núcleo del sistema (no modificable por módulos)
│   ├── Bootstrap.php            # Inicialización del sistema
│   ├── Database.php             # Clase singleton de conexión DB
│   ├── Queue.php                # Lógica de cola inteligente
│   ├── Validator.php            # Validaciones de datos
│   ├── CooldownManager.php      # Gestión de cooldowns por cantante
│   └── Notification.php         # Sistema de notificaciones
│
├── modules/                     # Módulos independientes por actor
│   │
│   ├── client/                  # Módulo para clientes (QR)
│   │   ├── index.php            # Punto de entrada (formulario)
│   │   ├── SongRequest.php      # Lógica de solicitud de canciones
│   │   ├── CatalogSearch.php    # Búsqueda de canciones
│   │   ├── StatusCheck.php      # Verificar estado de solicitudes
│   │   └── views/               # Vistas del cliente
│   │       ├── form.php
│   │       ├── confirmation.php
│   │       └── status.php
│   │
│   ├── dj/                      # Módulo para DJ/KJ
│   │   ├── index.php            # Panel principal
│   │   ├── QueueManager.php     # Gestión de cola
│   │   ├── SongController.php   # Control de reproducción
│   │   ├── PriorityManager.php  # Prioridades y urgencias
│   │   ├── Shortcuts.php        # Atajos de teclado
│   │   └── views/               # Vistas del DJ
│   │       ├── dashboard.php
│   │       ├── queue.php
│   │       ├── history.php
│   │       └── settings.php
│   │
│   ├── public-screen/           # Pantalla pública
│   │   ├── index.php            # Vista pública
│   │   ├── DisplayQueue.php     # Mostrar cola actual
│   │   ├── Announcements.php    # Anuncios y promociones
│   │   └── views/
│   │       ├── queue-display.php
│   │       ├── current-singer.php
│   │       └── promotions.php
│   │
│   └── admin/                   # Administración del negocio
│       ├── index.php            # Dashboard ejecutivo
│       ├── Metrics.php          # Métricas y KPIs
│       ├── Reports.php          # Reportes
│       ├── TableManagement.php  # Gestión de mesas
│       └── views/
│           ├── dashboard.php
│           ├── metrics.php
│           ├── reports.php
│           └── tables.php
│
├── api/                         # API REST para comunicación entre módulos
│   ├── index.php                # Router principal
│   ├── requests.php             # Endpoints para solicitudes
│   ├── queue.php                # Endpoints para cola
│   ├── songs.php                # Endpoints para catálogo
│   └── notifications.php        # Endpoints para notificaciones
│
├── includes/                    # Funciones auxiliares compartidas
│   ├── helpers.php              # Funciones utilitarias
│   ├── auth.php                 # Autenticación ligera
│   └── security.php             # Seguridad y sanitización
│
├── database/                    # Base de datos
│   ├── schema.sql               # Esquema completo
│   ├── migrations/              # Migraciones versionadas
│   │   ├── 001_initial_schema.sql
│   │   ├── 002_add_cooling_rules.sql
│   │   └── 003_add_metrics_tables.sql
│   └── seeds/                   # Datos de prueba
│       └── sample_songs.sql
│
├── storage/                     # Archivos generados
│   ├── logs/                    # Logs del sistema
│   │   ├── app.log
│   │   └── error.log
│   └── cache/                   # Cache temporal
│       └── queue_cache.json
│
├── assets/                      # Recursos estáticos
│   ├── css/
│   │   ├── main.css
│   │   ├── client.css
│   │   ├── dj.css
│   │   └── public.css
│   ├── js/
│   │   ├── main.js
│   │   ├── client.js
│   │   ├── dj.js
│   │   └── public-screen.js
│   └── images/
│       ├── logo.png
│       └── qr-templates/
│
├── index.php                    # Punto de entrada principal (redirecciona)
├── .htaccess                    # Rewrite rules para Apache
└── README.md                    # Documentación
```

## Flujo de Composición "Mandar Llamar"

### Ejemplo 1: Cliente solicita canción

```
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
    ↓ dispara notificación
core/Notification.php
    ↓ retorna vista
modules/client/views/confirmation.php
```

### Ejemplo 2: DJ aprueba canción

```
modules/dj/index.php
    ↓ carga
modules/dj/QueueManager.php
    ↓ consulta
api/queue.php (vía llamada interna)
    ↓ aplica prioridades
core/Queue.php
    ↓ actualiza estado
    ↓ notifica al cliente
core/Notification.php
    ↓ refresca vista
modules/dj/views/queue.php
```

### Ejemplo 3: Pantalla pública muestra cola

```
modules/public-screen/index.php
    ↓ cada 5 segundos llama
api/queue.php?current=true
    ↓ formatea para display
modules/public-screen/DisplayQueue.php
    ↓ renderiza
modules/public-screen/views/queue-display.php
```

## Principios de Modularidad

1. **Independencia**: Cada módulo puede funcionar por sí solo si se le proveen las dependencias del core
2. **Composición sobre herencia**: Los módulos "mandan llamar" lo que necesitan, no heredan comportamientos
3. **Responsabilidad única**: Cada archivo tiene una sola razón para cambiar
4. **Bajo acoplamiento**: Los módulos no se llaman entre sí directamente, usan el core o API
5. **Alta cohesión**: Todo lo relacionado con un actor está en su carpeta de módulo

## Ventajas de Esta Arquitectura

- **Rápido desarrollo**: Nuevas features se agregan en módulos sin tocar el core
- **Fácil mantenimiento**: Si falla el módulo de DJ, el de cliente sigue funcionando
- **Escalable**: Se pueden añadir más módulos (ej: `mobile-app`, `kiosk`) sin reestructurar
- **Testeable**: Cada módulo puede probarse independientemente
- **Despliegue flexible**: Se puede actualizar un módulo sin detener todo el sistema

## Siguiente Paso

Generar el esquema de base de datos y los archivos core fundamentales para comenzar el desarrollo del MVP.
