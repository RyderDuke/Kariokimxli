# KARIOKIMXLI - Documento Funcional Completo

## 1. Visión General del Producto

**Nombre:** KARIOKIMXLI  
**Tagline:** Sistema de gestión de karaoke por QR para mesas y DJ  
**Mercado objetivo:** Bares de karaoke en Mexicali y zona fronteriza  
**Modelo de negocio:** SaaS mensual por local + licencias por evento

### Propuesta de Valor Principal

KARIOKIMXLI resuelve los problemas operativos reales de los bares de karaoke:
- Elimina papelitos perdidos o ilegibles
- Reduce errores de lectura y tiempos muertos
- Muestra la fila en tiempo real
- Aplica rotación justa con reglas de cooldown
- Proporciona métricas valiosas para el dueño del local

---

## 2. Arquitectura Técnica

### Principio de Diseño: "Mandar Llamar"

Cada módulo es independiente y "manda llamar" únicamente lo que necesita del core:

```
┌─────────────────────────────────────────────────────────┐
│                    Módulos (Independientes)              │
├──────────────┬──────────────┬──────────────┬────────────┤
│   Client     │      DJ      │ Public Screen│   Admin    │
│  (QR Mesa)   │   (Panel)    │  (Pantalla)  │(Métricas)  │
└──────┬───────┴──────┬───────┴──────┬───────┴─────┬──────┘
       │              │              │             │
       └──────────────┼──────────────┼─────────────┘
                      │              │
       ┌──────────────▼──────────────▼──────────────┐
       │           Core (Núcleo Compartido)          │
       │  Database │ Queue │ Validator │ Cooldown   │
       └──────────────────────┬──────────────────────┘
                              │
       ┌──────────────────────▼──────────────────────┐
       │         Configuración & Reglas              │
       │    config/database.php │ config/rules.php   │
       └─────────────────────────────────────────────┘
```

### Estructura de Directorios

```
kariokimxli/
├── config/                      # Configuraciones globales
│   ├── database.php             # Conexión a MySQL
│   ├── app.php                  # Constantes generales
│   └── rules.php                # Reglas de negocio
│
├── core/                        # Núcleo (no modificable por módulos)
│   ├── Bootstrap.php            # Inicialización
│   ├── Database.php             # Singleton PDO
│   ├── Queue.php                # Lógica de cola inteligente
│   ├── Validator.php            # Validaciones
│   ├── CooldownManager.php      # Gestión de cooldowns
│   └── Notification.php         # Notificaciones
│
├── modules/                     # Módulos por actor
│   ├── client/                  # Vista cliente (QR)
│   │   ├── index.php            # Formulario
│   │   ├── SongRequest.php      # Procesamiento
│   │   ├── CatalogSearch.php    # Búsqueda
│   │   ├── StatusCheck.php      # Ver estado
│   │   └── views/               # Vistas
│   │
│   ├── dj/                      # Panel DJ
│   │   ├── index.php            # Dashboard
│   │   ├── QueueManager.php     # Gestión cola
│   │   ├── SongController.php   # Control reproducción
│   │   ├── PriorityManager.php  # Prioridades
│   │   ├── Shortcuts.php        # Atajos teclado
│   │   └── views/
│   │
│   ├── public-screen/           # Pantalla pública
│   │   ├── index.php
│   │   ├── DisplayQueue.php
│   │   ├── Announcements.php
│   │   └── views/
│   │
│   └── admin/                   # Administración
│       ├── index.php
│       ├── Metrics.php
│       ├── Reports.php
│       ├── TableManagement.php
│       └── views/
│
├── api/                         # API REST
│   ├── index.php                # Router
│   ├── requests.php             # Endpoints solicitudes
│   ├── queue.php                # Endpoints cola
│   ├── songs.php                # Endpoints canciones
│   └── notifications.php        # Endpoints notificaciones
│
├── includes/                    # Helpers compartidos
│   ├── helpers.php
│   ├── auth.php
│   └── security.php
│
├── database/                    # Base de datos
│   ├── schema.sql
│   ├── migrations/
│   └── seeds/
│
├── storage/                     # Archivos generados
│   ├── logs/
│   └── cache/
│
└── assets/                      # Recursos estáticos
    ├── css/
    ├── js/
    └── images/
```

---

## 3. Modelo de Datos

### Entidades Principales

#### 3.1 Venue (Establecimiento)
- Soporta multi-tenant desde el inicio
- Configuración personalizada por local
- Branding (colores, logo)

#### 3.2 Table (Mesa/Zona)
- Token QR único e irrepetible
- Límite configurable de solicitudes activas
- Estado activo/inactivo

