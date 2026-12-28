<?php

namespace App\Console\Commands;

use App\Services\Staff\StaffProvisioner;
use Illuminate\Console\Command;

class ProvisionStaff extends Command
{
    protected $signature = 'staff:provision';

    protected $description = 'Create (or repair) the predefined test logins: an owner per restaurant, couriers and an admin.';

    public function handle(StaffProvisioner $provisioner): int
    {
        if (app()->isProduction()) {
            $this->error('Refusing to create shared-password test accounts in production.');

            return self::FAILURE;
        }

        $rows = $provisioner->run();

        $this->table(['Login page', 'Name', 'Email', 'Works at'], array_map(fn ($r) => [
            ['admin' => '#/admin/login', 'owner' => '#/restaurant/login', 'delivery' => '#/delivery/login'][$r['role']],
            $r['name'], $r['email'], $r['works_at'],
        ], $rows));
        $this->info('Password for every account above: '.StaffProvisioner::PASSWORD);

        return self::SUCCESS;
    }
}
