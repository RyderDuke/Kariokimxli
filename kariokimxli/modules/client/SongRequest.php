<?php
/**
 * KARIOKIMXLI - Manejador de Solicitudes de Canciones
 * Procesa el formulario del cliente y aplica reglas de negocio
 */

namespace KariokiMXLI\Modules\Client;

use KariokiMXLI\Core\Database;

/**
 * Procesar solicitud de canción desde el formulario
 * 
 * @param Database $db Instancia de base de datos
 * @param array $table Datos de la mesa
 * @param array $rules Reglas de negocio aplicables
 * @return array Resultado con estado y datos de la solicitud
 */
function handleSongRequest($db, $table, $rules)
{
    // Sanitizar entrada
    $singerName = filter_input(INPUT_POST, 'singer_name', FILTER_SANITIZE_FULL_SPECIAL_CHARS);
    $participationType = filter_input(INPUT_POST, 'participation_type', FILTER_SANITIZE_FULL_SPECIAL_CHARS);
    $additionalSingers = filter_input(INPUT_POST, 'additional_singers', FILTER_SANITIZE_FULL_SPECIAL_CHARS);
    $dedication = filter_input(INPUT_POST, 'dedication', FILTER_SANITIZE_FULL_SPECIAL_CHARS);
    $songsInput = filter_input(INPUT_POST, 'songs', FILTER_DEFAULT, FILTER_REQUIRE_ARRAY);
    
    // Validaciones básicas
    if (!$singerName || strlen(trim($singerName)) < 2) {
        return ['success' => false, 'error' => 'Nombre inválido'];
    }
    
    if (!in_array($participationType, $rules['participation_types'] ?? ['solo', 'duet', 'group'])) {
        return ['success' => false, 'error' => 'Tipo de participación inválido'];
    }
    
    // Verificar que al menos haya una canción
    $validSongs = [];
    if (is_array($songsInput)) {
        foreach ($songsInput as $song) {
            if (!empty($song['title']) && strlen(trim($song['title'])) > 2) {
                $validSongs[] = [
                    'song_id' => !empty($song['song_id']) ? (int)$song['song_id'] : null,
                    'title' => trim($song['title']),
                    'artist' => !empty($song['artist']) ? trim($song['artist']) : null,
                ];
            }
        }
    }
    
    if (empty($validSongs)) {
        return ['success' => false, 'error' => 'Debes seleccionar al menos una canción'];
    }
    
    // Limitar número de canciones
    $maxSongs = $rules['max_songs_per_request'] ?? 3;
    $validSongs = array_slice($validSongs, 0, $maxSongs);
    
    try {
        // Iniciar transacción
        return $db->transaction(function($db) use ($table, $rules, $singerName, $participationType, $additionalSingers, $dedication, $validSongs) {
            
            // 1. Buscar o crear cantante
            $singerId = findOrCreateSinger($db, $table['venue_id'], $singerName);
            
            // 2. Verificar cooldown del cantante
            $cooldownCheck = checkSingerCooldown($db, $table['venue_id'], $singerId, $rules);
            if (!$cooldownCheck['allowed']) {
                return [
                    'success' => false, 
                    'error' => "El cantante debe esperar {$cooldownCheck['turns_remaining']} turnos antes de pedir otra canción"
                ];
            }
            
            // 3. Verificar límite de solicitudes activas por cantante
            $activeBySinger = $db->queryOne(
                "SELECT COUNT(*) as count FROM song_requests 
                 WHERE singer_id = ? AND status IN ('pending', 'approved', 'ready')",
                [$singerId]
            )['count'];
            
            $maxPerSinger = $rules['max_requests_per_singer'] ?? 1;
            if ($activeBySinger >= $maxPerSinger) {
                return ['success' => false, 'error' => 'Este cantante ya tiene una solicitud activa'];
            }
            
            // 4. Procesar cantantes adicionales para duetos/grupos
            $additionalSingersArray = [];
            if ($participationType !== 'solo' && !empty($additionalSingers)) {
                $additionalSingersArray = array_map('trim', explode(',', $additionalSingers));
                $additionalSingersArray = array_filter($additionalSingersArray); // Quitar vacíos
            }
            
            // 5. Crear solicitud por cada canción
            $requestIds = [];
            $firstPosition = null;
            
            foreach ($validSongs as $index => $song) {
                // Determinar si es canción del catálogo o personalizada
                $songId = $song['song_id'];
                $customTitle = !$songId ? $song['title'] : null;
                $customArtist = !$songId ? $song['artist'] : null;
                
                // Calcular prioridad automática
                $priority = calculateAutoPriority($db, $table['venue_id'], $singerId, $rules, $dedication, $participationType);
                
                // Insertar solicitud
                $requestId = $db->execute(
                    "INSERT INTO song_requests 
                     (venue_id, table_id, singer_id, song_id, custom_song_title, custom_artist, 
                      participation_type, additional_singers, dedication_message, priority, status, source)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'pending', 'qr')",
                    [
                        $table['venue_id'],
                        $table['id'],
                        $singerId,
                        $songId,
                        $customTitle,
                        $customArtist,
                        $participationType,
                        !empty($additionalSingersArray) ? json_encode($additionalSingersArray) : null,
                        !empty($dedication) ? $dedication : null,
                        $priority,
                    ]
                );
                
                $requestIds[] = $requestId;
                
                // Incrementar contador de solicitudes en catálogo
                if ($songId) {
                    $db->execute("UPDATE songs SET request_count = request_count + 1 WHERE id = ?", [$songId]);
                }
            }
            
            // 6. Calcular posición estimada y tiempo de espera
            $queueStats = calculateQueuePosition($db, $table['venue_id'], $requestIds[0], $rules);
            
            // 7. Registrar en logs
            $db->execute(
                "INSERT INTO activity_logs (venue_id, user_type, action, entity_type, entity_id, new_values)
                 VALUES (?, 'client', 'request_created', 'song_request', ?, ?)",
                [
                    $table['venue_id'],
                    $requestIds[0],
                    json_encode([
                        'singer' => $singerName,
                        'songs' => count($validSongs),
                        'participation' => $participationType,
                    ])
                ]
            );
            
            // 8. Obtener datos para respuesta
            $songTitle = $validSongs[0]['title'];
            $artist = $validSongs[0]['artist'] ?? 'Desconocido';
            
            // 9. Crear notificación para el DJ
            createNotification($db, $table['venue_id'], 'dj', 'new_request', 
                'Nueva solicitud de karaoke',
                "{$singerName} desde {$table['table_number']} pide: {$songTitle}",
                ['request_id' => $requestIds[0], 'table_id' => $table['id']]
            );
            
            return [
                'success' => true,
                'request_ids' => $requestIds,
                'singer_name' => $singerName,
                'song_title' => $songTitle,
                'artist' => $artist,
                'position' => $queueStats['position'],
                'estimated_wait' => $queueStats['estimated_minutes'],
            ];
        });
        
    } catch (\Exception $e) {
        error_log("Error al procesar solicitud: " . $e->getMessage());
        return ['success' => false, 'error' => 'Error al procesar tu solicitud. Intenta de nuevo.'];
    }
}

