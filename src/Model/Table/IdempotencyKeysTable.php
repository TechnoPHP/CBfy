<?php
declare(strict_types=1);

namespace App\Model\Table;

use Cake\ORM\Table;

/**
 * Core DB table `idempotency_keys` (platform idempotency records and signed-request nonces).
 *
 * Reads/writes for this table go through App\Middleware\RequestSignatureMiddleware; this class exists so the
 * ORM (and test fixtures) can describe the table without fallback Table classes.
 */
class IdempotencyKeysTable extends Table
{
    /**
     * @param array<string, mixed> $config Config.
     * @return void
     */
    public function initialize(array $config): void
    {
        parent::initialize($config);
        $this->setTable('idempotency_keys');
        $this->setPrimaryKey('id');
        $this->addBehavior('Timestamp');
    }
}
