<?php

declare(strict_types=1);

use Symfony\Component\Dotenv\Dotenv;

require dirname(__DIR__) . '/vendor/autoload.php';

$envFile = dirname(__DIR__) . '/.env';

// CI provides APP_ENV through phpunit.xml.dist; do not require a local .env.
if (is_file($envFile)) {
    (new Dotenv())->bootEnv($envFile);
} elseif (($_SERVER['APP_ENV'] ?? $_ENV['APP_ENV'] ?? getenv('APP_ENV')) !== 'test') {
    throw new RuntimeException('Missing .env outside the test environment.');
}

if (
    isset($_SERVER['APP_DEBUG'])
    && filter_var(
        $_SERVER['APP_DEBUG'],
        FILTER_VALIDATE_BOOL
    )
) {
    umask(0o000);
}