#### 3.3 Singer (Cantante)
- Identificación ligera (nombre/alias)
- Historial acumulado por venue
- Sistema de reputación
- Lista negra opcional

#### 3.4 Song (Canción)
- Catálogo global + específico por venue
- Metadatos: género, duración, idioma
- Contadores de popularidad

#### 3.5 SongRequest (Solicitud)
- Estados: pending → approved → ready → playing → sung
- Tipos: solo, duet, group
- Prioridad configurable
- Dedicatorias opcionales

#### 3.6 Performance (Historial)
- Registro denormalizado para métricas rápidas
- Fecha, duración real, propinas

### Relaciones Clave

```
Venue (1) ── (N) Table
Venue (1) ── (N) Song (opcional, puede ser global)
Venue (1) ── (N) Singer
Venue (1) ── (N) SongRequest
Table (1) ── (N) SongRequest
Singer (1) ── (N) SongRequest
SongRequest (1) ── (0..1) Song
```

---

## 4. Reglas de Negocio Detalladas

### 4.1 Límites y Restricciones

| Concepto | Límite Default | Configurable |
|----------|---------------|--------------|
| Solicitudes activas por mesa | 2 | Sí |
| Canciones por solicitud | 3 | Sí |
| Solicitudes activas por cantante | 1 | Sí |
| Turnos de cooldown | 3 | Sí |
| Expiración de pendiente | 30 min | Sí |
| Tamaño máximo de grupo | 5 | Sí |

### 4.2 Sistema de Prioridad Automática

La prioridad se calcula sumando bonus:

```
Prioridad Base: 0

+5 si es cantante nuevo (nunca ha cantado)
+3 si es primera vez esta noche
+2 si es participación grupal (dueto/grupo)
+1 si tiene dedicatoria
+1 por cada 10 min de espera (tope: +5)
```

### 4.3 Cooldown por Cantante

**Objetivo:** Evitar que una persona cante 3 veces seguidas

**Mecánica:**
1. Cuando una solicitud es aprobada, se registra el cooldown
2. El cantante debe esperar N turnos completados antes de pedir otra
3. El sistema verifica automáticamente al intentar nueva solicitud

**Excepciones:**
- DJ puede override manual
- Eventos especiales (cumpleaños, concursos)

### 4.4 Estados de la Cola

```
┌─────────────┐
│  PENDING    │ ← Recién creada, espera aprobación DJ
└──────┬──────┘
       │ DJ aprueba
       ▼
┌─────────────┐
│  APPROVED   │ ← En cola oficial, posición asignada
└──────┬──────┘
       │ Falta 1 turno
       ▼
┌─────────────┐
│   READY     │ ← Próxima a sonar, notificar al cliente
└──────┬──────┘
       │ DJ inicia reproducción
       ▼
┌─────────────┐
│   PLAYING   │ ← Sonando actualmente
└──────┬──────┘
       │ Termina canción
       ▼
┌─────────────┐
│    SUNG     │ ← Completada exitosamente (estado final)
└─────────────┘

Estados alternativos desde cualquier punto:
- CANCELLED: Por DJ o cliente
- SKIPPED: Se saltó el turno (no-show)
- EXPIRED: Tiempo límite excedido en pending
```

---

## 5. Flujos Principales

### 5.1 Cliente Solicita Canción (QR)

```
┌──────────────────────────────────────────────────────────┐
│ 1. Cliente escanea QR desde mesa                         │
│    URL: /modules/client/index.php?table={qr_token}       │
└────────────────────┬─────────────────────────────────────┘
                     │
                     ▼
┌──────────────────────────────────────────────────────────┐
│ 2. Sistema valida token de mesa                          │
│    - Busca en DB tables WHERE qr_token = ?               │
│    - Verifica is_active = TRUE                           │
│    - Carga reglas del venue                              │
└────────────────────┬─────────────────────────────────────┘
                     │
                     ▼
┌──────────────────────────────────────────────────────────┐
│ 3. Muestra formulario                                    │
│    - Nombre del cantante                                 │
│    - Tipo de participación (solo/dueto/grupo)            │
│    - Hasta 3 canciones (búsqueda en catálogo)            │
│    - Dedicatoria opcional                                │
└────────────────────┬─────────────────────────────────────┘
                     │
                     ▼
┌──────────────────────────────────────────────────────────┐
│ 4. Cliente envía formulario                              │
└────────────────────┬─────────────────────────────────────┘
                     │
                     ▼
┌──────────────────────────────────────────────────────────┐
│ 5. Sistema valida reglas                                 │
│    ✓ Límite de solicitudes por mesa                      │
│    ✓ Límite de solicitudes por cantante                  │
│    ✓ Cooldown del cantante                               │
│    ✓ Formato de datos                                    │
└────────────────────┬─────────────────────────────────────┘
                     │
                     ▼
┌──────────────────────────────────────────────────────────┐
│ 6. Procesa solicitud                                     │
│    - Busca/crea registro del cantante                    │
│    - Calcula prioridad automática                        │
│    - Inserta en song_requests (status=pending)           │
│    - Actualiza contador de canciones                     │
│    - Registra en activity_logs                           │
│    - Crea notificación para DJ                           │
└────────────────────┬─────────────────────────────────────┘
                     │
                     ▼
┌──────────────────────────────────────────────────────────┐
│ 7. Muestra confirmación                                  │
│    - Mensaje de éxito                                    │
│    - Tiempo estimado de espera                           │
│    - Estado: "El DJ revisará tu solicitud"               │
└──────────────────────────────────────────────────────────┘
```

