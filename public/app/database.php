<?php
declare(strict_types=1);

final class ShopDatabase
{
    public function __construct(private mysqli|PDO $connection) {}

    public function usesPostgres(): bool
    {
        return $this->connection instanceof PDO;
    }

    public function beginTransaction(): void
    {
        if ($this->connection instanceof PDO) {
            $this->connection->beginTransaction();
        } else {
            $this->connection->begin_transaction();
        }
    }

    public function commit(): void
    {
        $this->connection->commit();
    }

    public function rollBack(): void
    {
        if ($this->connection instanceof PDO && !$this->connection->inTransaction()) {
            return;
        }
        $this->connection->rollBack();
    }

    public function execute(string $sql, array $parameters = []): mysqli_result|PDOStatement|bool
    {
        if ($this->connection instanceof mysqli) {
            return $this->connection->execute_query($sql, $parameters);
        }
        $statement = $this->connection->prepare($sql);
        foreach ($parameters as $index => $value) {
            $type = match (true) {
                $value === null => PDO::PARAM_NULL,
                is_bool($value) => PDO::PARAM_BOOL,
                is_int($value) => PDO::PARAM_INT,
                default => PDO::PARAM_STR,
            };
            $statement->bindValue($index + 1, $value, $type);
        }
        $statement->execute();
        return $statement;
    }
}

function shopConfiguration(): array
{
    $configPath = dirname(__DIR__) . '/config.local.php';
    return is_file($configPath) ? require $configPath : [];
}

function database(?callable $recordTiming = null): ShopDatabase
{
    return match (getenv('SHOP_DB_DRIVER') ?: 'mysql') {
        'mysql' => new ShopDatabase(connectMySql()),
        'pgsql' => new ShopDatabase(connectPostgres($recordTiming)),
        default => throw new RuntimeException('Unknown shop database driver.'),
    };
}

function connectMySql(): mysqli
{
    mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
    $config = shopConfiguration();
    $useTls = getenv('SHOP_DB_SSL') === '1';
    $connection = new mysqli();
    $connection->options(MYSQLI_OPT_CONNECT_TIMEOUT, 4);
    if ($useTls) {
        $caFile = getenv('SHOP_DB_SSL_CA') ?: '/etc/ssl/certs/ca-certificates.crt';
        $connection->options(MYSQLI_OPT_SSL_VERIFY_SERVER_CERT, true);
        $connection->ssl_set(null, null, $caFile, null, null);
    }
    $connection->real_connect(
        $config['host'] ?? (getenv('SHOP_DB_HOST') ?: 'localhost'),
        $config['user'] ?? (getenv('SHOP_DB_USER') ?: 'root'),
        $config['password'] ?? (getenv('SHOP_DB_PASSWORD') ?: ''),
        $config['name'] ?? (getenv('SHOP_DB_NAME') ?: 'autoshop'),
        (int) ($config['port'] ?? (getenv('SHOP_DB_PORT') ?: 3306)),
        $config['socket'] ?? (getenv('SHOP_DB_SOCKET') ?: null),
        $useTls ? MYSQLI_CLIENT_SSL : 0
    );
    if ($useTls && empty($connection->query("SHOW SESSION STATUS LIKE 'Ssl_cipher'")->fetch_assoc()['Value'])) {
        $connection->close();
        throw new RuntimeException('The database connection requires TLS.');
    }
    $connection->set_charset('utf8mb4');
    $connection->query("SET time_zone = '+08:00'");
    return $connection;
}

function connectPostgres(?callable $recordTiming = null): PDO
{
    $host = getenv('SHOP_DB_HOST') ?: '';
    $name = getenv('SHOP_DB_NAME') ?: 'postgres';
    $user = getenv('SHOP_DB_USER') ?: '';
    $port = filter_var(getenv('SHOP_DB_PORT') ?: '5432', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 65535]]);
    if (!preg_match('/\A[a-zA-Z0-9.\-]+\z/', $host) || !preg_match('/\A[a-zA-Z0-9_\-]+\z/', $name) || !$user || !$port) {
        throw new RuntimeException('Check the PostgreSQL connection settings.');
    }
    $useTls = getenv('SHOP_DB_SSL') !== '0';
    if (!$useTls && !in_array($host, ['localhost', '127.0.0.1'], true)) {
        throw new RuntimeException('Hosted PostgreSQL connections require verified TLS.');
    }
    $ssl = $useTls ? 'verify-full' : 'disable';
    $dsn = "pgsql:host=$host;port=$port;dbname=$name;connect_timeout=4;sslmode=$ssl";
    if ($useTls) {
        $caFile = getenv('SHOP_DB_SSL_CA') ?: '/etc/ssl/certs/ca-certificates.crt';
        if (!preg_match('~\A/[a-zA-Z0-9_./\-]+\z~', $caFile) || !is_readable($caFile)) {
            throw new RuntimeException('The PostgreSQL CA certificate file is not readable.');
        }
        $dsn .= ";sslrootcert=$caFile";
    }
    $connectStart = hrtime(true);
    $connection = new PDO($dsn, $user, (string) getenv('SHOP_DB_PASSWORD'), [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    $setupStart = hrtime(true);
    $connection->exec('SET search_path TO pg_catalog, autoshop');
    $connection->exec("SET TIME ZONE 'Asia/Manila'");
    if ($recordTiming !== null) {
        $setupEnd = hrtime(true);
        $recordTiming('db_connect', $setupStart - $connectStart);
        $recordTiming('db_setup', $setupEnd - $setupStart);
    }
    return $connection;
}

function rows(ShopDatabase $db, string $sql, array $parameters = []): array
{
    $result = $db->execute($sql, $parameters);
    return $result instanceof mysqli_result ? $result->fetch_all(MYSQLI_ASSOC) : $result->fetchAll(PDO::FETCH_ASSOC);
}

function row(ShopDatabase $db, string $sql, array $parameters = []): ?array
{
    $result = $db->execute($sql, $parameters);
    return $result instanceof mysqli_result ? $result->fetch_assoc() : ($result->fetch(PDO::FETCH_ASSOC) ?: null);
}
