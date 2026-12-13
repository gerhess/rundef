<?php
declare(strict_types=1);

namespace RunDef\Core\Database;

use PDO;
use PDOException;
use RuntimeException;

final class Database
{
    private $pdo;

    public function __construct(array $config)
    {
        $dsn = sprintf('mysql:host=%s;port=%d;dbname=%s;charset=%s', $config['host'], $config['port'], $config['database'], $config['charset']);
        try {
            $this->pdo = new PDO($dsn, $config['username'], $config['password'], [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
            ]);
        } catch (PDOException $e) {
            throw new RuntimeException('No se pudo conectar con la base de datos de RunDef.', 0, $e);
        }
    }

    public function pdo(): PDO { return $this->pdo; }

    public function fetchOne(string $sql, array $params = []): ?array
    {
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        $row = $stmt->fetch();
        return $row === false ? null : $row;
    }

    public function fetchAll(string $sql, array $params = []): array
    {
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    public function execute(string $sql, array $params = []): int
    {
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->rowCount();
    }

    public function transaction(callable $operation)
    {
        if ($this->pdo->inTransaction()) {
            $savepoint = 'rundef_nested_'.bin2hex(random_bytes(4));
            $this->pdo->exec('SAVEPOINT '.$savepoint);
            try {
                $result = $operation($this);
                $this->pdo->exec('RELEASE SAVEPOINT '.$savepoint);
                return $result;
            } catch (\Throwable $e) {
                $this->pdo->exec('ROLLBACK TO SAVEPOINT '.$savepoint);
                $this->pdo->exec('RELEASE SAVEPOINT '.$savepoint);
                throw $e;
            }
        }
        $this->pdo->beginTransaction();
        try {
            $result = $operation($this);
            $this->pdo->commit();
            return $result;
        } catch (\Throwable $e) {
            if ($this->pdo->inTransaction()) $this->pdo->rollBack();
            throw $e;
        }
    }
}

