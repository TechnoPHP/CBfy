<?php
declare(strict_types=1);

namespace App\Command;

use App\Tenancy\Registry\DatabaseTenantRegistry;
use App\Tenancy\TenancyFactory;
use App\Tenancy\TenantMigrator;
use App\Tenancy\TenantStatus;
use Cake\Command\Command;
use Cake\Console\Arguments;
use Cake\Console\ConsoleIo;
use Cake\Console\ConsoleOptionParser;
use Cake\Database\Connection;
use Cake\Datasource\ConnectionManager;
use Throwable;

/**
 * bin/cake tenant migrate --tenant <uuid> | --all
 *
 * Runs config/Migrations/Tenant against tenant databases, one at a time, with each tenant's
 * MIGRATION account (never the runtime account), through a temporary `tenant_migrator`
 * connection that is removed afterwards. Terminated tenants are skipped. A failure on one
 * tenant is reported and the others continue; the exit code is non-zero if any failed.
 */
class TenantMigrateCommand extends Command
{
    /**
     * @return string
     */
    public static function defaultName(): string
    {
        return 'tenant migrate';
    }

    /**
     * @param \Cake\Console\ConsoleOptionParser $parser Parser.
     * @return \Cake\Console\ConsoleOptionParser
     */
    protected function buildOptionParser(ConsoleOptionParser $parser): ConsoleOptionParser
    {
        return $parser
            ->setDescription('Run tenant migrations (config/Migrations/Tenant) with each tenant\'s migration account.')
            ->addOption('tenant', ['help' => 'Tenant uuid'])
            ->addOption('all', ['help' => 'All non-terminated tenants', 'boolean' => true]);
    }

    /**
     * @param \Cake\Console\Arguments $args Args.
     * @param \Cake\Console\ConsoleIo $io IO.
     * @return int
     */
    public function execute(Arguments $args, ConsoleIo $io): int
    {
        $uuid = $args->getOption('tenant');
        $all = (bool)$args->getOption('all');
        if (($uuid === null) === !$all) {
            $io->error('Use exactly one of --tenant <uuid> or --all.');

            return static::CODE_ERROR;
        }

        $registry = new DatabaseTenantRegistry();
        if ($all) {
            $core = ConnectionManager::get('default');
            assert($core instanceof Connection);
            $uuids = array_map(
                static fn(array $r): string => (string)$r['uuid'],
                $core->execute(
                    'SELECT uuid FROM tenants WHERE status <> :t ORDER BY id',
                    ['t' => TenantStatus::Terminated->value],
                )->fetchAll('assoc'),
            );
        } else {
            $uuids = [(string)$uuid];
        }

        $migrator = new TenantMigrator(TenancyFactory::cipher());
        $failed = 0;
        foreach ($uuids as $tenantUuid) {
            $record = $registry->findByUuid($tenantUuid);
            if ($record === null || $record->status === TenantStatus::Terminated) {
                $io->warning("{$tenantUuid}: not found or terminated; skipped.");
                $failed += $record === null ? 1 : 0;
                continue;
            }
            try {
                $migrator->migrate($record);
                $io->success("{$tenantUuid} ({$record->dbName}): migrated.");
            } catch (Throwable $e) {
                $failed++;
                $io->error("{$tenantUuid} ({$record->dbName}): migration failed: " . $e::class);
            }
        }

        return $failed === 0 ? static::CODE_SUCCESS : static::CODE_ERROR;
    }
}
