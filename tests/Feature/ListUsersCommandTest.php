<?php

use EliteDevSquad\SidecarLaravel\Sidecar;
use Tests\Fixtures\TinkerStatus;
use Tests\User;

use function Pest\Laravel\artisan;

beforeEach(function () {
    $this->previousMap = Sidecar::$userMap;
    $this->previousBuilder = Sidecar::$userBuilder;

    Sidecar::$userMap = ['id' => 'id', 'name' => 'name', 'email' => 'email', 'role' => 'role.name'];
    Sidecar::$userBuilder = User::with('role');
});

afterEach(function () {
    Sidecar::$userMap = $this->previousMap;
    Sidecar::$userBuilder = $this->previousBuilder;
});

it('lists users with their roles', function () {
    artisan('sidecar:users')
        ->expectsTable(['ID', 'Name', 'Email', 'Role'], [
            [1, 'Luan', 'luanfreitas10@protonmail.com', 'admin'],
            [2, 'John Doe', 'jonh_doe@gmail.com', 'user'],
        ])
        ->expectsOutput('Showing 2 of 2 users.')
        ->expectsOutput('Roles: admin, user')
        ->assertSuccessful();
});

it('filters by search and role and limits the list', function () {
    artisan('sidecar:users', ['search' => 'john'])
        ->expectsTable(['ID', 'Name', 'Email', 'Role'], [[2, 'John Doe', 'jonh_doe@gmail.com', 'user']])
        ->assertSuccessful();

    artisan('sidecar:users', ['--role' => 'admin'])
        ->expectsOutput('Showing 1 of 1 users.')
        ->assertSuccessful();

    artisan('sidecar:users', ['--limit' => 1])
        ->expectsOutput('Showing 1 of 2 users.')
        ->assertSuccessful();
});

it('prints enum and array values as text', function () {
    $model = new class() extends User
    {
        protected $table = 'users';

        public function getStatusAttribute(): TinkerStatus
        {
            return TinkerStatus::Active;
        }

        public function getTagsAttribute(): array
        {
            return ['a'];
        }
    };

    Sidecar::$userMap = ['id' => 'id', 'name' => 'tags', 'email' => 'email', 'role' => 'status'];
    Sidecar::$userBuilder = $model->newQuery();

    artisan('sidecar:users', ['--limit' => 1])
        ->expectsTable(['ID', 'Name', 'Email', 'Role'], [[1, '["a"]', 'luanfreitas10@protonmail.com', 'active']])
        ->assertSuccessful();
});
