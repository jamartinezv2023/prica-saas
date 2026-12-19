<?php

declare(strict_types=1);

use App\Identity\Infrastructure\Persistence\Doctrine\Entity\ApiAccessToken;
use App\Identity\Infrastructure\Persistence\Doctrine\Entity\User;
use App\Identity\Infrastructure\Persistence\Doctrine\Repository\DoctrineApiAccessTokenRepository;
use App\Kernel;
use App\Tenant\Infrastructure\Persistence\Doctrine\Entity\Tenant;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Container\ContainerInterface;
use Symfony\Component\Uid\Uuid;

require dirname(__DIR__, 4) . '/vendor/autoload.php';

/**
 * @param bool   $condition
 * @param string $message
 */
function requireCondition(
    bool $condition,
    string $message
): void {
    if (!$condition) {
        throw new RuntimeException(
            $message
        );
    }
}

$kernel = null;

try {
    $kernel = new Kernel(
        'test',
        false
    );

    \App\Tests\Support\Database\IsolatedDatabaseLease::selected();
    $kernel->boot();
    \App\Tests\Support\Database\EffectiveDatabaseGuard::assertKernel($kernel);

    $container = $kernel->getContainer();

    if ($container->has('test.service_container')) {
        $testContainer = $container->get(
            'test.service_container'
        );

        if ($testContainer instanceof ContainerInterface) {
            $container = $testContainer;
        }
    }

    $entityManager = null;

    foreach (
        [
            'doctrine.orm.entity_manager',
            'doctrine.orm.default_entity_manager',
        ] as $serviceId
    ) {
        if (!$container->has($serviceId)) {
            continue;
        }

        $candidate = $container->get(
            $serviceId
        );

        if ($candidate instanceof EntityManagerInterface) {
            $entityManager = $candidate;

            break;
        }
    }

    if (!$entityManager instanceof EntityManagerInterface) {
        throw new RuntimeException(
            'No fue posible obtener el EntityManager de Doctrine.'
        );
    }

    /*
     * =========================================================
     * ARRANGE
     * =========================================================
     */

    $tenant = new Tenant(
        'api-token-' . Uuid::v7()->toRfc4122(),
        'Tenant API Access Token'
    );

    $user = new User(
        $tenant,
        'api-token-' . Uuid::v7()->toRfc4122()
            . '@example.test',
        str_repeat('a', 60)
    );

    $plainToken =
        'prica_opaque_'
        . Uuid::v7()->toRfc4122()
        . '_'
        . bin2hex(
            random_bytes(24)
        );

    $tokenHash = ApiAccessToken::hash(
        $plainToken
    );

    $createdAt = new DateTimeImmutable(
        '2026-08-18T03:00:00-05:00'
    );

    $expiresAt = $createdAt->modify(
        '+30 days'
    );

    $accessToken = new ApiAccessToken(
        $user,
        $tokenHash,
        $createdAt,
        $expiresAt
    );

    /*
     * User depende físicamente de Tenant.
     *
     * Persistimos ambos antes de delegar el token al repository.
     */
    $entityManager->persist(
        $tenant
    );

    $entityManager->persist(
        $user
    );

    $entityManager->flush();

    $repository = new DoctrineApiAccessTokenRepository(
        $entityManager
    );

    /*
     * =========================================================
     * PERSISTENCE THROUGH REPOSITORY
     * =========================================================
     */

    $repository->save(
        $accessToken
    );

    $tokenId = $accessToken->id();
    $userId = $user->id();

    /*
     * clear() elimina la posibilidad de obtener el mismo objeto
     * desde el Unit of Work.
     *
     * La siguiente lectura debe reconstruirse desde MariaDB.
     */
    $entityManager->clear();

    /*
     * =========================================================
     * REPOSITORY ROUND-TRIP
     * =========================================================
     */

    $reloaded = $repository->findByHash(
        $tokenHash
    );

    if (!$reloaded instanceof ApiAccessToken) {
        throw new RuntimeException(
            'El repository no recuperó el token persistido.'
        );
    }

    $repositoryRoundTrip =
        $reloaded
            ->id()
            ->equals($tokenId)
        && $reloaded->tokenHash() === $tokenHash;

    requireCondition(
        $repositoryRoundTrip,
        'El token recuperado no coincide con el persistido.'
    );

    /*
     * =========================================================
     * USER RELATION
     * =========================================================
     */

    $userRelationPreserved =
        $reloaded
            ->user()
            ->id()
            ->equals($userId)
        && $reloaded
            ->user()
            ->tenant()
            ->id()
            ->equals($tenant->id());

    requireCondition(
        $userRelationPreserved,
        'ApiAccessToken perdió la relación User/Tenant.'
    );

    /*
     * =========================================================
     * UNKNOWN HASH
     * =========================================================
     */

    $unknownHash = hash(
        'sha256',
        'token-that-does-not-exist'
    );

    $unknownHashRejected =
        null === $repository->findByHash(
            $unknownHash
        );

    requireCondition(
        $unknownHashRejected,
        'El repository devolvió un token para un hash inexistente.'
    );

    /*
     * =========================================================
     * PHYSICAL DATABASE SECURITY VERIFICATION
     * =========================================================
     *
     * Esta consulta evita depender del estado del Unit of Work.
     */

    $physicalRow = $entityManager
        ->getConnection()
        ->fetchAssociative(
            <<<'SQL'
                    SELECT
                        token_hash,
                        user_id
                    FROM api_access_tokens
                    WHERE id = :id
                SQL,
            [
                'id' => $tokenId->toBinary(),
            ]
        );

    requireCondition(
        false !== $physicalRow,
        'MariaDB no contiene físicamente el token esperado.'
    );

    $physicalHash =
        $physicalRow['token_hash'] ?? null;

    requireCondition(
        is_string($physicalHash),
        'token_hash físico no es una cadena.'
    );

    $hashPersisted =
        hash_equals(
            $tokenHash,
            $physicalHash
        );

    requireCondition(
        $hashPersisted,
        'MariaDB no contiene el SHA-256 esperado.'
    );

    /*
     * Propiedad de seguridad principal:
     *
     * el bearer token original no puede aparecer en ninguna
     * columna textual de api_access_tokens.
     */
    $plainTokenOccurrences = $entityManager
        ->getConnection()
        ->fetchOne(
            <<<'SQL'
                    SELECT COUNT(*)
                    FROM api_access_tokens
                    WHERE token_hash = :plain_token
                SQL,
            [
                'plain_token' => $plainToken,
            ]
        );

    $plainTokenAbsent =
        0 === (int) $plainTokenOccurrences;

    requireCondition(
        $plainTokenAbsent,
        'El bearer token original fue encontrado en persistencia.'
    );

    $physicalUserId =
        $physicalRow['user_id'] ?? null;

    requireCondition(
        is_string($physicalUserId),
        'user_id físico no fue recuperado.'
    );

    $physicalUserMatches =
        hash_equals(
            $userId->toBinary(),
            $physicalUserId
        );

    requireCondition(
        $physicalUserMatches,
        'La FK física user_id no corresponde al usuario esperado.'
    );

    /*
     * =========================================================
     * MACHINE-READABLE RESULT
     * =========================================================
     */

    $result = [
        'repositoryRoundTrip' => $repositoryRoundTrip,
        'unknownHashRejected' => $unknownHashRejected,
        'userRelationPreserved' => $userRelationPreserved,
        'hashPersisted' => $hashPersisted,
        'plainTokenAbsent' => $plainTokenAbsent,
        'physicalUserMatches' => $physicalUserMatches,
        'hashLength' => strlen($physicalHash),
        'tokenId' => $tokenId->toRfc4122(),
        'userId' => $userId->toRfc4122(),
    ];

    echo json_encode(
        $result,
        JSON_THROW_ON_ERROR
        | JSON_UNESCAPED_SLASHES
        | JSON_UNESCAPED_UNICODE
    ),
    PHP_EOL;

    exit(0);
} catch (Throwable $throwable) {
    fwrite(
        STDERR,
        sprintf(
            "%s: %s%s%s:%d%s",
            $throwable::class,
            $throwable->getMessage(),
            PHP_EOL,
            $throwable->getFile(),
            $throwable->getLine(),
            PHP_EOL
        )
    );

    exit(1);
} finally {
    if ($kernel instanceof Kernel) {
        $kernel->shutdown();
    }
}