/**
 * Buscar cantante existente o crear uno nuevo
 */
function findOrCreateSinger($db, $venueId, $name)
{
    $name = trim($name);
    
    // Buscar existente (case-insensitive)
    $existing = $db->queryOne(
        "SELECT id FROM singers 
         WHERE venue_id = ? AND LOWER(name) = LOWER(?)",
        [$venueId, $name]
    );
    
    if ($existing) {
        return $existing['id'];
    }
    
    // Crear nuevo
    return $db->execute(
        "INSERT INTO singers (venue_id, name) VALUES (?, ?)",
        [$venueId, $name]
    );
}

/**
 * Verificar si el cantante está en cooldown
 */
function checkSingerCooldown($db, $venueId, $singerId, $rules)
{
    $cooldown = $db->queryOne(
        "SELECT turns_remaining, expires_at FROM singer_cooldowns 
         WHERE singer_id = ? AND turns_remaining > 0",
        [$singerId]
    );
    
    if ($cooldown && $cooldown['turns_remaining'] > 0) {
        // Verificar si ya expiró por tiempo
        if ($cooldown['expires_at'] && strtotime($cooldown['expires_at']) < time()) {
            // Resetear cooldown
            $db->execute("UPDATE singer_cooldowns SET turns_remaining = 0 WHERE singer_id = ?", [$singerId]);
            return ['allowed' => true, 'turns_remaining' => 0];
        }
        
        return [
            'allowed' => false,
            'turns_remaining' => $cooldown['turns_remaining']
        ];
    }
    
    return ['allowed' => true, 'turns_remaining' => 0];
}

/**
 * Calcular prioridad automática basada en reglas
 */
function calculateAutoPriority($db, $venueId, $singerId, $rules, $dedication, $participationType)
{
    $priority = $rules['default_priority'] ?? 0;
    
    // Verificar si es cantante nuevo
    $stats = $db->queryOne("SELECT total_songs FROM singers WHERE id = ?", [$singerId]);
    if ($stats && $stats['total_songs'] === 0 && ($rules['new_singer_priority'] ?? false)) {
        $priority += $rules['priority_rules']['new_singer'] ?? 5;
    }
    
    // Bonus por dedicatoria
    if (!empty($dedication) && ($rules['allow_dedications'] ?? true)) {
        $priority += $rules['priority_rules']['has_dedication'] ?? 1;
    }
    
    // Bonus por participación grupal
    if ($participationType !== 'solo') {
        $priority += $rules['priority_rules']['group_participation'] ?? 2;
    }
    
    return $priority;
}

/**
 * Calcular posición estimada en la cola
 */
function calculateQueuePosition($db, $venueId, $requestId, $rules)
{
    // Contar solicitudes aprobadas antes que esta
    $result = $db->queryOne(
        "SELECT COUNT(*) as count, AVG(COALESCE(sg.duration_seconds, 240)) as avg_duration
         FROM song_requests sr
         LEFT JOIN songs sg ON sr.song_id = sg.id
         WHERE sr.venue_id = ? 
         AND sr.status IN ('approved', 'ready', 'playing')
         AND (sr.position_in_queue < (SELECT position_in_queue FROM song_requests WHERE id = ?) 
              OR (sr.position_in_queue IS NULL AND sr.requested_at < (SELECT requested_at FROM song_requests WHERE id = ?)))",
        [$venueId, $requestId, $requestId]
    );
    
    $count = $result['count'] ?? 0;
    $avgDuration = $result['avg_duration'] ?? 240; // 4 minutos por defecto
    
    return [
        'position' => $count + 1,
        'estimated_minutes' => round(($count * $avgDuration) / 60),
    ];
}

/**
 * Crear notificación
 */
function createNotification($db, $venueId, $recipientType, $type, $title, $message, $data = [])
{
    $db->execute(
        "INSERT INTO notifications 
         (venue_id, recipient_type, notification_type, title, message, data, channel)
         VALUES (?, ?, ?, ?, ?, ?, 'web')",
        [$venueId, $recipientType, $type, $title, $message, json_encode($data)]
    );
}
