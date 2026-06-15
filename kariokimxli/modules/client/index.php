<?php
/**
 * KARIOKIMXLI - Módulo de Cliente (Vista QR)
 * Punto de entrada para clientes que escanean QR desde su mesa
 * 
 * Flujo:
 * 1. Cliente escanea QR → URL con token de mesa
 * 2. Sistema valida token y carga datos de mesa
 * 3. Cliente ve formulario para solicitar canciones
 * 4. Sistema valida reglas (límites, cooldown)
 * 5. Guarda solicitud en estado "pending"
 * 6. Muestra confirmación al cliente
 */

// Bootstrap del sistema
require_once dirname(__DIR__, 2) . '/includes/security.php';
require_once dirname(__DIR__, 2) . '/core/Database.php';

use KariokiMXLI\Core\Database;

// Iniciar sesión para trackear usuario temporalmente
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Obtener token de la URL (ej: ?table=abc123)
$tableToken = filter_input(INPUT_GET, 'table', FILTER_SANITIZE_FULL_SPECIAL_CHARS);
$venueSlug = filter_input(INPUT_GET, 'venue', FILTER_SANITIZE_FULL_SPECIAL_CHARS);

// Validar que haya token
if (!$tableToken) {
    http_response_code(400);
    die('❌ Error: No se identificó la mesa. Escanea el QR correctamente.');
}

try {
    $db = Database::getInstance();
    
    // Buscar mesa por token
    $table = $db->queryOne(
        "SELECT t.*, v.name as venue_name, v.config as venue_config 
         FROM tables t 
         JOIN venues v ON t.venue_id = v.id 
         WHERE t.qr_token = ? AND t.is_active = TRUE",
        [$tableToken]
    );
    
    if (!$table) {
        http_response_code(404);
        die('❌ Error: Mesa no encontrada o inactiva.');
    }
    
    // Cargar reglas del venue
    $rulesRaw = $db->query(
        "SELECT rule_key, rule_value, rule_type FROM venue_rules WHERE venue_id = ? AND is_active = TRUE",
        [$table['venue_id']]
    );
    
    $rules = [];
    foreach ($rulesRaw as $rule) {
        $value = $rule['rule_value'];
        if ($rule['rule_type'] === 'int') {
            $value = (int) $value;
        } elseif ($rule['rule_type'] === 'bool') {
            $value = $value === 'true';
        } elseif ($rule['rule_type'] === 'json') {
            $value = json_decode($value, true);
        }
        $rules[$rule['rule_key']] = $value;
    }
    
    // Merge con reglas por defecto
    $defaultRules = require dirname(__DIR__, 2) . '/config/rules.php';
    $rules = array_merge($defaultRules, $rules);
    
    // Verificar límites de solicitudes activas por mesa
    $activeRequestsCount = $db->queryOne(
        "SELECT COUNT(*) as count FROM song_requests 
         WHERE table_id = ? AND status IN ('pending', 'approved', 'ready')",
        [$table['id']]
    )['count'];
    
    $maxRequestsPerTable = $rules['max_requests_per_table'] ?? 2;
    $canRequestMore = $activeRequestsCount < $maxRequestsPerTable;
    
    // Obtener canciones del catálogo para autocompletado
    $songs = $db->query(
        "SELECT id, title, artist, genre, duration_seconds 
         FROM songs 
         WHERE (venue_id = ? OR venue_id IS NULL) AND is_active = TRUE 
         ORDER BY request_count DESC 
         LIMIT 100",
        [$table['venue_id']]
    );
    
} catch (\Exception $e) {
    error_log("Error en módulo cliente: " . $e->getMessage());
    http_response_code(500);
    die('❌ Error interno del sistema. Por favor avisa al personal.');
}

// Procesar formulario si se envió
$requestResult = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $canRequestMore) {
    require_once __DIR__ . '/SongRequest.php';
    $requestResult = handleSongRequest($db, $table, $rules);
}

?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Karaoke - <?= htmlspecialchars($table['venue_name']) ?></title>
    <link rel="stylesheet" href="<?= dirname($tableToken) ?>/assets/css/client.css">
    <meta name="theme-color" content="#FF6B35">
