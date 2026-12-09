<?php

declare(strict_types=1);

class DatabaseSessionHandler implements
    SessionHandlerInterface,
    SessionUpdateTimestampHandlerInterface
{
    private ?string $lock = null;

    public function __construct(private PDO $pdo)
    {
    }

    public function open(string $path, string $name): bool
    {
        return true;
    }

    public function close(): bool
    {
        if ($this->lock !== null) {
            $stmt = $this->pdo->prepare(
                'SELECT RELEASE_LOCK(?)'
            );
            $stmt->execute([$this->lock]);
            $this->lock = null;
        }

        return true;
    }

    public function read(string $id): string|false
    {
        $lock = hash('sha256', 'opsbridge:' . $id);

        $stmt = $this->pdo->prepare(
            'SELECT GET_LOCK(?, 10)'
        );
        $stmt->execute([$lock]);

        if ((int) $stmt->fetchColumn() !== 1) {
            return false;
        }

        $this->lock = $lock;

        $stmt = $this->pdo->prepare(
            'SELECT data FROM sessions
             WHERE id = ? AND last_activity >= ?'
        );

        $stmt->execute([$id, time() - 1800]);

        $data = $stmt->fetchColumn();

        return $data === false ? '' : (string) $data;
    }

    public function write(string $id, string $data): bool
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO sessions
                (id, data, last_activity)
             VALUES (?, ?, ?)
             ON DUPLICATE KEY UPDATE
                data = ?,
                last_activity = ?'
        );

        $now = time();

        return $stmt->execute([
            $id, $data, $now, $data, $now
        ]);
    }

    public function destroy(string $id): bool
    {
        $stmt = $this->pdo->prepare(
            'DELETE FROM sessions WHERE id = ?'
        );

        return $stmt->execute([$id]);
    }

    public function gc(int $max_lifetime): int|false
    {
        $stmt = $this->pdo->prepare(
            'DELETE FROM sessions
             WHERE last_activity < ?'
        );

        $stmt->execute([time() - $max_lifetime]);

        return $stmt->rowCount();
    }

    public function validateId(string $id): bool
    {
        $stmt = $this->pdo->prepare(
            'SELECT 1 FROM sessions
             WHERE id = ? AND last_activity >= ?'
        );

        $stmt->execute([$id, time() - 1800]);

        return (bool) $stmt->fetchColumn();
    }

    public function updateTimestamp(
        string $id,
        string $data
    ): bool {
        return $this->write($id, $data);
    }
}
