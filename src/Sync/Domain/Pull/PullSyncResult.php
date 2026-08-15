<?php

declare(strict_types=1);

namespace App\Sync\Domain\Pull;

final readonly class PullSyncResult implements \JsonSerializable
{
    /**
     * @param list<ServerChange> $changes
     */
    public function __construct(
        private ServerCursor $requestedCursor,
        array $changes
    ) {
        if (!array_is_list($changes)) {
            throw new \InvalidArgumentException(
                'Los cambios pull deben formar una lista.'
            );
        }

        $previousPosition = $requestedCursor->position();

        foreach ($changes as $change) {
            if (
                !$change->tenantId()->equals(
                    $requestedCursor->tenantId()
                )
            ) {
                throw new \InvalidArgumentException(
                    'Todos los cambios deben pertenecer '
                    . 'al tenant del cursor.'
                );
            }

            if ($change->position() <= $previousPosition) {
                throw new \InvalidArgumentException(
                    'Los cambios pull deben estar '
                    . 'estrictamente ordenados por posición.'
                );
            }

            $previousPosition = $change->position();
        }

        $this->changes = $changes;
    }

    /**
     * @var list<ServerChange>
     */
    private array $changes;

    /**
     * @return list<ServerChange>
     */
    public function changes(): array
    {
        return $this->changes;
    }

    public function changeCount(): int
    {
        return count(
            $this->changes
        );
    }

    public function nextCursor(): ServerCursor
    {
        if ([] === $this->changes) {
            return $this->requestedCursor;
        }

        $last = $this->changes[
            array_key_last(
                $this->changes
            )
        ];

        return new ServerCursor(
            $this->requestedCursor->tenantId(),
            $last->position()
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function jsonSerialize(): array
    {
        return [
            'changes' => array_map(
                static fn(ServerChange $change): array =>
                    $change->jsonSerialize(),
                $this->changes
            ),
            'nextCursor' => $this
                ->nextCursor()
                ->jsonSerialize(),
        ];
    }
}
