/**
 * KARIOKIMXLI - Utilidades JavaScript Comunes
 * Manejo de notificaciones, AJAX seguro y utilidades de UI
 */

const KarioUtils = {
    /**
     * Muestra notificación Toast
     * @param {string} message - Mensaje a mostrar
     * @param {string} type - 'success', 'error', 'warning', 'info'
     */
    toast: function(message, type = 'info') {
        const container = document.getElementById('toast-container') || this.createToastContainer();
        
        const toast = document.createElement('div');
        toast.className = `toast ${type}`;
        toast.textContent = message;
        
        container.appendChild(toast);
        
        // Auto eliminar después de 4 segundos
        setTimeout(() => {
            toast.style.opacity = '0';
            toast.style.transform = 'translateX(100%)';
            setTimeout(() => toast.remove(), 300);
        }, 4000);
    },
    
    createToastContainer: function() {
        const container = document.createElement('div');
        container.id = 'toast-container';
        document.body.appendChild(container);
        return container;
    },
    
    /**
     * Petición AJAX segura con manejo de errores
     * @param {string} url - Endpoint
     * @param {object} data - Datos a enviar
     * @param {string} method - 'POST' o 'GET'
     * @returns {Promise}
     */
    ajax: function(url, data = {}, method = 'POST') {
        return new Promise((resolve, reject) => {
            const options = {
                method: method,
                headers: {
                    'Content-Type': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest'
                }
            };
            
            if (method === 'POST' && Object.keys(data).length > 0) {
                options.body = JSON.stringify(data);
            } else if (method === 'GET' && Object.keys(data).length > 0) {
                const queryString = new URLSearchParams(data).toString();
                url += (url.includes('?') ? '&' : '?') + queryString;
            }
            
            fetch(url, options)
                .then(response => {
                    if (!response.ok) throw new Error(`HTTP ${response.status}`);
                    return response.json();
                })
                .then(data => {
                    if (data.success) {
                        resolve(data);
                    } else {
                        this.toast(data.message || 'Error en la operación', 'error');
                        reject(data);
                    }
                })
                .catch(error => {
                    console.error('AJAX Error:', error);
                    this.toast('Error de conexión con el servidor', 'error');
                    reject(error);
                });
        });
    },
    
    /**
     * Formatea tiempo estimado en minutos
     * @param {number} position - Posición en la fila
     * @param {number} avgDuration - Duración promedio por canción (default 4 min)
     * @returns {string}
     */
    formatWaitTime: function(position, avgDuration = 4) {
        const minutes = position * avgDuration;
        if (minutes < 60) return `${minutes} min`;
        const hours = Math.floor(minutes / 60);
        const mins = minutes % 60;
        return `${hours}h ${mins}m`;
    },
    
    /**
     * Actualiza badges de estado dinámicamente
     * @param {string} status - Estado actual
     * @returns {string} HTML del badge
     */
    getStatusBadge: function(status) {
        const labels = {
            'pending': 'Pendiente',
            'approved': 'Aprobada',
            'playing': '🎤 Cantando Ahora',
            'done': 'Completada',
            'cancelled': 'Cancelada'
        };
        return `<span class="status-badge status-${status}">${labels[status] || status}</span>`;
    },
    
    /**
     * Polling para actualizar datos en tiempo real
     * @param {Function} callback - Función a ejecutar
     * @param {number} interval - Intervalo en ms
     * @returns {Function} Función para detener el polling
     */
    startPolling: function(callback, interval = 5000) {
        callback(); // Ejecutar inmediatamente
        const timerId = setInterval(callback, interval);
        return () => clearInterval(timerId);
    }
};

// Exportar para uso global
window.KarioUtils = KarioUtils;
