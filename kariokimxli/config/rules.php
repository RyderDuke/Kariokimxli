<?php
/**
 * KARIOKIMXLI - Reglas de Negocio Configurables v2.0
 * Centraliza toda la lógica de negocio para fácil ajuste.
 * Optimizado para rendimiento, seguridad y escalabilidad.
 */

return [
    // === LÍMITES DE SOLICITUDES (CRÍTICO) ===
    'max_songs_per_table_active' => 2,
    'max_songs_per_singer_active' => 1,
    'max_songs_per_request' => 5,
    'max_pending_requests_global' => 50,
    
    // === COOLDOWN Y ROTACIÓN ===
    'cooldown_turns_after_singing' => 3,
    'new_singer_priority_boost' => 5,
    'table_no_show_timeout_minutes' => 10,
    'request_expiration_minutes' => 30,
    'grace_period_seconds' => 300,
    
    // === ESTADOS DEL SISTEMA ===
    'allowed_states' => [
        'pending' => ['label' => 'Pendiente', 'color' => '#FFA500', 'dj_action_required' => true],
        'approved' => ['label' => 'Aprobada', 'color' => '#4CAF50', 'dj_action_required' => false],
        'now_playing' => ['label' => 'En Reproducción', 'color' => '#2196F3', 'dj_action_required' => false],
        'sung' => ['label' => 'Cantada', 'color' => '#9E9E9E', 'dj_action_required' => false],
        'skipped' => ['label' => 'Omitida', 'color' => '#FF5722', 'dj_action_required' => true],
        'cancelled' => ['label' => 'Cancelada', 'color' => '#F44336', 'dj_action_required' => true],
        'expired' => ['label' => 'Expirada', 'color' => '#757575', 'dj_action_required' => false],
        'no_show' => ['label' => 'No Se Presentó', 'color' => '#607D8B', 'dj_action_required' => true],
    ],
    
    // === TIPOS DE PARTICIPACIÓN ===
    'participation_types' => [
        'solo' => ['label' => 'Solo', 'min_singers' => 1, 'max_singers' => 1, 'priority_boost' => 0],
        'duet' => ['label' => 'Dúo', 'min_singers' => 2, 'max_singers' => 2, 'priority_boost' => 2],
        'group' => ['label' => 'Grupo', 'min_singers' => 3, 'max_singers' => 10, 'priority_boost' => 3],
    ],
    
    // === PRIORIDADES ===
    'priority_weights' => [
        'base' => 0,
        'new_singer' => 5,
        'first_time_tonight' => 3,
        'returning_singer' => 0,
        'vip_table' => 3,
        'birthday' => 4,
        'paid_priority' => 10,
        'group_participation' => 2,
        'long_wait_bonus' => 1,
        'dedication' => 1,
    ],
    'priority_calculation_max' => 20,
    
    // === NOTIFICACIONES ===
    'notify_when_positions_away' => 2,
    'notify_on_approval' => true,
    'notify_on_rejection' => true,
    'notify_on_now_playing' => true,
    'notify_on_skip' => true,
    'notify_channels' => ['web'],
    'notification_polling_seconds' => 5,
    
    // === MESA ===
    'qr_code_prefix' => 'KARIO-',
    'allow_table_merge' => true,
    'table_identification_method' => 'qr_unique_id',
    'max_tables_per_venue' => 50,
    
    // === CATÁLOGO ===
    'enable_song_search' => true,
    'min_search_chars' => 3,
    'suggest_similar_songs' => true,
    'search_result_limit' => 20,
    'block_explicit_content' => false,
    'explicit_hours_block' => [],
    'allow_custom_songs' => true,
    'custom_song_requires_approval' => true,
    
    // === SEGURIDAD ===
    'csrf_protection_enabled' => true,
    'rate_limit_requests_per_minute' => 10,
    'rate_limit_ban_minutes' => 15,
    'sanitize_all_inputs' => true,
    'validate_csrf_token' => true,
    'max_name_length' => 50,
    'max_song_title_length' => 100,
    'max_artist_length' => 100,
    'profanity_filter_enabled' => false,
    'blacklist_check_enabled' => true,
    'ip_whitelist_admin' => [],
    
    // === RENDIMIENTO ===
    'cache_enabled' => true,
    'cache_ttl_seconds' => 30,
    'queue_cache_key' => 'kario_queue_',
    'db_use_prepared_statements' => true,
    'db_connection_pool_size' => 10,
    'lazy_load_singer_history' => true,
    
    // === MÉTRICAS ===
    'track_performance_metrics' => true,
    'daily_report_time' => '23:59',
    'retention_days' => 365,
    'metrics_to_track' => [
        'songs_per_hour',
        'avg_wait_time',
        'participation_rate',
        'top_songs',
        'top_singers',
        'top_tables',
        'rejection_rate',
        'no_show_rate',
    ],
    'export_formats' => ['csv', 'pdf', 'xlsx'],
    
    // === MONETIZACIÓN ===
    'enable_paid_priority' => false,
    'paid_priority_cost' => 50.00,
    'paid_priority_max_per_night' => 3,
    'enable_tips' => true,
    'tip_suggestions' => [20, 50, 100],
    'tip_recipient_split' => ['dj' => 0.7, 'venue' => 0.3],
    'currency_symbol' => '$',
    'currency_code' => 'MXN',
    
    // === PANTALLA PÚBLICA ===
    'public_queue_display_size' => 10,
    'show_current_singer_info' => true,
    'show_estimated_wait_time' => true,
    'show_dedication_messages' => true,
    'display_update_interval_seconds' => 5,
    'display_theme' => 'dark',
    'allow_public_voting' => false,
    
    // === MODO DJ ===
    'dj_shortcuts_enabled' => true,
    'dj_keyboard_shortcuts' => [
        'approve' => 'A',
        'reject' => 'R',
        'play' => 'Space',
        'skip' => 'S',
        'next' => 'N',
    ],
    'dj_auto_advance' => false,
    'confirm_skip_required' => true,
    'show_singer_history_panel' => true,
    'allow_bulk_actions' => true,
    'allow_manual_priority_override' => true,
    'dj_session_timeout_minutes' => 60,
    
    // === SISTEMA ===
    'timezone' => 'America/Mexico_City',
    'date_format' => 'd/m/Y',
    'time_format' => 'H:i',
    'datetime_format' => 'd/m/Y H:i',
    'db_datetime_format' => 'Y-m-d H:i:s',
    'locale' => 'es_MX',
    'language' => 'es',
    'version' => '2.0.0',
    'build_date' => '2025-06-15',
    
    // === VENUE DEFAULTS ===
    'venue_defaults' => [
        'name' => 'Mi Karaoke Bar',
        'timezone' => 'America/Mexico_City',
        'language' => 'es',
        'currency' => 'MXN',
        'colors' => [
            'primary' => '#FF6B35',
            'secondary' => '#004E89',
            'accent' => '#FFD23F',
            'background' => '#1A1A2E',
        ],
        'logo_path' => '/assets/img/logo.png',
        'welcome_message' => '¡Bienvenido a KARIOKIMXLI!',
    ],
    
    // === AUDITORÍA ===
    'audit_log_enabled' => true,
    'audit_log_retention_days' => 180,
    'log_actions' => [
        'login', 'logout', 'song_request_create', 'song_request_approve',
        'song_request_reject', 'song_request_skip', 'song_request_cancel',
        'queue_reorder', 'priority_change', 'settings_change', 'user_blacklist', 'export_data',
    ],
];
