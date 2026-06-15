<?php
/**
 * KARIOKIMXLI - Pantalla Pública de Cola
 * 
 * Vista para mostrar en TV/proyector del bar.
 * Muestra: canción actual, siguiente, y cola de espera.
 * 
 * Características:
 * - Actualización automática cada 5 segundos
 * - Diseño legible desde distancia
 * - Muestra dedicatorias (opcional)
 * - Animaciones sutiles para cambios
 */

require_once dirname(__DIR__, 2) . '/core/Database.php';

use KariokiMXLI\Core\Database;

try {
    $db = Database::getInstance();
    
    // Obtener venue activo
    $venue = $db->queryOne("SELECT * FROM venues WHERE is_active = TRUE LIMIT 1");
    
    if (!$venue) {
        die('<h1>🎤 Karaoke</h1><p>Sistema en mantenimiento</p>');
    }
    
    $venueId = $venue['id'];
    
    // Cargar configuración de pantalla pública
    $configRaw = $db->query(
        "SELECT rule_key, rule_value FROM venue_rules 
         WHERE venue_id = ? AND rule_key LIKE 'public_%'",
        [$venueId]
    );
    
    $publicConfig = [];
    foreach ($configRaw as $row) {
        $publicConfig[$row['rule_key']] = json_decode($row['rule_value'], true) ?? $row['rule_value'];
    }
    
    // Configuración por defecto
    $queueSize = $publicConfig['public_queue_size'] ?? 10;
    $showDedications = $publicConfig['show_dedication_messages'] ?? true;
    $updateInterval = $publicConfig['display_update_interval'] ?? 5;
    
    // Obtener cola actual ordenada
    $currentSong = $db->queryOne("
        SELECT 
            s.name AS singer_name,
            COALESCE(sr.custom_song_title, sg.title) AS song_title,
            COALESCE(sr.custom_artist, sg.artist) AS artist,
            sr.participation_type,
            sr.dedication_message,
            t.table_number
        FROM song_requests sr
        JOIN singers s ON sr.singer_id = s.id
        JOIN tables t ON sr.table_id = t.id
        LEFT JOIN songs sg ON sr.song_id = sg.id
        WHERE sr.venue_id = ? AND sr.status = 'playing'
        ORDER BY sr.started_at DESC
        LIMIT 1
    ", [$venueId]);
    
    $nextSongs = $db->query("
        SELECT 
            s.name AS singer_name,
            COALESCE(sr.custom_song_title, sg.title) AS song_title,
            COALESCE(sr.custom_artist, sg.artist) AS artist,
            sr.participation_type,
            sr.dedication_message,
            t.table_number,
            sr.position_in_queue
        FROM song_requests sr
        JOIN singers s ON sr.singer_id = s.id
        JOIN tables t ON sr.table_id = t.id
        LEFT JOIN songs sg ON sr.song_id = sg.id
        WHERE sr.venue_id = ? AND sr.status IN ('ready', 'approved')
        ORDER BY 
            CASE sr.status WHEN 'ready' THEN 1 ELSE 2 END,
            sr.position_in_queue ASC
        LIMIT ?
    ", [$venueId, $queueSize]);
    
    // Estadísticas para mostrar
    $todayStats = $db->queryOne("
        SELECT 
            COUNT(*) as total_songs,
            COUNT(DISTINCT singer_id) as unique_singers
        FROM song_requests 
        WHERE venue_id = ? AND DATE(requested_at) = CURDATE() AND status = 'sung'
    ", [$venueId]);
    
} catch (\Exception $e) {
    error_log("Error en pantalla pública: " . $e->getMessage());
    $currentSong = null;
    $nextSongs = [];
}

?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>🎤 Karaoke - <?= htmlspecialchars($venue['name']) ?></title>
    <link rel="stylesheet" href="<?= dirname(__DIR__) ?>/assets/css/public.css">
    <meta http-equiv="refresh" content="<?= $updateInterval ?>">
    <style>
        :root {
            --primary-color: <?= $venue['config']['colors']['primary'] ?? '#FF6B35' ?>;
            --secondary-color: <?= $venue['config']['colors']['secondary'] ?? '#004E89' ?>;
        }
    </style>
</head>
<body class="public-screen">
    
    <!-- Header -->
    <header class="public-header">
        <h1>🎤 <?= htmlspecialchars($venue['name']) ?></h1>
        <div class="live-indicator">
            <span class="pulse">●</span> EN VIVO
        </div>
    </header>
    
    <main class="public-main">
        
        <!-- Canción Actual -->
        <section class="now-playing">
            <h2>🎵 AHORA</h2>
            <?php if ($currentSong): ?>
                <div class="current-song-card">
                    <div class="song-info">
                        <h3><?= htmlspecialchars($currentSong['song_title']) ?></h3>
                        <p class="artist"><?= htmlspecialchars($currentSong['artist']) ?></p>
                    </div>
                    <div class="singer-info">
                        <span class="singer-name">🎤 <?= htmlspecialchars($currentSong['singer_name']) ?></span>
                        <?php if ($currentSong['participation_type'] !== 'solo'): ?>
                            <span class="type-badge"><?= $currentSong['participation_type'] === 'duet' ? '👥 Dueto' : '🎭 Grupo' ?></span>
                        <?php endif; ?>
                        <span class="table-badge">📍 Mesa <?= htmlspecialchars($currentSong['table_number']) ?></span>
                    </div>
                    <?php if ($showDedications && $currentSong['dedication_message']): ?>
                        <p class="dedication">💝 <?= htmlspecialchars($currentSong['dedication_message']) ?></p>
                    <?php endif; ?>
                </div>
            <?php else: ?>
                <div class="no-song">
                    <p>Esperando próxima canción...</p>
                </div>
            <?php endif; ?>
        </section>
        
        <!-- Próximas Canciones -->
        <section class="next-up">
            <h2>⏭️ SIGUEN</h2>
            <?php if (empty($nextSongs)): ?>
                <p class="empty-queue">La cola está vacía ¡Pide tu canción!</p>
            <?php else: ?>
                <ol class="next-list">
                    <?php foreach ($nextSongs as $index => $song): ?>
                        <li class="next-item <?= $index === 0 ? 'highlight' : '' ?>">
                            <span class="position">#<?= $index + 1 ?></span>
                            <div class="song-details">
                                <strong><?= htmlspecialchars($song['song_title']) ?></strong>
                                <small><?= htmlspecialchars($song['artist']) ?></small>
                            </div>
                            <div class="singer-details">
                                <span>🎤 <?= htmlspecialchars($song['singer_name']) ?></span>
                                <span class="table">📍 <?= htmlspecialchars($song['table_number']) ?></span>
                            </div>
                            <?php if ($showDedications && $song['dedication_message']): ?>
                                <span class="dedication-mini">💝 <?= htmlspecialchars(substr($song['dedication_message'], 0, 50)) ?></span>
                            <?php endif; ?>
                        </li>
                    <?php endforeach; ?>
                </ol>
            <?php endif; ?>
        </section>
        
    </main>
    
    <!-- Footer con estadísticas -->
    <footer class="public-footer">
        <div class="stats-bar">
            <span>🎵 <?= $todayStats['total_songs'] ?? 0 ?> canciones hoy</span>
            <span>🎤 <?= $todayStats['unique_singers'] ?? 0 ?> cantantes</span>
            <span>🕐 <?= date('H:i') ?></span>
        </div>
        <div class="branding">
            <p>KARIOKIMXLI - Sistema de Karaoke por QR</p>
        </div>
    </footer>
    
    <script>
        // Animación suave para actualizaciones
        document.addEventListener('DOMContentLoaded', function() {
            // Resaltar la primera canción de "siguen" cuando va a pasar a "ahora"
            const nextHighlight = document.querySelector('.next-item.highlight');
            if (nextHighlight) {
                nextHighlight.classList.add('pulse-animation');
            }
        });
        
        // Auto-scroll si la lista es larga
        const nextList = document.querySelector('.next-list');
        if (nextList && nextList.children.length > 8) {
            let scrollPosition = 0;
            let direction = 1;
            
            setInterval(() => {
                const maxScroll = nextList.scrollHeight - nextList.clientHeight;
                scrollPosition += direction * 2;
                
                if (scrollPosition >= maxScroll || scrollPosition <= 0) {
                    direction *= -1;
                }
                
                nextList.scrollTo({top: scrollPosition, behavior: 'smooth'});
            }, 100);
        }
    </script>
</body>
</html>
