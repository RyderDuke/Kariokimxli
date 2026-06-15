<?php
/**
 * KARIOKIMXLI - Panel del DJ/KJ
 * 
 * Punto de entrada principal para el operador del karaoke.
 * Permite: aprobar solicitudes, reordenar cola, marcar como "en reproducción", etc.
 * 
 * Características clave:
 * - Vista completa de la cola con filtros
 * - Acciones rápidas con atajos de teclado
 * - Historial del cantante visible
 * - Control total manual (sobreescribe automatismos)
 */

// Bootstrap
require_once dirname(__DIR__, 2) . '/includes/security.php';
require_once dirname(__DIR__, 2) . '/core/Database.php';

use KariokiMXLI\Core\Database;

session_start();

// Verificar autenticación (simplificado para MVP)
// En producción: implementar login real con roles
$isAuthenticated = isset($_SESSION['dj_authenticated']) && $_SESSION['dj_authenticated'] === true;

// Si no está autenticado y no es modo demo, mostrar login
if (!$isAuthenticated && !isset($_GET['demo'])) {
    require __DIR__ . '/login.php';
    exit;
}

try {
    $db = Database::getInstance();
    
    // Obtener venue activo (para MVP asumimos uno solo, después será multi-tenant)
    $venue = $db->queryOne("SELECT * FROM venues WHERE is_active = TRUE LIMIT 1");
    
    if (!$venue) {
        die('❌ No hay un venue configurado. Contacta al administrador.');
    }
    
    $venueId = $venue['id'];
    
    // Cargar reglas
    $defaultRules = require dirname(__DIR__, 2) . '/config/rules.php';
    $rulesRaw = $db->query(
        "SELECT rule_key, rule_value, rule_type FROM venue_rules WHERE venue_id = ? AND is_active = TRUE",
        [$venueId]
    );
    
    $rules = $defaultRules;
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
    
    // Obtener filtros de la URL
    $statusFilter = $_GET['status'] ?? 'all'; // all, pending, approved, ready, playing
    $tableFilter = $_GET['table'] ?? 'all';
    
    // Construir query de cola con filtros
    $whereClause = "WHERE sr.venue_id = ?";
    $params = [$venueId];
    
    if ($statusFilter !== 'all') {
        $whereClause .= " AND sr.status = ?";
        $params[] = $statusFilter;
    }
    
    if ($tableFilter !== 'all') {
        $whereClause .= " AND sr.table_id = ?";
        $params[] = $tableFilter;
    }
    
    // Query principal de la cola
    $queueQuery = "
        SELECT 
            sr.id,
            sr.status,
            sr.priority,
            sr.position_in_queue,
            sr.requested_at,
            sr.approved_at,
            sr.started_at,
            s.name AS singer_name,
            s.total_songs,
            s.last_performance_at,
            t.table_number,
            COALESCE(sr.custom_song_title, sg.title) AS song_title,
            COALESCE(sr.custom_artist, sg.artist) AS artist,
            sr.participation_type,
            sr.additional_singers,
            sr.dedication_message,
            TIMESTAMPDIFF(MINUTE, sr.requested_at, NOW()) AS minutes_waiting,
            CASE 
                WHEN s.total_songs = 0 THEN '🆕'
                WHEN s.is_vip = TRUE THEN '⭐'
                ELSE ''
            END AS singer_badge
        FROM song_requests sr
        JOIN singers s ON sr.singer_id = s.id
        JOIN tables t ON sr.table_id = t.id
        LEFT JOIN songs sg ON sr.song_id = sg.id
        {$whereClause}
        ORDER BY 
            CASE sr.status 
                WHEN 'playing' THEN 1 
                WHEN 'ready' THEN 2 
                WHEN 'approved' THEN 3 
                WHEN 'pending' THEN 4 
                ELSE 5 
            END,
            sr.priority DESC,
            sr.position_in_queue ASC,
            sr.requested_at ASC
    ";
    
    $queue = $db->query($queueQuery, $params);
    
    // Obtener mesas activas para filtro
    $tables = $db->query(
        "SELECT id, table_number FROM tables WHERE venue_id = ? AND is_active = TRUE ORDER BY table_number",
        [$venueId]
    );
    
    // Estadísticas rápidas
    $stats = $db->queryOne("
        SELECT 
            COUNT(*) as total,
            SUM(CASE WHEN status = 'pending' THEN 1 ELSE 0 END) as pending_count,
            SUM(CASE WHEN status = 'approved' THEN 1 ELSE 0 END) as approved_count,
            SUM(CASE WHEN status = 'ready' THEN 1 ELSE 0 END) as ready_count,
            SUM(CASE WHEN status = 'playing' THEN 1 ELSE 0 END) as playing_count
        FROM song_requests 
        WHERE venue_id = ? AND DATE(requested_at) = CURDATE()
    ", [$venueId]);
    
    // Obtener notificaciones sin leer para el DJ
    $notifications = $db->query(
        "SELECT * FROM notifications 
         WHERE venue_id = ? AND recipient_type = 'dj' AND is_read = FALSE 
         ORDER BY created_at DESC 
         LIMIT 10",
        [$venueId]
    );
    
} catch (\Exception $e) {
    error_log("Error en panel DJ: " . $e->getMessage());
    die('❌ Error cargando el panel del DJ. Revisa los logs.');
}

?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Panel DJ - <?= htmlspecialchars($venue['name']) ?></title>
    <link rel="stylesheet" href="<?= dirname(__DIR__) ?>/assets/css/dj.css">
    <meta name="theme-color" content="#004E89">
</head>
<body class="dj-module">
    
    <!-- Header con estadísticas -->
    <header class="dj-header">
        <div class="header-left">
            <h1>🎤 Panel DJ - <?= htmlspecialchars($venue['name']) ?></h1>
            <?php if (!empty($notifications)): ?>
                <span class="notification-badge" title="<?= count($notifications) ?> notificaciones">
                    🔔 <?= count($notifications) ?>
                </span>
            <?php endif; ?>
        </div>
        
        <div class="header-stats">
            <div class="stat-card">
                <span class="stat-number"><?= $stats['total'] ?></span>
                <span class="stat-label">Total hoy</span>
            </div>
            <div class="stat-card pending">
                <span class="stat-number"><?= $stats['pending_count'] ?></span>
                <span class="stat-label">Pendientes</span>
            </div>
            <div class="stat-card approved">
                <span class="stat-number"><?= $stats['approved_count'] ?></span>
                <span class="stat-label">En cola</span>
            </div>
            <div class="stat-card playing">
                <span class="stat-number"><?= $stats['playing_count'] ?></span>
                <span class="stat-label">Sonando</span>
            </div>
        </div>
        
        <div class="header-actions">
            <a href="?status=pending" class="btn btn-sm <?= $statusFilter === 'pending' ? 'active' : '' ?>">Pendientes</a>
            <a href="?status=approved" class="btn btn-sm <?= $statusFilter === 'approved' ? 'active' : '' ?>">Cola</a>
            <a href="?demo=1" class="btn btn-sm">Modo Demo</a>
            <a href="?logout=1" class="btn btn-sm btn-danger">Salir</a>
        </div>
    </header>
    
    <!-- Filtros rápidos -->
    <div class="filter-bar">
        <form method="GET" class="filter-form">
            <label>Filtrar por mesa:</label>
            <select name="table" onchange="this.form.submit()">
                <option value="all">Todas</option>
                <?php foreach ($tables as $t): ?>
                    <option value="<?= $t['id'] ?>" <?= $tableFilter == $t['id'] ? 'selected' : '' ?>>
                        <?= htmlspecialchars($t['table_number']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
            
            <label>Estado:</label>
            <select name="status" onchange="this.form.submit()">
                <option value="all" <?= $statusFilter === 'all' ? 'selected' : '' ?>>Todos</option>
                <option value="pending" <?= $statusFilter === 'pending' ? 'selected' : '' ?>>Pendientes</option>
                <option value="approved" <?= $statusFilter === 'approved' ? 'selected' : '' ?>>Aprobadas</option>
                <option value="ready" <?= $statusFilter === 'ready' ? 'selected' : '' ?>>Siguiente</option>
                <option value="playing" <?= $statusFilter === 'playing' ? 'selected' : '' ?>>Sonando</option>
            </select>
        </form>
        
        <div class="quick-actions">
            <button class="btn btn-primary" onclick="approveAllPending()">✅ Aprobar todas pendientes</button>
            <button class="btn btn-warning" onclick="clearCompleted()">🧹 Limpiar completadas</button>
        </div>
    </div>
    
    <!-- Cola principal -->
    <main class="dj-main">
        <div class="queue-container">
            <h2>📋 Cola de Karaoke</h2>
            
            <?php if (empty($queue)): ?>
                <div class="empty-state">
                    <p>🎵 No hay solicitudes en este momento</p>
                    <p class="hint">Los clientes escanearán el QR para pedir canciones</p>
                </div>
            <?php else: ?>
                <table class="queue-table">
                    <thead>
                        <tr>
                            <th>Pos</th>
                            <th>Mesa</th>
                            <th>Cantante</th>
                            <th>Canción</th>
                            <th>Tipo</th>
                            <th>Estado</th>
                            <th>Espera</th>
                            <th>Acciones</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($queue as $index => $request): ?>
                            <tr class="queue-row status-<?= $request['status'] ?>" data-request-id="<?= $request['id'] ?>">
                                <td class="position">
                                    <?= $request['singer_badge'] ?>
                                    <?php if ($request['status'] === 'playing'): ?>
                                        🎵 NOW
                                    <?php else: ?>
                                        #<?= $request['position_in_queue'] ?: $index + 1 ?>
                                    <?php endif; ?>
                                </td>
                                <td class="table-number"><?= htmlspecialchars($request['table_number']) ?></td>
                                <td class="singer">
                                    <strong><?= htmlspecialchars($request['singer_name']) ?></strong>
                                    <small>
                                        (<?= $request['total_songs'] ?> canciones)
                                        <?php if ($request['additional_singers']): ?>
                                            + <?= count(json_decode($request['additional_singers'])) ?> más
                                        <?php endif; ?>
                                    </small>
                                    <?php if ($request['dedication_message']): ?>
                                        <br><em>💝 <?= htmlspecialchars($request['dedication_message']) ?></em>
                                    <?php endif; ?>
                                </td>
                                <td class="song">
                                    <?= htmlspecialchars($request['song_title']) ?>
                                    <br><small><?= htmlspecialchars($request['artist']) ?></small>
                                </td>
                                <td class="type">
                                    <?php
                                    $typeIcons = ['solo' => '🎤', 'duet' => '👥', 'group' => '🎭'];
                                    echo $typeIcons[$request['participation_type']] ?? '🎤';
                                    ?>
                                </td>
                                <td class="status">
                                    <span class="badge badge-<?= $request['status'] ?>">
                                        <?= $rules['statuses'][$request['status']] ?? $request['status'] ?>
                                    </span>
                                </td>
                                <td class="wait-time">
                                    <?= $request['minutes_waiting'] ?> min
                                </td>
                                <td class="actions">
                                    <?php if ($request['status'] === 'pending'): ?>
                                        <button class="btn btn-sm btn-success" onclick="updateStatus(<?= $request['id'] ?>, 'approved')">
                                            ✅ Aprobar
                                        </button>
                                        <button class="btn btn-sm btn-danger" onclick="updateStatus(<?= $request['id'] ?>, 'cancelled')">
                                            ❌ Rechazar
                                        </button>
                                    <?php elseif ($request['status'] === 'approved'): ?>
                                        <button class="btn btn-sm btn-primary" onclick="updateStatus(<?= $request['id'] ?>, 'ready')">
                                            ⏭️ Siguiente
                                        </button>
                                        <button class="btn btn-sm btn-warning" onclick="moveUp(<?= $request['id'] ?>)">
                                            ⬆️ Subir
                                        </button>
                                        <button class="btn btn-sm btn-warning" onclick="moveDown(<?= $request['id'] ?>)">
                                            ⬇️ Bajar
                                        </button>
                                    <?php elseif ($request['status'] === 'ready'): ?>
                                        <button class="btn btn-sm btn-success" onclick="updateStatus(<?= $request['id'] ?>, 'playing')">
                                            ▶️ Reproducir
                                        </button>
                                    <?php elseif ($request['status'] === 'playing'): ?>
                                        <button class="btn btn-sm btn-success" onclick="updateStatus(<?= $request['id'] ?>, 'sung')">
                                            ✔️ Completar
                                        </button>
                                        <button class="btn btn-sm btn-warning" onclick="updateStatus(<?= $request['id'] ?>, 'skipped')">
                                            ⏩ Omitir
                                        </button>
                                    <?php endif; ?>
                                    
                                    <button class="btn btn-sm btn-info" onclick="showSingerHistory(<?= $request['singer_id'] ?>)">
                                        📜 Historial
                                    </button>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>
        </div>
        
        <!-- Panel lateral de información -->
        <aside class="dj-sidebar">
            <div class="sidebar-card">
                <h3>⚡ Atajos de Teclado</h3>
                <ul class="shortcuts-list">
                    <li><kbd>A</kbd> Aprobar pendiente</li>
                    <li><kbd>R</kbd> Marcar como "Siguiente"</li>
                    <li><kbd>P</kbd> Reproducir</li>
                    <li><kbd>C</kbd> Completar</li>
                    <li><kbd>S</kbd> Omitir</li>
                    <li><kbd>↑</kbd><kbd>↓</kbd> Mover selección</li>
                    <li><kbd>F</kbd> Filtrar</li>
                    <li><kbd>Esc</kbd> Cancelar</li>
                </ul>
            </div>
            
            <div class="sidebar-card">
                <h3>📊 Métricas Rápidas</h3>
                <div id="realtime-metrics">
                    <!-- Se actualiza vía AJAX -->
                </div>
            </div>
            
            <div class="sidebar-card">
                <h3>🔔 Notificaciones</h3>
                <div id="notifications-list">
                    <?php foreach ($notifications as $notif): ?>
                        <div class="notification-item">
                            <p><strong><?= htmlspecialchars($notif['title']) ?></strong></p>
                            <p><?= htmlspecialchars($notif['message']) ?></p>
                            <small><?= date('H:i', strtotime($notif['created_at'])) ?></small>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
        </aside>
    </main>
    
    <!-- Modal de historial del cantante -->
    <div id="singer-history-modal" class="modal" style="display:none;">
        <div class="modal-content">
            <h3>📜 Historial del Cantante</h3>
            <div id="singer-history-content"></div>
            <button class="btn btn-secondary" onclick="closeModal()">Cerrar</button>
        </div>
    </div>
    
    <script src="<?= dirname(__DIR__) ?>/assets/js/dj.js"></script>
    <script>
        // Configurar variables globales para JS
        const venueId = <?= $venueId ?>;
        const rules = <?= json_encode($rules) ?>;
        const currentFilter = {
            status: '<?= $statusFilter ?>',
            table: '<?= $tableFilter ?>'
        };
        
        // Auto-refresh cada 10 segundos
        setInterval(() => {
            fetchQueueUpdate();
            fetchNotifications();
        }, 10000);
        
        // Funciones de acción rápida
        function updateStatus(requestId, newStatus) {
            fetch('api/request-status.php', {
                method: 'POST',
                headers: {'Content-Type': 'application/json'},
                body: JSON.stringify({request_id: requestId, status: newStatus})
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    location.reload(); // Recargar para ver cambios
                } else {
                    alert('Error: ' + data.error);
                }
            });
        }
        
        function approveAllPending() {
            if (!confirm('¿Aprobar todas las solicitudes pendientes?')) return;
            
            fetch('api/approve-all.php', {method: 'POST'})
                .then(response => response.json())
                .then(data => {
                    if (data.success) location.reload();
                });
        }
        
        function showSingerHistory(singerId) {
            fetch(`api/singer-history.php?singer_id=${singerId}`)
                .then(response => response.json())
                .then(data => {
                    document.getElementById('singer-history-content').innerHTML = data.html;
                    document.getElementById('singer-history-modal').style.display = 'block';
                });
        }
        
        function closeModal() {
            document.getElementById('singer-history-modal').style.display = 'none';
        }
    </script>
</body>
</html>
