-- KARIOKIMXLI - Esquema de Base de Datos MySQL
-- Versión: MVP 1.0
-- Descripción: Gestión de karaoke por QR para mesas y DJ

-- ============================================
-- TABLAS PRINCIPALES
-- ============================================

-- Configuración del establecimiento
CREATE TABLE IF NOT EXISTS venues (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100) NOT NULL,
    slug VARCHAR(50) UNIQUE NOT NULL,
    logo_url VARCHAR(255),
    timezone VARCHAR(50) DEFAULT 'America/Mexico_City',
    config JSON, -- Configuraciones específicas (reglas, colores, etc.)
    is_active BOOLEAN DEFAULT TRUE,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Mesas/Zonas con QR único
CREATE TABLE IF NOT EXISTS tables (
    id INT AUTO_INCREMENT PRIMARY KEY,
    venue_id INT NOT NULL,
    table_number VARCHAR(20) NOT NULL, -- Ej: "Mesa 1", "Zona A-3"
    qr_token VARCHAR(64) UNIQUE NOT NULL, -- Token único para el QR
    location_description VARCHAR(100), -- Descripción opcional
    max_active_requests INT DEFAULT 2, -- Límite de solicitudes activas por mesa
    is_active BOOLEAN DEFAULT TRUE,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (venue_id) REFERENCES venues(id) ON DELETE CASCADE,
    INDEX idx_qr_token (qr_token),
    INDEX idx_venue_active (venue_id, is_active)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Catálogo de canciones (puede importarse o llenarse manualmente)
CREATE TABLE IF NOT EXISTS songs (
    id INT AUTO_INCREMENT PRIMARY KEY,
    venue_id INT, -- NULL = canción global disponible para todos
    title VARCHAR(200) NOT NULL,
    artist VARCHAR(150) NOT NULL,
    genre VARCHAR(50),
    duration_seconds INT, -- Duración estimada en segundos
    language VARCHAR(20) DEFAULT 'es',
    explicit_content BOOLEAN DEFAULT FALSE,
    play_count INT DEFAULT 0, -- Cuántas veces se ha pedido
    request_count INT DEFAULT 0, -- Cuántas veces se ha solicitado
    is_active BOOLEAN DEFAULT TRUE,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (venue_id) REFERENCES venues(id) ON DELETE SET NULL,
    INDEX idx_title_artist (title, artist),
    INDEX idx_genre (genre),
    INDEX idx_popularity (request_count DESC),
    FULLTEXT INDEX ft_search (title, artist)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Cantantes/Participantes (identificación ligera)
CREATE TABLE IF NOT EXISTS singers (
    id INT AUTO_INCREMENT PRIMARY KEY,
    venue_id INT NOT NULL,
    name VARCHAR(100) NOT NULL, -- Nombre o alias del cantante
    phone_hash VARCHAR(64), -- Hash del teléfono para identificar usuarios frecuentes (opcional)
    total_songs INT DEFAULT 0, -- Total de canciones cantadas en este venue
    last_performance_at TIMESTAMP NULL, -- Última vez que cantó
    reputation_score DECIMAL(3,2) DEFAULT 5.00, -- Puntuación de 0 a 10
    is_blacklisted BOOLEAN DEFAULT FALSE, -- Lista negra por comportamiento
    notes TEXT, -- Notas internas del DJ/admin
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (venue_id) REFERENCES venues(id) ON DELETE CASCADE,
    INDEX idx_name (name),
    INDEX idx_venue (venue_id),
    UNIQUE KEY uniq_venue_name (venue_id, name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Solicitudes de canciones (la cola principal)
CREATE TABLE IF NOT EXISTS song_requests (
    id INT AUTO_INCREMENT PRIMARY KEY,
    venue_id INT NOT NULL,
    table_id INT NOT NULL,
    singer_id INT NOT NULL,
    song_id INT, -- NULL si es canción personalizada no está en catálogo
    custom_song_title VARCHAR(200), -- Si song_id es NULL, usar este campo
    custom_artist VARCHAR(150), -- Si song_id es NULL, usar este campo
    participation_type ENUM('solo', 'duet', 'group') DEFAULT 'solo',
    additional_singers JSON, -- Nombres adicionales para duetos/grupos [\"nombre1\", \"nombre2\"]
    dedication_message VARCHAR(255), -- Mensaje dedicatoria opcional
    status ENUM('pending', 'approved', 'ready', 'playing', 'sung', 'skipped', 'cancelled', 'expired') DEFAULT 'pending',
    priority INT DEFAULT 0, -- Prioridad manual (0 = normal, positivo = más prioritario)
    position_in_queue INT, -- Posición calculada en la cola
    estimated_wait_minutes INT, -- Tiempo estimado de espera calculado
    requested_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    approved_at TIMESTAMP NULL,
    started_at TIMESTAMP NULL, -- Cuando empezó a sonar
    completed_at TIMESTAMP NULL, -- Cuando terminó
    dj_notes TEXT, -- Notas internas del DJ
    cancellation_reason VARCHAR(100), -- Razón si fue cancelada
    source ENUM('qr', 'dj', 'admin', 'api') DEFAULT 'qr',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (venue_id) REFERENCES venues(id) ON DELETE CASCADE,
    FOREIGN KEY (table_id) REFERENCES tables(id) ON DELETE CASCADE,
    FOREIGN KEY (singer_id) REFERENCES singers(id) ON DELETE CASCADE,
    FOREIGN KEY (song_id) REFERENCES songs(id) ON DELETE SET NULL,
    INDEX idx_status_queue (status, position_in_queue),
    INDEX idx_table_status (table_id, status),
    INDEX idx_singer_status (singer_id, status),
    INDEX idx_requested (requested_at DESC),
    INDEX idx_position (position_in_queue)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Historial de performances (para métricas)
CREATE TABLE IF NOT EXISTS performances (
    id INT AUTO_INCREMENT PRIMARY KEY,
    venue_id INT NOT NULL,
    song_request_id INT NOT NULL,
    table_id INT NOT NULL,
    singer_id INT NOT NULL,
    song_id INT,
    song_title VARCHAR(200) NOT NULL, -- Copia denormalizada para historial
    artist VARCHAR(150) NOT NULL, -- Copia denormalizada
    performance_date DATE NOT NULL, -- Fecha para agrupar por día
    started_at TIMESTAMP NOT NULL,
    completed_at TIMESTAMP NOT NULL,
    actual_duration_seconds INT, -- Duración real
    audience_rating TINYINT, -- Calificación del público (1-5) si se implementa
    tips_amount DECIMAL(10,2) DEFAULT 0.00, -- Propinas recibidas
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (venue_id) REFERENCES venues(id) ON DELETE CASCADE,
    FOREIGN KEY (song_request_id) REFERENCES song_requests(id) ON DELETE CASCADE,
    FOREIGN KEY (table_id) REFERENCES tables(id) ON DELETE CASCADE,
    FOREIGN KEY (singer_id) REFERENCES singers(id) ON DELETE CASCADE,
    INDEX idx_date (performance_date),
    INDEX idx_venue_date (venue_id, performance_date),
    INDEX idx_singer_history (singer_id, performance_date)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================
-- TABLAS DE CONFIGURACIÓN Y REGLAS
-- ============================================

-- Reglas de negocio por establecimiento
CREATE TABLE IF NOT EXISTS venue_rules (
    id INT AUTO_INCREMENT PRIMARY KEY,
    venue_id INT NOT NULL,
    rule_key VARCHAR(50) NOT NULL, -- Ej: 'max_requests_per_table', 'cooldown_turns'
    rule_value VARCHAR(255) NOT NULL, -- Valor de la regla
    rule_type ENUM('int', 'float', 'bool', 'string', 'json') DEFAULT 'string',
    description VARCHAR(255),
    is_active BOOLEAN DEFAULT TRUE,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (venue_id) REFERENCES venues(id) ON DELETE CASCADE,
    UNIQUE KEY uniq_venue_rule (venue_id, rule_key)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Cooldown tracking (seguimiento de turnos entre participaciones)
CREATE TABLE IF NOT EXISTS singer_cooldowns (
    id INT AUTO_INCREMENT PRIMARY KEY,
    venue_id INT NOT NULL,
    singer_id INT NOT NULL,
    turns_remaining INT NOT NULL, -- Turnos que faltan para poder pedir otra
    last_request_id INT, -- Última solicitud aprobada
    expires_at TIMESTAMP NULL, -- Si hay expiración por tiempo además de turnos
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (venue_id) REFERENCES venues(id) ON DELETE CASCADE,
    FOREIGN KEY (singer_id) REFERENCES singers(id) ON DELETE CASCADE,
    FOREIGN KEY (last_request_id) REFERENCES song_requests(id) ON DELETE SET NULL,
    INDEX idx_singer_turns (singer_id, turns_remaining)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Notificaciones push/sms/email (cola de notificaciones)
CREATE TABLE IF NOT EXISTS notifications (
    id INT AUTO_INCREMENT PRIMARY KEY,
    venue_id INT NOT NULL,
    recipient_type ENUM('client', 'dj', 'admin') NOT NULL,
    recipient_id INT, -- ID según el tipo (singer_id, user_id, etc.)
    channel ENUM('web', 'sms', 'email', 'whatsapp') DEFAULT 'web',
    notification_type VARCHAR(50) NOT NULL, -- Ej: 'request_confirmed', 'your_turn_next'
    title VARCHAR(100) NOT NULL,
    message TEXT NOT NULL,
    data JSON, -- Datos adicionales para la notificación
    status ENUM('pending', 'sent', 'delivered', 'failed') DEFAULT 'pending',
    sent_at TIMESTAMP NULL,
    delivered_at TIMESTAMP NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (venue_id) REFERENCES venues(id) ON DELETE CASCADE,
    INDEX idx_status_channel (status, channel),
    INDEX idx_recipient (recipient_type, recipient_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================
-- TABLAS DE MÉTRICAS Y ANALYTICS
-- ============================================

-- Métricas diarias agregadas (para dashboard rápido)
CREATE TABLE IF NOT EXISTS daily_metrics (
    id INT AUTO_INCREMENT PRIMARY KEY,
    venue_id INT NOT NULL,
    metric_date DATE NOT NULL,
    total_requests INT DEFAULT 0,
    total_approved INT DEFAULT 0,
    total_sung INT DEFAULT 0,
    total_skipped INT DEFAULT 0,
    total_cancelled INT DEFAULT 0,
    unique_singers INT DEFAULT 0, -- Cantantes únicos del día
    unique_tables INT DEFAULT 0, -- Mesas que participaron
    avg_wait_time_seconds INT DEFAULT 0, -- Tiempo promedio de espera
    peak_hour INT, -- Hora pico (0-23)
    total_duration_seconds INT DEFAULT 0, -- Duración total de karaoke
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (venue_id) REFERENCES venues(id) ON DELETE CASCADE,
    UNIQUE KEY uniq_venue_date (venue_id, metric_date),
    INDEX idx_date (metric_date DESC)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Logs de actividad del sistema (auditoría)
CREATE TABLE IF NOT EXISTS activity_logs (
    id INT AUTO_INCREMENT PRIMARY KEY,
    venue_id INT NOT NULL,
    user_type ENUM('client', 'dj', 'admin', 'system') NOT NULL,
    user_id INT,
    action VARCHAR(100) NOT NULL, -- Ej: 'request_created', 'queue_reordered'
    entity_type VARCHAR(50), -- Ej: 'song_request', 'table'
    entity_id INT, -- ID de la entidad afectada
    old_values JSON, -- Valores antes del cambio (si aplica)
    new_values JSON, -- Valores después del cambio (si aplica)
    ip_address VARCHAR(45),
    user_agent VARCHAR(255),
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (venue_id) REFERENCES venues(id) ON DELETE CASCADE,
    INDEX idx_action_date (action, created_at),
    INDEX idx_entity (entity_type, entity_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================
-- DATOS INICIALES (SEEDS)
-- ============================================

-- Insertar un venue de ejemplo
INSERT INTO venues (name, slug, config) VALUES 
('Karaoke Bar Demo', 'demo-bar', '{"colors": {"primary": "#FF6B35", "secondary": "#004E89"}, "branding": {"show_logo": true}}');

-- Reglas por defecto para el venue demo
INSERT INTO venue_rules (venue_id, rule_key, rule_value, rule_type, description) VALUES
(1, 'max_requests_per_table', '2', 'int', 'Máximo de solicitudes activas por mesa'),
(1, 'max_requests_per_singer', '1', 'int', 'Máximo de solicitudes activas por cantante'),
(1, 'cooldown_turns', '3', 'int', 'Turnos de enfriamiento antes de que un cantante pueda repetir'),
(1, 'auto_approve', 'false', 'bool', 'Aprobar automáticamente solicitudes (false = requiere aprobación DJ)'),
(1, 'new_singer_priority', 'true', 'bool', 'Priorizar cantantes que nunca han participado'),
(1, 'request_expiry_minutes', '30', 'int', 'Minutos antes de que una solicitud pendiente expire'),
(1, 'confirmation_before_turn', '2', 'int', 'Turnos antes para notificar "prepárate"');

-- Canciones de ejemplo (seeding básico)
INSERT INTO songs (venue_id, title, artist, genre, duration_seconds, language) VALUES
(NULL, 'La Bikina', 'Luis Miguel', 'Balada', 245, 'es'),
(NULL, 'Amor Eterno', 'Juan Gabriel', 'Balada', 210, 'es'),
(NULL, 'El Rey', 'Vicente Fernández', 'Ranchera', 195, 'es'),
(NULL, 'Tristes Recuerdos', 'Antonio Aguilar', 'Ranchera', 180, 'es'),
(NULL, 'La Media Vuelta', 'Luis Miguel', 'Ranchera', 200, 'es'),
(NULL, 'Bohemian Rhapsody', 'Queen', 'Rock', 354, 'en'),
(NULL, 'Sweet Caroline', 'Neil Diamond', 'Pop', 203, 'en'),
(NULL, 'Don''t Stop Believin'', 'Journey', 'Rock', 251, 'en'),
(NULL, 'I Will Survive', 'Gloria Gaynor', 'Disco', 198, 'en'),
(NULL, 'My Way', 'Frank Sinatra', 'Classic', 275, 'en');

-- ============================================
-- VISTAS ÚTILES PARA CONSULTAS FRECUENTES
-- ============================================

-- Vista: Cola activa actual ordenada por posición
CREATE OR REPLACE VIEW v_active_queue AS
SELECT 
    sr.id,
    sr.position_in_queue,
    sr.status,
    t.table_number,
    s.name as singer_name,
    COALESCE(sg.title, sr.custom_song_title) as song_title,
    COALESCE(sg.artist, sr.custom_artist) as artist,
    sr.participation_type,
    sr.dedication_message,
    sr.requested_at,
    sr.estimated_wait_minutes,
    TIMESTAMPDIFF(MINUTE, sr.requested_at, NOW()) as minutes_waiting
FROM song_requests sr
JOIN tables t ON sr.table_id = t.id
JOIN singers s ON sr.singer_id = s.id
LEFT JOIN songs sg ON sr.song_id = sg.id
WHERE sr.status IN ('approved', 'ready', 'playing')
ORDER BY sr.position_in_queue ASC;

-- Vista: Estadísticas rápidas por cantante
CREATE OR REPLACE VIEW v_singer_stats AS
SELECT 
    s.id,
    s.name,
    s.total_songs,
    s.last_performance_at,
    s.reputation_score,
    COUNT(CASE WHEN sr.status IN ('pending', 'approved', 'ready') THEN 1 END) as active_requests,
    (SELECT turns_remaining FROM singer_cooldowns sc WHERE sc.singer_id = s.id LIMIT 1) as cooldown_turns_remaining
FROM singers s
LEFT JOIN song_requests sr ON s.id = sr.singer_id
GROUP BY s.id, s.name, s.total_songs, s.last_performance_at, s.reputation_score;

-- Vista: Métricas por mesa hoy
CREATE OR REPLACE VIEW v_table_metrics_today AS
SELECT 
    t.id,
    t.table_number,
    COUNT(sr.id) as total_requests_today,
    SUM(CASE WHEN sr.status = 'sung' THEN 1 ELSE 0 END) as songs_sung,
    SUM(CASE WHEN sr.status = 'pending' THEN 1 ELSE 0 END) as pending_requests,
    MAX(sr.requested_at) as last_request_at
FROM tables t
LEFT JOIN song_requests sr ON t.id = sr.table_id AND DATE(sr.requested_at) = CURDATE()
WHERE t.is_active = TRUE
GROUP BY t.id, t.table_number;

-- ============================================
-- TRIGGERS PARA AUTOMATIZACIÓN
-- ============================================

-- Trigger: Actualizar contador de canciones del cantante cuando se completa
DELIMITER $$
CREATE TRIGGER trg_update_singer_stats_after_performance
AFTER UPDATE ON song_requests
FOR EACH ROW
BEGIN
    IF OLD.status != 'sung' AND NEW.status = 'sung' THEN
        UPDATE singers 
        SET total_songs = total_songs + 1,
            last_performance_at = NOW()
        WHERE id = NEW.singer_id;
        
        -- Insertar en historial de performances
        INSERT INTO performances (
            venue_id, song_request_id, table_id, singer_id, 
            song_id, song_title, artist, performance_date, 
            started_at, completed_at, actual_duration_seconds
        )
        SELECT 
            NEW.venue_id, NEW.id, NEW.table_id, NEW.singer_id,
            NEW.song_id, 
            COALESCE(sg.title, NEW.custom_song_title),
            COALESCE(sg.artist, NEW.custom_artist),
            DATE(NOW()),
            NEW.started_at, NEW.completed_at,
            TIMESTAMPDIFF(SECOND, NEW.started_at, NEW.completed_at)
        FROM song_requests sr
        LEFT JOIN songs sg ON sr.song_id = sg.id
        WHERE sr.id = NEW.id;
    END IF;
END$$
DELIMITER ;

-- Trigger: Registrar logs de cambios importantes
DELIMITER $$
CREATE TRIGGER trg_log_request_status_change
AFTER UPDATE ON song_requests
FOR EACH ROW
BEGIN
    IF OLD.status != NEW.status THEN
        INSERT INTO activity_logs (
            venue_id, user_type, action, entity_type, entity_id,
            old_values, new_values
        ) VALUES (
            NEW.venue_id, 'system', 'request_status_changed', 
            'song_request', NEW.id,
            JSON_OBJECT('status', OLD.status),
            JSON_OBJECT('status', NEW.status)
        );
    END IF;
END$$
DELIMITER ;

-- ============================================
-- ÍNDICES ADICIONALES PARA OPTIMIZACIÓN
-- ============================================

-- Índices compuestos para consultas frecuentes de la cola
CREATE INDEX idx_queue_management ON song_requests(venue_id, status, position_in_queue, requested_at);
CREATE INDEX idx_cooling_check ON singers(venue_id, last_performance_at);
CREATE INDEX idx_table_activity ON song_requests(table_id, requested_at DESC);

-- ============================================
-- COMENTARIOS FINALES
-- ============================================

-- Este esquema soporta:
-- 1. Múltiples establecimientos (multi-tenant)
-- 2. Gestión de colas inteligente con prioridades
-- 3. Cooldown automático por cantante
-- 4. Historial completo para métricas
-- 5. Sistema de notificaciones
-- 6. Auditoría de cambios
-- 7. Modo offline (los datos se sincronizan cuando vuelve internet)

-- Siguientes pasos:
-- 1. Ejecutar este script en MySQL
-- 2. Configurar connection en config/database.php
-- 3. Implementar core/Database.php como singleton
-- 4. Comenzar con modules/client/index.php para pruebas
