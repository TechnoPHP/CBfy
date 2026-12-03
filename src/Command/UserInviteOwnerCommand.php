<?php
declare(strict_types=1);

namespace App\Command;

use App\Auth\AuditLogger;
use App\Auth\AuthNotifier;
use App\Auth\Session\SessionStore;
use App\Auth\TokenService;
use App\Service\Auth\StaffAccountService;
use App\Tenancy\TenancyFactory;
use App\Tenancy\TenantScope;
use Cake\Command\Command;
use Cake\Console\Arguments;
use Cake\Console\ConsoleIo;
use Cake\Console\ConsoleOptionParser;
use Throwable;

/**
 * bin/cake user invite-owner --tenant <uuid> --email <email> --name "<name>"
 *
 * Creates the store's first Super Admin (Owner) as an invited account and emails the
 * set-password link (Phase 03, decision P3-D2; for stores set up before Phase 03, or when the
 * setup call's owner invitation failed). Does nothing if the store already has a Super Admin.
 * Works for stores that are still provisioning.
 */
class UserInviteOwnerCommand extends Command
{
    /**
     * @return string
     */
    public static function defaultName(): string
    {
        return 'user invite-owner';
    }

    /**
     * @param \Cake\Console\ConsoleOptionParser $parser Parser.
     * @return \Cake\Console\ConsoleOptionParser
     */
    protected function buildOptionParser(ConsoleOptionParser $parser): ConsoleOptionParser
    {
        return $parser
            ->setDescription('Invite the first Super Admin (Owner) of a store.')
            ->addOption('tenant', ['help' => 'Tenant uuid', 'required' => true])
            ->addOption('email', ['help' => 'Owner email', 'required' => true])
            ->addOption('name', ['help' => 'Owner name', 'required' => true]);
    }

    /**
     * @param \Cake\Console\Arguments $args Args.
     * @param \Cake\Console\ConsoleIo $io IO.
     * @return int
     */
    public function execute(Arguments $args, ConsoleIo $io): int
    {
        $scope = new TenantScope(TenancyFactory::registry(), TenancyFactory::cipher());
        $staff = new StaffAccountService(new TokenService(), new SessionStore(), new AuditLogger(), new AuthNotifier());
        try {
            $owner = $scope->runForProvisioning(
                (string)$args->getOption('tenant'),
                fn() => $staff->inviteOwner($args->getOption('email'), $args->getOption('name')),
            );
        } catch (Throwable $e) {
            $io->error('Owner not invited: ' . $e->getMessage());

            return static::CODE_ERROR;
        }
        if ($owner === null) {
            $io->warning('The store already has a Super Admin; nothing was done.');

            return static::CODE_SUCCESS;
        }
        $io->success("Invited {$owner['email']} as Super Admin (Owner). The set-password email has been sent.");

        return static::CODE_SUCCESS;
    }
}