### 5.2 DJ Gestiona Cola

```
┌──────────────────────────────────────────────────────────┐
│ 1. DJ accede al panel                                    │
│    URL: /modules/dj/index.php                            │
└────────────────────┬─────────────────────────────────────┘
                     │
                     ▼
┌──────────────────────────────────────────────────────────┐
│ 2. Panel muestra 3 secciones                             │
│    ┌────────────────────────────────────────────┐        │
│    │ PENDIENTES (requieren aprobación)          │        │
│    │ - Mesa 2: Karina - La Bikina               │        │
│    │ - Mesa 5: Juan - Bohemian Rhapsody         │        │
│    │ [Aprobar] [Rechazar] [Ver más]             │        │
│    └────────────────────────────────────────────┘        │
│    ┌────────────────────────────────────────────┐        │
│    │ COLA ACTUAL (aprobadas)                    │        │
│    │ 1. María - Mesa 3 - Amor Eterno [playing]  │        │
│    │ 2. Pedro - Mesa 1 - El Rey [ready]         │        │
│    │ 3. Karina - Mesa 2 - La Bikina             │        │
│    │ [Mover arriba] [Mover abajo] [Saltar]      │        │
│    └────────────────────────────────────────────┘        │
│    ┌────────────────────────────────────────────┐        │
│    │ HISTORIAL DE LA NOCHE                      │        │
│    │ Cantadas: 15 | Omitidas: 2 | Canceladas: 1 │        │
│    └────────────────────────────────────────────┘        │
└────────────────────┬─────────────────────────────────────┘
                     │
                     ▼
┌──────────────────────────────────────────────────────────┐
│ 3. DJ realiza acciones                                   │
│                                                          │
│    APROBAR:                                              │
│    - Cambia status: pending → approved                   │
│    - Asigna posición en cola                             │
│    - Notifica al cliente                                 │
│                                                          │
│    REORDENAR:                                            │
│    - Arrastra y suelta (drag & drop)                     │
│    - O usa flechas arriba/abajo                          │
│    - Actualiza position_in_queue en DB                   │
│                                                          │
│    PRIORIZAR:                                            │
│    - Click en estrella ⭐                                │
│    - Aumenta priority field                              │
│    - Sube en la cola automáticamente                     │
│                                                          │
│    SALTAR:                                               │
│    - Confirma acción                                     │
│    - Cambia status: ready → skipped                      │
│    - Motivo opcional                                     │
│    - Pasa al siguiente automáticamente                   │
│                                                          │
│    INICIAR REPRODUCCIÓN:                                 │
│    - Cambia status: ready → playing                      │
│    - Marca started_at                                    │
│    - Notifica "ahora estás sonando"                      │
│                                                          │
│    COMPLETAR:                                            │
│    - Cambia status: playing → sung                       │
│    - Marca completed_at                                  │
│    - Actualiza stats del cantante                        │
│    - Inserta en performances                             │
│    - Decrementa cooldown de otros cantantes              │
└──────────────────────────────────────────────────────────┘
```

### 5.3 Pantalla Pública Muestra Cola

