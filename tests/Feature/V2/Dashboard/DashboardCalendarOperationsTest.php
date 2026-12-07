<?php

use App\Kernel\Contracts\CalendarOperations;
use App\Kernel\Contracts\DashboardOperations;
use App\Models\User;
use App\Modules\Calendar\Services\CalendarOperationsService;
use App\Modules\Dashboard\Services\DashboardOperationsService;
use App\Modules\V2\Calendar\Http\Controllers\CalendarController;
use App\Modules\V2\Dashboard\Http\Controllers\DashboardController;
use Illuminate\Support\Facades\Route;

uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

it('binds the dashboard and calendar contracts to their services', function () {
    expect(app(DashboardOperations::class))->toBeInstanceOf(DashboardOperationsService::class)
        ->and(app(CalendarOperations::class))->toBeInstanceOf(CalendarOperationsService::class);
});

it('serves the dashboard and calendar from v2 controllers', function () {
    expect(Route::getRoutes()->getByName('dashboard')?->getControllerClass())->toBe(DashboardController::class)
        ->and(Route::getRoutes()->getByName('calendar.index')?->getControllerClass())->toBe(CalendarController::class);
});

it('renders the dashboard with calendar events deferred', function () {
    $user = User::factory()->create(['name' => 'Ash']);

    $this->actingAs($user)
        ->get('/dashboard')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Dashboard')
            ->where('userName', 'Ash')
            ->has('userStats')
            ->has('usersActiveLeagues', 0)
            ->has('usersPastLeagues', 0)
            ->has('openLeagues')
            ->missing('calendarEvents')
            ->loadDeferredProps(fn ($reload) => $reload->has('calendarEvents')));
});

it('evaluates only usersActiveLeagues when the dashboard reloads that prop', function () {
    $user = User::factory()->create();

    $dashboard = Mockery::mock(DashboardOperations::class);
    $dashboard->shouldReceive('activeLeagues')->once()->with($user->id)->andReturn([]);
    $dashboard->shouldNotReceive('userStats');
    $dashboard->shouldNotReceive('pastLeagues');
    $dashboard->shouldNotReceive('openLeagues');
    app()->instance(DashboardOperations::class, $dashboard);

    $this->actingAs($user)
        ->get('/dashboard', [
            'X-Inertia' => 'true',
            'X-Inertia-Version' => app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request()),
            'X-Inertia-Partial-Component' => 'Dashboard',
            'X-Inertia-Partial-Data' => 'usersActiveLeagues',
        ])
        ->assertOk()
        ->assertJsonPath('props.usersActiveLeagues', []);
});

it('renders the calendar page', function () {
    $this->actingAs(User::factory()->create())
        ->get('/calendar')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('calendar/CalendarIndex')
            ->has('draftDays', 0)
            ->has('matchWeekStarts', 0)
            ->has('scheduledMatches', 0));
});