</head>
<body class="client-module">
    <header class="venue-header">
        <h1>🎤 <?= htmlspecialchars($table['venue_name']) ?></h1>
        <p class="table-info">📍 <?= htmlspecialchars($table['table_number']) ?></p>
    </header>

    <?php if ($requestResult && $requestResult['success']): ?>
        <!-- Vista de confirmación -->
        <div class="confirmation-card">
            <div class="success-icon">✅</div>
            <h2>¡Solicitud enviada!</h2>
            <p><strong>Cantante:</strong> <?= htmlspecialchars($requestResult['singer_name']) ?></p>
            <p><strong>Canción:</strong> <?= htmlspecialchars($requestResult['song_title']) ?></p>
            <p><strong>Artista:</strong> <?= htmlspecialchars($requestResult['artist']) ?></p>
            
            <?php if ($rules['auto_approve'] ?? false): ?>
                <p class="status-info">✓ Tu solicitud está en la cola. Posición: <strong>#<?= $requestResult['position'] ?></strong></p>
            <?php else: ?>
                <p class="status-info">⏳ El DJ revisará tu solicitud pronto.</p>
            <?php endif; ?>
            
            <p class="wait-info">
                ⏱️ Tiempo estimado: <strong><?= $requestResult['estimated_wait'] ?> min</strong>
            </p>
            
            <a href="?table=<?= $tableToken ?>" class="btn-secondary">Otra solicitud</a>
        </div>
        
    <?php elseif (!$canRequestMore): ?>
        <!-- Límite alcanzado -->
        <div class="limit-card">
            <div class="warning-icon">⚠️</div>
            <h2>Límite alcanzado</h2>
            <p>Tu mesa ya tiene <strong><?= $activeRequestsCount ?></strong> solicitudes activas.</p>
            <p>Espera a que una sea completada antes de pedir otra.</p>
            <a href="?table=<?= $tableToken ?>&view=status" class="btn-primary">Ver mis solicitudes</a>
        </div>
        
    <?php else: ?>
        <!-- Formulario de solicitud -->
        <main class="request-form-container">
            <form method="POST" action="?table=<?= $tableToken ?>" class="song-request-form">
                
                <div class="form-group">
                    <label for="singer_name">¿Quién va a cantar? 🎤</label>
                    <input 
                        type="text" 
                        id="singer_name" 
                        name="singer_name" 
                        required 
                        maxlength="100"
                        placeholder="Tu nombre o alias"
                        autocomplete="name"
                    >
                    <small>Así te llamará el DJ cuando sea tu turno</small>
                </div>
                
                <div class="form-group">
                    <label for="participation_type">Tipo de participación</label>
                    <select id="participation_type" name="participation_type" required>
                        <option value="solo">Solo 🎤</option>
                        <option value="duet">Dúo 👥</option>
                        <option value="group">Grupo 🎭</option>
                    </select>
                </div>
                
                <div id="additional_singers_container" style="display:none;">
                    <div class="form-group">
                        <label for="additional_singers">Nombres adicionales</label>
                        <input 
                            type="text" 
                            id="additional_singers" 
                            name="additional_singers" 
                            maxlength="200"
                            placeholder="Separa con comas: Juan, María, Pedro"
                        >
                    </div>
                </div>
                
                <fieldset class="songs-fieldset">
                    <legend>Elige hasta <?= $rules['max_songs_per_request'] ?? 3 ?> canciones</legend>
                    
                    <?php for ($i = 0; $i < ($rules['max_songs_per_request'] ?? 3); $i++): ?>
                    <div class="song-select-group">
                        <label for="song_<?= $i ?>">Canción #<?= $i + 1 ?></label>
                        <div class="song-search-wrapper">
                            <input 
                                type="text" 
                                id="song_<?= $i ?>" 
                                name="songs[<?= $i ?>][title]" 
                                class="song-search-input"
                                placeholder="Escribe para buscar..."
                                data-songs='<?= htmlspecialchars(json_encode($songs)) ?>'
                            >
                            <input 
                                type="hidden" 
                                name="songs[<?= $i ?>][song_id]" 
                                class="song-id-hidden"
                            >
                        </div>
                        <input 
                            type="text" 
                            name="songs[<?= $i ?>][artist]" 
                            placeholder="Artista (si no está en lista)"
                            class="custom-artist-input"
                        >
                    </div>
                    <?php endfor; ?>
                </fieldset>
                
                <div class="form-group optional">
                    <label for="dedication">Dedicatoria (opcional) 💝</label>
                    <textarea 
                        id="dedication" 
                        name="dedication" 
                        maxlength="<?= $rules['max_dedication_length'] ?? 255 ?>"
                        placeholder="¿A quién le dedicas esta canción?"
                        rows="2"
                    ></textarea>
                </div>
                
                <div class="form-actions">
                    <button type="submit" class="btn-primary btn-large">
                        🎵 Enviar Solicitud
                    </button>
                </div>
                
            </form>
            
            <div class="queue-preview">
                <h3>📊 Cola actual</h3>
                <div id="live-queue" data-refresh="30">
                    <!-- Se carga vía AJAX -->
                </div>
            </div>
        </main>
    <?php endif; ?>
    
    <footer class="client-footer">
        <p>🎤 KARIOKIMXLI - Sistema de Karaoke por QR</p>
        <a href="?table=<?= $tableToken ?>&view=status" class="link-secondary">Ver estado de mis solicitudes</a>
    </footer>
    
    <script src="<?= dirname($tableToken) ?>/assets/js/client.js"></script>
    <script>
        // Configurar búsqueda de canciones con autocompletado
        const songsData = <?= json_encode($songs) ?>;
        const maxSongs = <?= $rules['max_songs_per_request'] ?? 3 ?>;
        
        // Mostrar/ocultar campo de participantes adicionales
        document.getElementById('participation_type').addEventListener('change', function() {
            const container = document.getElementById('additional_singers_container');
            container.style.display = (this.value !== 'solo') ? 'block' : 'none';
        });
    </script>
</body>
</html>
