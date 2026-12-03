<?php
declare(strict_types=1);

namespace App\Command;

use App\Auth\Realm;
use App\Auth\Session\SessionStore;
use App\Tenancy\TenancyFactory;
use App\Tenancy\TenantScope;
use App\Tenancy\TenantStatus;
use Cake\Command\Command;
use Cake\Console\Arguments;
use Cake\Console\ConsoleIo;
use Cake\Console\ConsoleOptionParser;
use Cake\Database\Connection;
use Cake\Datasource\ConnectionManager;
use Throwable;

/**
 * bin/cake tenant sessions-gc --all | --tenant <uuid>
 *
 * Deletes expired staff and customer sessions (Phase 03, risk A2). Run from cron (e.g. hourly).
 * Only active stores are visited (other stores serve no requests, so their sessions are
 * unusable anyway and are removed when the store becomes active again).
 */
class TenantSessionsGcCommand extends Command
{
    /**
     * @return string
     */
    public static function defaultName(): string
    {
        return 'tenant sessions-gc';
    }

    /**
     * @param \Cake\Console\ConsoleOptionParser $parser Parser.
     * @return \Cake\Console\ConsoleOptionParser
     */
    protected function buildOptionParser(ConsoleOptionParser $parser): ConsoleOptionParser
    {
        return $parser
            ->setDescription('Delete expired staff and customer sessions.')
            ->addOption('tenant', ['help' => 'Tenant uuid'])
            ->addOption('all', ['help' => 'All active tenants', 'boolean' => true]);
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
        if ($all) {
            $core = ConnectionManager::get('default');
            assert($core instanceof Connection);
            $uuids = array_map(
                static fn(array $r): string => (string)$r['uuid'],
                $core->execute(
                    'SELECT uuid FROM tenants WHERE status = :s ORDER BY id',
                    ['s' => TenantStatus::Active->value],
                )->fetchAll('assoc'),
            );
        } else {
            $uuids = [(string)$uuid];
        }

        $scope = new TenantScope(TenancyFactory::registry(), TenancyFactory::cipher());
        $store = new SessionStore();
        $failed = 0;
        foreach ($uuids as $tenantUuid) {
            try {
                $removed = $scope->run($tenantUuid, fn() => $store->gc(Realm::Staff) + $store->gc(Realm::Customer));
                $io->out("{$tenantUuid}: {$removed} expired session(s) removed.");
            } catch (Throwable $e) {
                $failed++;
                $io->error("{$tenantUuid}: failed: " . $e::class);
            }
        }

        return $failed === 0 ? static::CODE_SUCCESS : static::CODE_ERROR;
    }
}
