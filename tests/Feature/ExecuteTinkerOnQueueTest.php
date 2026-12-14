<?php

use EliteDevSquad\SidecarLaravel\{FakeClock, TinkerRunner};
use EliteDevSquad\SidecarLaravel\Jobs\SideCarExecuteTinkerJob;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\{Bus, Cache, Log, Queue};

use function Pest\Laravel\{postJson, withoutMiddleware};

describe('Sidecar Tinker Execution', function () {
    beforeEach(function () {
        Bus::fake();
        Queue::fake();
        withoutMiddleware();
    });

    it('dispatches the job when hitting the tinker execution route', function () {
        $payload = ['code' => 'echo "hello";'];

        postJson('/__devsquad-sidecar/execute-tinker-on-queue', $payload)
            ->assertOk()
            ->assertJson(function ($json) {
                $json->where('output', fn ($value) => str_starts_with($value, 'Batch ID: '));
            });
    });

    it('executes tinker code and logs the output', function () {
        $code = '1 + 1';

        app()->instance(TinkerRunner::class, Mockery::mock(TinkerRunner::class)
            ->shouldReceive('execute')
            ->once()
            ->with($code)
            ->andReturn('2')
            ->getMock());

        Log::shouldReceive('error')->zeroOrMoreTimes()->andReturnNull();

        Log::shouldReceive('info')
            ->zeroOrMoreTimes()
            ->with('Sidecar Tinker executed', Mockery::on(fn ($context) => is_array($context)
                && ($context['code'] ?? null) === '1 + 1'
                && ($context['output'] ?? null) === '2'
                && array_key_exists('batchId', $context)
            ))
            ->andReturnNull();

        (new SideCarExecuteTinkerJob($code))->handle();
    });

    it('reports exceptions when tinker execution fails', function () {
        $code = '1 + 1';
        $exception = new RuntimeException('tinker failed');

        app()->instance(TinkerRunner::class, Mockery::mock(TinkerRunner::class)
            ->shouldReceive('execute')
            ->once()
            ->with($code)
            ->andThrow($exception)
            ->getMock());

        $handler = Mockery::mock(ExceptionHandler::class);
        $handler->shouldReceive('report')->once()->with($exception);
        $handler->shouldReceive('render')->andReturnNull();
        app()->instance(ExceptionHandler::class, $handler);

        Log::shouldReceive('error')->never();

        (new SideCarExecuteTinkerJob($code))->handle();
    });

    it('runs with the fake clock the panel set last, not the one the worker started with', function () {
        app()->instance(TinkerRunner::class, Mockery::mock(TinkerRunner::class, ['execute' => '']));
        Log::shouldReceive('info')->zeroOrMoreTimes()->andReturnNull();

        Carbon::setTestNow(now()->addYears(5));
        Cache::forever(FakeClock::KEY, 86400);

        (new SideCarExecuteTinkerJob('now()'))->handle();
        expect(now()->timestamp)->toEqualWithDelta(time() + 86400, 2);

        Cache::forget(FakeClock::KEY);

        (new SideCarExecuteTinkerJob('now()'))->handle();
        expect(Carbon::hasTestNow())->toBeFalse();
    });

    it('runs tinker when the home directory is not writable', function () {
        $server = $_SERVER;
        $_SERVER['HOME'] = '/dev/null/home';
        unset($_SERVER['XDG_CONFIG_HOME'], $_SERVER['XDG_DATA_HOME'], $_SERVER['XDG_RUNTIME_DIR']);

        Log::shouldReceive('info')
            ->once()
            ->with('Sidecar Tinker executed', Mockery::on(fn ($context) => $context['output'] === '$id = 1;'))
            ->andReturnNull();

        try {
            (new SideCarExecuteTinkerJob('$id = 1;'))->handle();
        } finally {
            $_SERVER = $server;
        }
    });

    it('takes its timeout from the config', function () {
        config()->set('devsquad-sidecar.tinker_timeout', 15);

        expect((new SideCarExecuteTinkerJob('1 + 1'))->timeout)->toBe(15);
    });

    it('dispatches job directly when batch disabled', function () {
        config()->set('devsquad-sidecar.tinker_use_batch', false);

        $payload = ['code' => 'echo "hello";'];

        postJson('/__devsquad-sidecar/execute-tinker-on-queue', $payload)
            ->assertOk()
            ->assertExactJson(['output' => 'Job dispatched']);
    });
});
