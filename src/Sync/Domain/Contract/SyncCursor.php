<?php

declare(strict_types=1);

namespace App\Sync\Domain\Contract;

use Symfony\Component\Uid\Uuid;

final readonly class SyncCursor implements \JsonSerializable
{
    /**
     * @var non-empty-string
     */
    private string $token;

    /**
     * @param non-empty-string $token
     */
    public function __construct(
        private Uuid $tenantId,
        private Uuid $deviceId,
        string $token,
        private \DateTimeImmutable $issuedAt
    ) {
        $token = trim(
            $token
        );

        if ('' === $token) {
            throw new \InvalidArgumentException(
                'El token del cursor no puede estar vacío.'
            );
        }

        if (mb_strlen($token) > 512) {
            throw new \InvalidArgumentException(
                'El token del cursor excede 512 caracteres.'
            );
        }

        $this->token = $token;
    }

    public static function initial(
        Uuid $tenantId,
        Uuid $deviceId
    ): self {
        return new self(
            $tenantId,
            $deviceId,
            'START',
            new \DateTimeImmutable()
        );
    }

    public function tenantId(): Uuid
    {
        return $this->tenantId;
    }

    public function deviceId(): Uuid
    {
        return $this->deviceId;
    }

    /**
     * @return non-empty-string
     */
    public function token(): string
    {
        return $this->token;
    }

    public function issuedAt(): \DateTimeImmutable
    {
        return $this->issuedAt;
    }

    public function isInitial(): bool
    {
        return 'START' === $this->token;
    }

    /**
     * @return array<string, string>
     */
    public function jsonSerialize(): array
    {
        return [
            'tenantId' => $this->tenantId->toRfc4122(),
            'deviceId' => $this->deviceId->toRfc4122(),
            'token' => $this->token,
            'issuedAt' => $this->issuedAt
                ->setTimezone(
                    new \DateTimeZone('UTC')
                )
                ->format('Y-m-d\TH:i:s.u\Z'),
        ];
    }
}
