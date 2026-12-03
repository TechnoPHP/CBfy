<?php
declare(strict_types=1);

namespace App\Command;

use Cake\Command\Command;
use Cake\Console\Arguments;
use Cake\Console\ConsoleIo;
use Cake\Console\ConsoleOptionParser;
use Cake\Database\Connection;
use Cake\Datasource\ConnectionManager;

/**
 * bin/cake tenant list: tenants in the local registry. Never shows credentials.
 */
class TenantListCommand extends Command
{
    /**
     * @return string
     */
    public static function defaultName(): string
    {
        return 'tenant list';
    }

    /**
     * @param \Cake\Console\ConsoleOptionParser $parser Parser.
     * @return \Cake\Console\ConsoleOptionParser
     */
    protected function buildOptionParser(ConsoleOptionParser $parser): ConsoleOptionParser
    {
        return $parser->setDescription('List tenants in the local registry (no credentials).');
    }

    /**
     * @param \Cake\Console\Arguments $args Args.
     * @param \Cake\Console\ConsoleIo $io IO.
     * @return int
     */
    public function execute(Arguments $args, ConsoleIo $io): int
    {
        $db = ConnectionManager::get('default');
        assert($db instanceof Connection);
        $rows = $db->execute(
            'SELECT t.uuid, t.display_name, t.status, t.db_name, t.registry_version,'
            . " GROUP_CONCAT(CONCAT(d.host, IF(d.is_primary = 1, '*', ''), IF(d.is_active = 1, '', ' (inactive)'))"
            . " ORDER BY d.is_primary DESC, d.host SEPARATOR ', ') AS hosts"
            . ' FROM tenants t LEFT JOIN tenant_domains d ON d.tenant_id = t.id'
            . ' GROUP BY t.id ORDER BY t.id',
        )->fetchAll('assoc');

        if ($rows === []) {
            $io->out('No tenants registered.');

            return static::CODE_SUCCESS;
        }
        $table = [['uuid', 'name', 'status', 'database', 'version', 'hosts (* = primary)']];
        foreach ($rows as $r) {
            $table[] = [
                (string)$r['uuid'],
                (string)$r['display_name'],
                (string)$r['status'],
                (string)$r['db_name'],
                (string)$r['registry_version'],
                (string)$r['hosts'],
            ];
        }
        $io->helper('Table')->output($table);

        return static::CODE_SUCCESS;
    }
}
