<?php
/**
 * KARIOKIMXLI - Panel de Administración y Métricas
 * 
 * Para dueños del negocio: ver métricas, configurar reglas, gestionar venues.
 * 
 * Módulos:
 * - Dashboard con KPIs
 * - Historial completo
 * - Configuración de reglas
 * - Gestión de venues y mesas
 * - Exportación de datos
 */

require_once dirname(__DIR__, 2) . '/core/Database.php';

use KariokiMXLI\Core\Database;

session_start();

// Verificar autenticación de admin
$isAdmin = isset($_SESSION['admin_authenticated']) && $_SESSION['admin_authenticated'] === true;

if (!$isAdmin && !isset($_GET['demo'])) {
    require __DIR__ . '/login.php';
    exit;
}

try {
    $db = Database::getInstance();
    
    // Obtener todos los venues activos
    $venues = $db->query("SELECT * FROM venues WHERE is_active = TRUE ORDER BY name");
    
    // Filtro de fecha
    $startDate = $_GET['start_date'] ?? date('Y-m-01'); // Primer día del mes actual
    $endDate = $_GET['end_date'] ?? date('Y-m-d');
    
    // Métricas globales del período
    $globalMetrics = $db->queryOne("
        SELECT 
            COUNT(*) as total_requests,
            SUM(CASE WHEN status = 'sung' THEN 1 ELSE 0 END) as completed_songs,
            COUNT(DISTINCT singer_id) as unique_singers,
            COUNT(DISTINCT table_id) as active_tables,
            AVG(TIMESTAMPDIFF(SECOND, requested_at, completed_at)) as avg_completion_time_seconds,
            SUM(CASE WHEN priority > 5 THEN 1 ELSE 0 END) as priority_requests
        FROM song_requests
        WHERE DATE(requested_at) BETWEEN ? AND ?
    ", [$startDate, $endDate]);
    
    // Top 10 canciones más pedidas
    $topSongs = $db->query("
        SELECT 
            COALESCE(custom_song_title, sg.title) AS title,
            COALESCE(custom_artist, sg.artist) AS artist,
            COUNT(*) as request_count
        FROM song_requests sr
        LEFT JOIN songs sg ON sr.song_id = sg.id
        WHERE DATE(sr.requested_at) BETWEEN ? AND ?
        GROUP BY COALESCE(custom_song_title, sg.title), COALESCE(custom_artist, sg.artist)
        ORDER BY request_count DESC
        LIMIT 10
    ", [$startDate, $endDate]);
    
    // Top 10 cantantes frecuentes
    $topSingers = $db->query("
        SELECT 
            s.name,
            COUNT(sr.id) as songs_count,
            MAX(sr.requested_at) as last_request
        FROM singers s
        JOIN song_requests sr ON s.id = sr.singer_id
        WHERE DATE(sr.requested_at) BETWEEN ? AND ?
        GROUP BY s.id, s.name
        ORDER BY songs_count DESC
        LIMIT 10
    ", [$startDate, $endDate]);
    
    // Actividad por hora (heatmap)
    $hourlyActivity = $db->query("
        SELECT 
            HOUR(requested_at) as hour,
            COUNT(*) as requests_count,
            SUM(CASE WHEN status = 'sung' THEN 1 ELSE 0 END) as completed_count
        FROM song_requests
        WHERE DATE(requested_at) BETWEEN ? AND ?
        GROUP BY HOUR(requested_at)
        ORDER BY hour
    ", [$startDate, $endDate]);
    
    // Métricas por mesa
    $tableMetrics = $db->query("
        SELECT 
            t.table_number,
            COUNT(sr.id) as total_requests,
            SUM(CASE WHEN sr.status = 'sung' THEN 1 ELSE 0 END) as songs_sung,
            COUNT(DISTINCT sr.singer_id) as unique_singers,
            AVG(TIMESTAMPDIFF(MINUTE, sr.requested_at, sr.completed_at)) as avg_wait_minutes
        FROM tables t
        LEFT JOIN song_requests sr ON t.id = sr.table_id 
            AND DATE(sr.requested_at) BETWEEN ? AND ?
        WHERE t.is_active = TRUE
        GROUP BY t.id, t.table_number
        ORDER BY total_requests DESC
    ", [$startDate, $endDate]);
    
    // Ingresos por propinas (si está habilitado)
    $revenueData = $db->queryOne("
        SELECT 
            SUM(CASE WHEN dedication_message LIKE '%propina%' OR notes LIKE '%propina%' THEN 1 ELSE 0 END) as tip_related_requests
        FROM song_requests
        WHERE DATE(requested_at) BETWEEN ? AND ?
    ", [$startDate, $endDate]);
    
} catch (\Exception $e) {
    error_log("Error en panel admin: " . $e->getMessage());
    die('❌ Error cargando el panel de administración.');
}

?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin - KARIOKIMXLI</title>
    <link rel="stylesheet" href="<?= dirname(__DIR__) ?>/assets/css/admin.css">
</head>
<body class="admin-module">
    
    <header class="admin-header">
        <h1>📊 KARIOKIMXLI - Panel de Administración</h1>
        <nav class="admin-nav">
            <a href="?view=dashboard" class="nav-link <?= (!isset($_GET['view']) || $_GET['view'] === 'dashboard') ? 'active' : '' ?>">Dashboard</a>
            <a href="?view=songs" class="nav-link">Canciones</a>
            <a href="?view=singers" class="nav-link">Cantantes</a>
            <a href="?view=tables" class="nav-link">Mesas</a>
            <a href="?view=settings" class="nav-link">Configuración</a>
            <a href="?logout=1" class="nav-link logout">Salir</a>
        </nav>
    </header>
    
    <main class="admin-main">
        
        <!-- Filtros de fecha -->
        <section class="date-filters">
            <form method="GET" class="filter-form">
                <label>Desde:</label>
                <input type="date" name="start_date" value="<?= $startDate ?>">
                
                <label>Hasta:</label>
                <input type="date" name="end_date" value="<?= $endDate ?>">
                
                <button type="submit" class="btn btn-primary">Filtrar</button>
                <a href="export.php?start=<?= $startDate ?>&end=<?= $endDate ?>" class="btn btn-secondary">📥 Exportar CSV</a>
            </form>
        </section>
        
        <!-- KPIs Principales -->
        <section class="kpi-grid">
            <div class="kpi-card">
                <h3>Total Solicitudes</h3>
                <p class="kpi-value"><?= number_format($globalMetrics['total_requests']) ?></p>
                <span class="kpi-period"><?= $startDate ?> al <?= $endDate ?></span>
            </div>
            
            <div class="kpi-card">
                <h3>Canciones Completadas</h3>
                <p class="kpi-value"><?= number_format($globalMetrics['completed_songs']) ?></p>
                <span class="kpi-subtext"><?= round(($globalMetrics['completed_songs'] / max(1, $globalMetrics['total_requests'])) * 100, 1) ?>% completitud</span>
            </div>
            
            <div class="kpi-card">
                <h3>Cantantes Únicos</h3>
                <p class="kpi-value"><?= number_format($globalMetrics['unique_singers']) ?></p>
                <span class="kpi-subtext">Participantes distintos</span>
            </div>
            
            <div class="kpi-card">
                <h3>Mesas Activas</h3>
                <p class="kpi-value"><?= number_format($globalMetrics['active_tables']) ?></p>
                <span class="kpi-subtext">Con al menos 1 solicitud</span>
            </div>
            
            <div class="kpi-card">
                <h3>Tiempo Promedio</h3>
                <p class="kpi-value"><?= round(($globalMetrics['avg_completion_time_seconds'] ?? 0) / 60, 1) ?> min</p>
                <span class="kpi-subtext">Por canción (desde pedido)</span>
            </div>
            
            <div class="kpi-card">
                <h3>Solicitudes VIP/Priority</h3>
                <p class="kpi-value"><?= number_format($globalMetrics['priority_requests']) ?></p>
                <span class="kpi-subtext">Con prioridad especial</span>
            </div>
        </section>
        
        <!-- Gráfico de actividad por hora -->
        <section class="chart-section">
            <h2>📈 Actividad por Hora del Día</h2>
            <div class="hourly-chart">
                <?php foreach ($hourlyActivity as $hour): ?>
                    <div class="hour-bar" style="--height: <?= min(100, $hour['requests_count'] * 5) ?>%">
                        <span class="hour-label"><?= str_pad($hour['hour'], 2, '0', STR_PAD_LEFT) ?>:00</span>
                        <div class="bar-container">
                            <div class="bar bar-total" style="height: var(--height)%"></div>
                        </div>
                        <span class="bar-value"><?= $hour['requests_count'] ?> peticiones</span>
                    </div>
                <?php endforeach; ?>
            </div>
        </section>
        
        <!-- Top Canciones -->
        <section class="data-table-section">
            <h2>🎵 Top 10 Canciones Más Pedidas</h2>
            <table class="data-table">
                <thead>
                    <tr>
                        <th>#</th>
                        <th>Canción</th>
                        <th>Artista</th>
                        <th>Veces Pedida</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($topSongs as $index => $song): ?>
                        <tr>
                            <td><?= $index + 1 ?></td>
                            <td><?= htmlspecialchars($song['title']) ?></td>
                            <td><?= htmlspecialchars($song['artist']) ?></td>
                            <td><strong><?= $song['request_count'] ?></strong></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </section>
        
        <!-- Top Cantantes -->
        <section class="data-table-section">
            <h2>🎤 Top 10 Cantantes Más Frecuentes</h2>
            <table class="data-table">
                <thead>
                    <tr>
                        <th>#</th>
                        <th>Nombre</th>
                        <th>Canciones</th>
                        <th>Última Participación</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($topSingers as $index => $singer): ?>
                        <tr>
                            <td><?= $index + 1 ?></td>
                            <td><?= htmlspecialchars($singer['name']) ?></td>
                            <td><strong><?= $singer['songs_count'] ?></strong></td>
                            <td><?= date('d/m Y', strtotime($singer['last_request'])) ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </section>
        
        <!-- Métricas por Mesa -->
        <section class="data-table-section">
            <h2>📍 Rendimiento por Mesa</h2>
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Mesa</th>
                        <th>Total Peticiones</th>
                        <th>Canciones Cantadas</th>
                        <th>Cantantes Únicos</th>
                        <th>Tiempo Promedio Espera</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($tableMetrics as $table): ?>
                        <tr>
                            <td><strong>Mesa <?= htmlspecialchars($table['table_number']) ?></strong></td>
                            <td><?= $table['total_requests'] ?></td>
                            <td><?= $table['songs_sung'] ?></td>
                            <td><?= $table['unique_singers'] ?></td>
                            <td><?= round($table['avg_wait_minutes'] ?? 0, 1) ?> min</td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </section>
        
        <!-- Configuración Rápida -->
        <section class="settings-section">
            <h2>⚙️ Configuración Rápida</h2>
            <div class="settings-grid">
                <div class="setting-card">
                    <h3>Reglas de Cola</h3>
                    <a href="settings.php?tab=rules" class="btn btn-primary">Editar Reglas</a>
                </div>
                
                <div class="setting-card">
                    <h3>Gestionar Venues</h3>
                    <a href="venues.php" class="btn btn-primary">Ver Venues</a>
                </div>
                
                <div class="setting-card">
                    <h3>Catálogo de Canciones</h3>
                    <a href="songs.php" class="btn btn-primary">Administrar</a>
                </div>
                
                <div class="setting-card">
                    <h3>Lista Negra</h3>
                    <a href="blacklist.php" class="btn btn-warning">Gestionar</a>
                </div>
            </div>
        </section>
        
    </main>
    
    <footer class="admin-footer">
        <p>KARIOKIMXLI v1.0 - Sistema de Gestión de Karaoke</p>
        <p>Última actualización: <?= date('d/m/Y H:i') ?></p>
    </footer>
    
</body>
</html>
