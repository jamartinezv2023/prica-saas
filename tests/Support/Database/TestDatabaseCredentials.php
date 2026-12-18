<?php

declare(strict_types=1);

namespace App\Tests\Support\Database;

final readonly class TestDatabaseCredentials
{
    /**
     * @var non-empty-string
     */
    private string $database;

    /**
     * @var non-empty-string
     */
    private string $username;

    /**
     * @var non-empty-string
     */
    private string $password;

    /**
     * @param non-empty-string $database
     * @param non-empty-string $username
     * @param non-empty-string $password
     */
    private function __construct(
        string $database,
        string $username,
        string $password
    ) {
        $this->database = $database;
        $this->username = $username;
        $this->password = $password;
    }

    public static function fromConnection(MariaDBConnection $connection): self
    {
        $database = $connection->database();
        $username = $connection->username();
        $password = $connection->password();
        if ($database === '' || $username === '' || $password === '') {
            throw new \InvalidArgumentException('Empty test credentials.');
        }

        return new self($database, $username, $password);
    }

    public static function generate(
        string $prefix = 'prica'
    ): self {
        $runId = TestRunId::generate(
            $prefix
        );

        $database = $runId->value();

        $username = mb_substr(
            sprintf(
                '%s_user',
                $database
            ),
            0,
            32
        );

        if ('' === $username) {
            throw new \RuntimeException(
                'No fue posible generar el usuario de la base de datos.'
            );
        }

        $password = bin2hex(
            random_bytes(20)
        );

        if ('' === $password) {
            throw new \RuntimeException(
                'No fue posible generar la contraseña de la base de datos.'
            );
        }

        /** @var non-empty-string $username */
        /** @var non-empty-string $password */
        return new self(
            $database,
            $username,
            $password
        );
    }

    /**
     * @return non-empty-string
     */
    public function database(): string
    {
        return $this->database;
    }

    /**
     * @return non-empty-string
     */
    public function username(): string
    {
        return $this->username;
    }

    /**
     * @return non-empty-string
     */
    public function password(): string
    {
        return $this->password;
    }
}
