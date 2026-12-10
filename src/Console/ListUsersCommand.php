<?php

namespace EliteDevSquad\SidecarLaravel\Console;

use BackedEnum;
use EliteDevSquad\SidecarLaravel\UserDirectory;
use Illuminate\Console\Command;
use UnitEnum;

class ListUsersCommand extends Command
{
    protected $signature = 'sidecar:users
        {search? : Part of a name or email, or a user id}
        {--role= : Only users with this role}
        {--limit=20 : How many users to show (max 100)}';

    protected $description = 'List the users the sidecar can log in as, to pick one for sidecar:login-url';

    public function handle(UserDirectory $directory): int
    {
        $search = $this->argument('search');
        $role = $this->option('role');

        $result = $directory->page(
            search: is_string($search) ? $search : null,
            role: is_string($role) ? $role : null,
            perPage: (int) $this->option('limit'),
        );

        /** @var array<int, array{id: mixed, name: mixed, email: mixed, role: mixed}> $users */
        $users = $result['data'];

        $this->table(
            ['ID', 'Name', 'Email', 'Role'],
            array_map(fn (array $user) => array_map($this->cell(...), [$user['id'], $user['name'], $user['email'], $user['role']]), $users),
        );

        $this->line('Showing '.count($users).' of '.$result['meta']['total'].' users.');

        if (($roles = $directory->roles()) !== null) {
            $this->line('Roles: '.implode(', ', $roles));
        }

        return self::SUCCESS;
    }

    private function cell(mixed $value): mixed
    {
        return match (true) {
            $value instanceof BackedEnum => $value->value,
            $value instanceof UnitEnum => $value->name,
            is_scalar($value), $value === null => $value,
            default => json_encode($value),
        };
    }
}
