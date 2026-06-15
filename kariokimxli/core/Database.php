<?php
/**
 * KARIOKIMXLI - Configuración de Base de Datos
 * Singleton para conexión MySQL
 */

namespace KariokiMXLI\Core;

use PDO;
use PDOException;

class Database
{
    private static ?Database $instance = null;
    private ?PDO $connection = null;
    private array $config;

    /**
     * Constructor privado para patrón Singleton
     */
    private function __construct()
    {
        $this->loadConfig();
        $this->connect();
    }

    /**
     * Prevenir clonación
     */
    private function __clone() {}

    /**
     * Prevenir deserialización
     */
    public function __wakeup()
    {
        throw new \Exception("Cannot unserialize singleton");
    }

    /**
     * Obtener instancia única
     */
    public static function getInstance(): Database
    {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    /**
     * Cargar configuración desde archivo
     */
    private function loadConfig(): void
    {
        $configFile = dirname(__DIR__) . '/config/database.php';
        
        if (!file_exists($configFile)) {
            // Configuración por defecto si no existe el archivo
            $this->config = [
                'host' => getenv('DB_HOST') ?: 'localhost',
                'port' => getenv('DB_PORT') ?: '3306',
                'database' => getenv('DB_NAME') ?: 'kariokimxli',
                'username' => getenv('DB_USER') ?: 'root',
                'password' => getenv('DB_PASS') ?: '',
                'charset' => 'utf8mb4',
                'options' => [
                    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                    PDO::ATTR_EMULATE_PREPARES => false,
                ]
            ];
            return;
        }

        $this->config = require $configFile;
    }

    /**
     * Establecer conexión con la base de datos
     */
    private function connect(): void
    {
        try {
            $dsn = sprintf(
                "mysql:host=%s;port=%s;dbname=%s;charset=%s",
                $this->config['host'],
                $this->config['port'],
                $this->config['database'],
                $this->config['charset']
            );

            $this->connection = new PDO(
                $dsn,
                $this->config['username'],
                $this->config['password'],
                $this->config['options'] ?? []
            );

            // Verificar que la conexión esté activa
            $this->connection->query('SELECT 1');
            
        } catch (PDOException $e) {
            // Log del error
            error_log("Database connection failed: " . $e->getMessage());
            
            // En producción, no mostrar detalles técnicos
            $message = getenv('APP_ENV') === 'production' 
                ? 'Database connection failed' 
                : $e->getMessage();
                
            throw new PDOException($message, (int)$e->getCode());
        }
    }

    /**
     * Obtener conexión PDO
     */
    public function getConnection(): PDO
    {
        if ($this->connection === null) {
            $this->connect();
        }
        return $this->connection;
    }

    /**
     * Verificar si la conexión está activa
     */
    public function isConnected(): bool
    {
        if ($this->connection === null) {
            return false;
        }

        try {
            $this->connection->query('SELECT 1');
            return true;
        } catch (PDOException $e) {
            return false;
        }
    }

    /**
     * Reconectar si se perdió la conexión
     */
    public function reconnect(): void
    {
        $this->connection = null;
        $this->connect();
    }

    /**
     * Ejecutar consulta simple (SELECT)
     * @param string $sql
     * @param array $params
     * @return array
     */
    public function query(string $sql, array $params = []): array
    {
        $stmt = $this->getConnection()->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    /**
     * Ejecutar consulta y obtener un solo registro
     * @param string $sql
     * @param array $params
     * @return array|null
     */
    public function queryOne(string $sql, array $params = []): ?array
    {
        $stmt = $this->getConnection()->prepare($sql);
        $stmt->execute($params);
        $result = $stmt->fetch();
        return $result ?: null;
    }

    /**
     * Ejecutar comando (INSERT, UPDATE, DELETE)
     * @param string $sql
     * @param array $params
     * @return int Último ID insertado o filas afectadas
     */
    public function execute(string $sql, array $params = []): int
    {
        $stmt = $this->getConnection()->prepare($sql);
        $stmt->execute($params);
        
        // Retornar último ID insertado si es INSERT
        if (stripos($sql, 'INSERT') === 0) {
            return (int) $this->getConnection()->lastInsertId();
        }
        
        // Retornar filas afectadas para UPDATE/DELETE
        return $stmt->rowCount();
    }

    /**
     * Iniciar transacción
     */
    public function beginTransaction(): bool
    {
        return $this->getConnection()->beginTransaction();
    }

    /**
     * Confirmar transacción
     */
    public function commit(): bool
    {
        return $this->getConnection()->commit();
    }

    /**
     * Revertir transacción
     */
    public function rollback(): bool
    {
        return $this->getConnection()->rollBack();
    }

    /**
     * Ejecutar en transacción (closure)
     * @param callable $callback
     * @return mixed
     */
    public function transaction(callable $callback)
    {
        $this->beginTransaction();
        
        try {
            $result = $callback($this);
            $this->commit();
            return $result;
        } catch (\Exception $e) {
            $this->rollback();
            throw $e;
        }
    }

    /**
     * Obtener información de configuración (sin password)
     */
    public function getConfigInfo(): array
    {
        return [
            'host' => $this->config['host'],
            'port' => $this->config['port'],
            'database' => $this->config['database'],
            'charset' => $this->config['charset'],
        ];
    }
}
