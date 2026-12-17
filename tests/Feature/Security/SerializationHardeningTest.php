<?php

declare(strict_types=1);

use App\Models\Party;
use App\Models\Project;
use App\Models\Task;
use App\Models\TimeEntry;
use App\Models\User;
use App\Models\WorkOrder;
use Illuminate\Session\Store;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\ViewErrorBag;

/*
 * Laravel 13 lets an app refuse to unserialize PHP objects from the session
 * and the cache, so a leaked APP_KEY cannot be turned into a gadget chain.
 * Neither setting raises an error when something the app relies on stops
 * round-tripping; the value just comes back broken. These tests cover the
 * paths that do round-trip.
 */

test('sessions are stored as json and cached values may not contain php objects', function () {
    expect(config('session.serialization'))->toBe('json');
    expect(config('cache.serializable_classes'))->toBeFalse();
});

test('validation errors survive a redirect through a json-serialized session', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->from(route('profile.edit'))
        ->patch(route('profile.update'), [
            'name' => 'Test User',
            'email' => 'not-an-email',
        ])
        ->assertRedirect(route('profile.edit'));

    $writtenSession = app('session.store');
    $storedPayload = $writtenSession->getHandler()->read($writtenSession->getId());

    expect(json_decode($storedPayload, true))->toBeArray();

    $nextRequestSession = new Store(
        config('session.cookie'),
        $writtenSession->getHandler(),
        $writtenSession->getId(),
        config('session.serialization'),
    );
    $nextRequestSession->start();

    expect($nextRequestSession->get('errors'))->toBeInstanceOf(ViewErrorBag::class)
        ->and($nextRequestSession->get('errors')->first('email'))
        ->toBe('The email field must be a valid email address.');
});

test('the active timer is read back from the database cache store without allowing any classes', function () {
    config(['cache.default' => 'database']);

    $user = User::factory()->create();
    $team = $user->createTeam(['name' => 'Test Team']);
    $user->forceFill(['current_team_id' => $team->id])->save();

    $project = Project::factory()->create([
        'team_id' => $team->id,
        'party_id' => Party::factory()->create(['team_id' => $team->id])->id,
        'owner_id' => $user->id,
        'name' => 'Test Project',
    ]);
    $workOrder = WorkOrder::factory()->create([
        'team_id' => $team->id,
        'project_id' => $project->id,
        'created_by_id' => $user->id,
    ]);
    $task = Task::factory()->create([
        'team_id' => $team->id,
        'work_order_id' => $workOrder->id,
        'project_id' => $project->id,
        'title' => 'Test Task Title',
    ]);
    $runningEntry = TimeEntry::factory()->running()->create([
        'team_id' => $team->id,
        'user_id' => $user->id,
        'task_id' => $task->id,
    ]);

    $this->actingAs($user)->get(route('profile.edit'))->assertOk();

    $cached = Cache::store('database')->get("active_timer_user_{$user->id}");

    expect($cached)->toBeArray()
        ->and($cached['id'])->toBe($runningEntry->id)
        ->and($cached['taskTitle'])->toBe('Test Task Title')
        ->and($cached['projectName'])->toBe('Test Project')
        ->and($cached['startedAt'])->toBeString();

    $this->actingAs($user)
        ->get(route('profile.edit'))
        ->assertInertia(fn ($page) => $page
            ->where('activeTimer.id', $runningEntry->id)
            ->where('activeTimer.projectName', 'Test Project')
        );
});
