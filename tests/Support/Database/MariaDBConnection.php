<?php

declare(strict_types=1);

namespace App\Tests\Support\Database;

final readonly class MariaDBConnection
{
    public function __construct(
        private string $host,
        private int $port,
        private string $database,
        private string $username,
        private string $password
    ) {
        if ('' === trim($this->host)) {
            throw new \InvalidArgumentException(
                'El host de MariaDB no puede estar vacío.'
            );
        }

        if ($this->port < 1 || $this->port > 65535) {
            throw new \InvalidArgumentException(
                'El puerto de MariaDB no es válido.'
            );
        }

        if ('' === trim($this->database)) {
            throw new \InvalidArgumentException(
                'El nombre de la base de datos no puede estar vacío.'
            );
        }

        if ('' === trim($this->username)) {
            throw new \InvalidArgumentException(
                'El usuario de MariaDB no puede estar vacío.'
            );
        }
    }

    public function databaseUrl(): string
    {
        return sprintf(
            'mysql://%s:%s@%s:%d/%s'
            . '?serverVersion=mariadb-10.11.0'
            . '&charset=utf8mb4',
            rawurlencode($this->username),
            rawurlencode($this->password),
            $this->host,
            $this->port,
            rawurlencode($this->database)
        );
    }

    public function pdoDsn(): string
    {
        return sprintf(
            'mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4',
            $this->host,
            $this->port,
            $this->database
        );
    }

    public function host(): string
    {
        return $this->host;
    }

    public function port(): int
    {
        return $this->port;
    }

    public function database(): string
    {
        return $this->database;
    }

    public function username(): string
    {
        return $this->username;
    }

    public function password(): string
    {
        return $this->password;
    }
}
