<?php
declare(strict_types=1);

use Migrations\BaseMigration;

/**
 * Tenant DB (Phase 06, P6-D8): storefront URL redirects.
 *
 * Created automatically when a published page changes its slug or is archived with "redirect",
 * and manually in Pages → Redirects. from_path is unique; loops and chains are refused in code.
 */
class CreateRedirects extends BaseMigration
{
    public bool $autoId = false;

    /**
     * Change.
     *
     * @return void
     */
    public function change(): void
    {
        $this->table('redirects', [
            'id' => false,
            'primary_key' => ['id'],
            'collation' => 'utf8mb4_0900_ai_ci',
            'comment' => 'Storefront URL redirects',
        ])
            ->addColumn('id', 'integer', ['identity' => true, 'signed' => false, 'null' => false])
            ->addColumn('from_path', 'string', ['limit' => 255, 'null' => false])
            ->addColumn('to_path', 'string', ['limit' => 255, 'null' => false])
            ->addColumn('status_code', 'smallinteger', ['signed' => false, 'null' => false, 'default' => 301])
            ->addColumn('source', 'string', ['limit' => 10, 'null' => false, 'comment' => 'auto|manual'])
            ->addColumn('page_id', 'integer', ['signed' => false, 'null' => true])
            ->addColumn('created_by', 'integer', ['signed' => false, 'null' => true])
            ->addColumn('created', 'datetime', ['null' => false])
            ->addColumn('modified', 'datetime', ['null' => false])
            ->addIndex(['from_path'], ['unique' => true, 'name' => 'uq_redirects_from'])
            ->addIndex(['page_id'], ['name' => 'ix_redirects_page'])
            ->create();
    }
}
