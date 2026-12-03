<?php
declare(strict_types=1);

namespace App\Command;

use App\Tenancy\HostNormalizer;
use App\Tenancy\Registry\DatabaseTenantRegistry;
use App\Tenancy\TenancyFactory;
use App\Tenancy\TenantDatabaseNamer;
use App\Tenancy\TenantStatus;
use Cake\Command\Command;
use Cake\Console\Arguments;
use Cake\Console\ConsoleIo;
use Cake\Console\ConsoleOptionParser;
use Cake\Core\Configure;
use Cake\Database\Connection;
use Cake\Datasource\ConnectionManager;
use Cake\Utility\Text;
use Throwable;

/**
 * DEVELOPMENT/TEST ONLY: create a local store for a host.
 *
 *   bin/cake tenant provision-dev alpha.shopify.local --display-name "Alpha Store"
 *
 * Names the database with the tnt_<websitename> rule, creates it and its two accounts
 * (provisioner account from TENANT_PROVISIONER_*), then registers the tenant in the local
 * registry through the same writer the signed push API uses. Prints no passwords.
 */
class TenantProvisionDevCommand extends Command
{
    /**
     * @return string
     */
    public static function defaultName(): string
    {
        return 'tenant provision-dev';
    }

    /**
     * @param \Cake\Console\ConsoleOptionParser $parser Parser.
     * @return \Cake\Console\ConsoleOptionParser
     */
    protected function buildOptionParser(ConsoleOptionParser $parser): ConsoleOptionParser
    {
        return $parser
            ->setDescription('DEV/TEST ONLY: create a tenant database + accounts for a host and register it.')
            ->addArgument('host', ['help' => 'Store host, e.g. alpha.shopify.local', 'required' => true])
            ->addOption('display-name', ['help' => 'Store name shown in the UI'])
            ->addOption('status', [
                'help' => 'Initial status',
                'default' => TenantStatus::Active->value,
                'choices' => TenantStatus::values(),
            ]);
    }

    /**
     * @param \Cake\Console\Arguments $args Args.
     * @param \Cake\Console\ConsoleIo $io IO.
     * @return int
     */
    public function execute(Arguments $args, ConsoleIo $io): int
    {
        $host = HostNormalizer::normalize((string)$args->getArgument('host'));
        if ($host === null) {
            $io->error('Not a valid hostname.');

            return static::CODE_ERROR;
        }
        if (in_array($host, TenancyFactory::platformHosts(), true)) {
            $io->error('That is a platform host; it cannot be a store.');

            return static::CODE_ERROR;
        }

        try {
            if ((new DatabaseTenantRegistry())->findByHost($host) !== null) {
                $io->error("{$host} is already registered to a store.");

                return static::CODE_ERROR;
            }

            $provisioner = TenancyFactory::devProvisioner();
            $core = ConnectionManager::get('default');
            assert($core instanceof Connection);
            $isTaken = static function (string $name) use ($core, $provisioner): bool {
                $inRegistry = $core->execute('SELECT 1 FROM tenants WHERE db_name = :n', ['n' => $name])->fetch();

                return $inRegistry !== false || $provisioner->databaseExists($name);
            };

            $dbName = TenancyFactory::namer()->databaseName($host, $isTaken);
            $users = TenantDatabaseNamer::userNames($dbName);
            $passwords = $provisioner->provision($dbName, $users['app'], $users['migrator']);

            $platformBase = HostNormalizer::normalize((string)Configure::read('Tenancy.platformBaseDomain'));
            $type = $platformBase !== null && str_ends_with($host, '.' . $platformBase)
                ? 'platform_subdomain'
                : 'custom';

            $uuid = Text::uuid();
            TenancyFactory::writer()->apply($uuid, [
                'registry_version' => 1,
                'display_name' => $args->getOption('display-name') ?? $host,
                'status' => (string)$args->getOption('status'),
                'database' => [
                    'name' => $dbName,
                    'host' => (string)env('DB_HOST', '127.0.0.1'),
                    'port' => (int)env('DB_PORT', '3306'),
                    'app_user' => $users['app'],
                    'app_password' => $passwords['app_password'],
                    'migrator_user' => $users['migrator'],
                    'migrator_password' => $passwords['migrator_password'],
                ],
                'domains' => [['host' => $host, 'type' => $type, 'primary' => true, 'active' => true]],
            ]);
        } catch (Throwable $e) {
            $io->error('Provisioning failed: ' . $e->getMessage());

            return static::CODE_ERROR;
        }

        $io->success("Store created for {$host}");
        $io->out("  uuid:      {$uuid}");
        $io->out("  database:  {$dbName}");
        $io->out("  accounts:  {$users['app']} (DML), {$users['migrator']} (DDL); passwords stored encrypted");

        return static::CODE_SUCCESS;
    }
}