```
┌──────────────────────────────────────────────────────────┐
│ 1. Pantalla carga vista pública                          │
│    URL: /modules/public-screen/index.php                 │
│    Auto-refresh: cada 5 segundos                         │
└────────────────────┬─────────────────────────────────────┘
                     │
                     ▼
┌──────────────────────────────────────────────────────────┐
│ 2. Diseño visual atractivo                               │
│                                                          │
│    ┌──────────────────────────────────────────────┐      │
│    │        🎤 KARAOKE BAR DEMO 🎤                │      │
│    │                                              │      │
│    │    AHORA:                                    │      │
│    │    ╔══════════════════════════════════╗      │      │
│    │    ║  María - Mesa 3                  ║      │      │
│    │    ║  "Amor Eterno" - Juan Gabriel    ║      │      │
│    │    ╚══════════════════════════════════╝      │      │
│    │                                              │      │
│    │    SIGUE:                                    │      │
│    │    👉 Pedro - Mesa 1 - "El Rey"              │      │
│    │                                              │      │
│    │    EN ESPERA:                                │      │
│    │    3. Karina - Mesa 2 (12 min)               │      │
│    │    4. Luis - Mesa 4 (16 min)                 │      │
│    │    5. Ana y Carlos - Mesa 6 (20 min)         │      │
│    │    ...                                       │      │
│    └──────────────────────────────────────────────┘      │
│                                                          │
│    [Logo del bar]                                        │
│    Promo: "2x1 en cervezas mientras esperas"             │
└──────────────────────────────────────────────────────────┘
```

---

## 6. API REST (Endpoints)

### 6.1 Solicitudes

| Método | Endpoint | Descripción | Auth |
|--------|----------|-------------|------|
| POST | `/api/requests` | Crear solicitud | No (QR) |
| GET | `/api/requests/{id}` | Obtener detalle | No |
| PUT | `/api/requests/{id}/status` | Cambiar estado | DJ |
| DELETE | `/api/requests/{id}` | Cancelar solicitud | DJ/Owner |

### 6.2 Cola

| Método | Endpoint | Descripción | Auth |
|--------|----------|-------------|------|
| GET | `/api/queue` | Obtener cola actual | No |
| GET | `/api/queue/pending` | Pendientes de aprobación | DJ |
| PUT | `/api/queue/reorder` | Reordenar cola | DJ |
| POST | `/api/queue/approve-all` | Aprobar todas pendientes | DJ |

### 6.3 Canciones

| Método | Endpoint | Descripción | Auth |
|--------|----------|-------------|------|
| GET | `/api/songs` | Listar catálogo | No |
| GET | `/api/songs/search?q=` | Buscar canción | No |
| POST | `/api/songs` | Agregar canción | Admin |
| PUT | `/api/songs/{id}` | Editar canción | Admin |

### 6.4 Notificaciones

| Método | Endpoint | Descripción | Auth |
|--------|----------|-------------|------|
| GET | `/api/notifications` | Obtener notificaciones | Según rol |
| PUT | `/api/notifications/{id}/read` | Marcar como leída | Owner |
| DELETE | `/api/notifications` | Limpiar leídas | Owner |

---

## 7. Métricas y Analytics

### 7.1 Para el Dueño del Bar

**Dashboard Ejecutivo:**
- Total de noches activas
- Ingreso promedio por noche (si hay integración con POS)
- Mesas más activas (ranking)
- Horas pico de participación
- Canciones más pedidas (top 10)
- Géneros populares por día de la semana

**Reportes Avanzados:**
- Correlación canto-consumo (mesas que cantan vs. ticket promedio)
- Tasa de retorno de clientes frecuentes
- Efecto de promociones en participación
- ROI del sistema (costo vs. incremento en ventas)

### 7.2 Para el DJ

**Métricas de Operación:**
- Canciones gestionadas por noche
- Tiempo promedio entre turnos
- Tasa de aprobación vs. rechazo
- Canciones conflictivas (fallas técnicas)

### 7.3 Para Marketing

**Insights de Audiencia:**
- Demografía implícita (géneros = perfil)
- Eventos especiales detectados (cumpleaños por dedicatorias)
- User-generated content (frases memorables)
- Tendencias musicales por zona

---

## 8. Seguridad y Moderación

### 8.1 Protección de Datos

- Prepared statements (SQL injection)
- Sanitización de todas las entradas
- Tokens únicos por mesa (no IDs expuestos)
- Rate limiting por IP (anti-abuso)
- Logs de auditoría completos

### 8.2 Moderación de Contenido

- Lista negra de cantantes problemáticos
- Filtro de palabras ofensivas (configurable)
- Reportes de comportamiento inapropiado
- Bloqueo temporal de mesas conflictivas

### 8.3 Control de Acceso

| Rol | Permisos |
|-----|----------|
| Cliente (QR) | Crear solicitudes, ver estado propio |
| DJ | Aprobar/rechazar, reordenar, cambiar estados |
| Admin | Configurar reglas, ver métricas, gestionar catálogo |
| Super Admin | Multi-venue, facturación, soporte |

