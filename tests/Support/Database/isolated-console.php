<?php

declare(strict_types=1);

use App\Kernel;
use App\Tests\Support\Database\AllowedIntegrationCommand;
use App\Tests\Support\Database\EffectiveDatabaseGuard;
use App\Tests\Support\Database\IntegrationDatabaseGuard;
use App\Tests\Support\Database\IsolatedDatabaseLease;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Input\ArgvInput;

require dirname(__DIR__, 3) . '/vendor/autoload.php';

$arguments = array_slice($argv, 1);
if (!AllowedIntegrationCommand::console($arguments)) {
    IntegrationDatabaseGuard::rejectUnverifiedDestination();
}
IsolatedDatabaseLease::selected();
$kernel = new Kernel('test', false);
try {
    $kernel->boot();
    EffectiveDatabaseGuard::assertKernel($kernel);
    $application = new Application($kernel);
    $application->setAutoExit(false);
    $status = $application->run(new ArgvInput($argv));
} finally {
    $kernel->shutdown();
}
exit($status);
