<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Support\DevTools\DevTools;
use App\Support\DevTools\TestUserProvisioner;
use Illuminate\Console\Command;

class CreateDevTestUsersCommand extends Command
{
    /**
     * @var string
     */
    protected $signature = 'dev:test-users {count=8 : How many test coaches to create (1-32)}';

    /**
     * @var string
     */
    protected $description = 'Create Dev test coaches you can sign in as from /dev (refuses to run unless dev tools are enabled outside production)';

    public function handle(TestUserProvisioner $provisioner): int
    {
        if (! DevTools::enabled()) {
            $this->error('Dev tools are disabled here. They need DEV_TOOLS_ENABLED=true and a non-production APP_ENV.');

            return self::FAILURE;
        }

        $users = $provisioner->createUsers((int) $this->argument('count'));

        $this->table(['ID', 'Name', 'Email'], $users->map(fn (User $user): array => [$user->id, $user->name, $user->email])->all());
        $this->info('Sign in as any of them from '.route('dev-tools.index'));

        return self::SUCCESS;
    }
}