---

## 9. Plan de Implementación

### Fase 1: MVP (2-3 semanas)

**Objetivo:** Operar una noche completa sin papel

**Entregables:**
- [x] Esquema de base de datos
- [x] Core Database + Rules
- [x] Módulo cliente (QR form)
- [ ] Módulo DJ (básico: aprobar, rechazar, ver cola)
- [ ] Pantalla pública (lista simple)
- [ ] Onboarding impreso para personal

**Criterio de éxito:** DJ opera toda la noche sin usar papel

### Fase 2: Robustez (3-4 semanas adicionales)

**Objetivo:** Mejorar experiencia y reducir fricción

**Entregables:**
- [ ] Búsqueda inteligente de canciones
- [ ] Notificaciones en tiempo real (WebSocket o polling)
- [ ] Atajos de teclado para DJ
- [ ] Reglas de cooldown automáticas
- [ ] Dashboard básico para dueño
- [ ] Tutorial interactivo

**Criterio de éxito:** Disminuyen preguntas "¿cuánto falta?" en 50%

### Fase 3: Escalamiento (4-6 semanas adicionales)

**Objetivo:** Preparar para múltiples locales

**Entregables:**
- [ ] Multi-tenant completo
- [ ] Modo offline robusto
- [ ] API pública documentada
- [ ] Integración con software de karaoke
- [ ] Propinas digitales
- [ ] White-label para DJs

**Criterio de éxito:** 3 bares operando simultáneamente

### Fase 4: Analytics (6-8 semanas adicionales)

**Objetivo:** Justificar costo con datos

**Entregables:**
- [ ] Dashboard ejecutivo avanzado
- [ ] Correlación canto-consumo
- [ ] Reportes automatizados por email
- [ ] Gamificación completa
- [ ] Programa de fidelización

**Criterio de éxito:** Dueño puede justificar ROI del sistema

---

## 10. Riesgos y Mitigación

| Riesgo | Impacto | Probabilidad | Mitigación |
|--------|---------|--------------|------------|
| DJ rechaza el sistema | Alto | Media | Involucrar DJs en diseño, dar control total |
| Internet inestable | Alto | Media | Modo offline con sync posterior |
| Catálogo incompleto | Medio | Alta | Permitir canciones personalizadas + importación masiva |
| Clientes no entienden QR | Medio | Media | Instrucciones claras, meseros capacitados |
| Derechos de autor | Alto | Baja | Solo gestionamos nombres, no reproducimos música |
| Competencia rápida | Medio | Media | Diferenciación por servicio local y soporte |

---

## 11. Modelo de Negocio

### Pricing Sugerido (Mexicali)

| Plan | Precio/Mes | Incluye |
|------|-----------|---------|
| **Básico** | $499 MXN | 1 venue, hasta 20 mesas, cola básica, 1 usuario DJ |
| **Pro** | $899 MXN | 1 venue, mesas ilimitadas, analytics básico, 3 usuarios DJ |
| **Premium** | $1,499 MXN | Múltiples venues, analytics avanzado, API, white-label |
| **Evento** | $299 MXN/día | Licencia temporal para eventos especiales |

### Estrategia de Adopción

1. **Piloto gratuito:** 2 semanas gratis para primeros 5 bares
2. **Embajadores:** Descuento del 50% a cambio de testimonios y referidos
3. **Soporte premium:** Instalación y capacitación incluida en Premium
4. **Retención:** Contrato mensual sin permanencia, cancelación fácil

---

## 12. Próximos Pasos Inmediatos

### Esta Semana

1. [ ] Terminar módulo DJ (views + QueueManager)
2. [ ] Crear pantalla pública básica
3. [ ] Implementar polling AJAX para actualizaciones
4. [ ] Pruebas en ambiente local con datos de ejemplo

### Próxima Semana

1. [ ] Acercarse a 2-3 bares para demostración
2. [ ] Recolectar feedback de DJs reales
3. [ ] Ajustar reglas según necesidades locales
4. [ ] Preparar material de onboarding

### En 30 Días

1. [ ] Primer bar piloto operando en vivo
2. [ ] Documentar casos de uso reales
3. [ ] Iterar basado en feedback de la primera noche
4. [ ] Planear fase 2 de desarrollo

---

**Documento creado:** Diciembre 2024  
**Versión:** 1.0  
**Estado:** Listo para desarrollo del MVP  

---

**KARIOKIMXLI** - Sistema de gestión de karaoke por QR para mesas y DJ  
🎤 Hecho en PHP + MySQL con arquitectura modular
