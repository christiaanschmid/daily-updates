<?php

use App\Livewire\Feedback\Form;
use App\Models\CloudLink;
use App\Models\DesktopConnection;
use App\Models\Feedback;
use App\Models\User;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;

test('the feedback dialog is on every app page', function () {
    $this->actingAs(User::factory()->create());

    $this->get(route('dashboard'))
        ->assertOk()
        ->assertSeeLivewire(Form::class)
        ->assertSee('data-test="feedback-menu-item"', escape: false);
});

test('feedback from the web is saved with the account', function () {
    $user = User::factory()->create();
    $this->actingAs($user);

    Livewire::test(Form::class)
        ->set('page', 'updates/2026-12-02')
        ->set('kind', 'problem')
        ->set('message', 'The date picker is hard to use on my phone.')
        ->call('send')
        ->assertHasNoErrors()
        ->assertSet('message', '');

    $feedback = Feedback::sole();
    expect($feedback->user_id)->toBe($user->id)
        ->and($feedback->kind)->toBe('problem')
        ->and($feedback->source)->toBe('web')
        ->and($feedback->page)->toBe('/updates/2026-12-02')
        ->and($feedback->reply_to)->toBeNull();
});

test('feedback needs a message and a known kind', function () {
    $this->actingAs(User::factory()->create());

    Livewire::test(Form::class)
        ->set('kind', 'complaint')
        ->set('message', '')
        ->call('send')
        ->assertHasErrors(['kind', 'message']);

    expect(Feedback::count())->toBe(0);
});

test('the Mac app sends feedback to the cloud with its sync token', function () {
    config(['nativephp-internal.running' => true, 'nativephp.version' => '1.4.0']);
    Http::fake(['*' => Http::response(['received' => true], 201)]);

    CloudLink::query()->forceCreate(['url' => 'https://cloud.example.test', 'token' => 'sync-token', 'cursor' => 0]);

    Livewire::test(Form::class)
        ->set('kind', 'idea')
        ->set('message', 'A weekly summary would be great.')
        ->set('reply_to', 'me@example.test')
        ->call('send')
        ->assertHasNoErrors();

    // Never saved in the Mac's own database, which the developer can't read.
    expect(Feedback::count())->toBe(0);

    Http::assertSent(fn (Request $request) => $request->url() === 'https://cloud.example.test/api/feedback'
        && $request->hasHeader('Authorization', 'Bearer sync-token')
        && $request['message'] === 'A weekly summary would be great.'
        && $request['reply_to'] === 'me@example.test'
        && $request['app_version'] === '1.4.0');
});

test('the Mac app keeps the message when sending fails', function () {
    config(['nativephp-internal.running' => true]);
    Http::fake(['*' => Http::response('Server error', 500)]);

    Livewire::test(Form::class)
        ->set('message', 'A weekly summary would be great.')
        ->call('send')
        ->assertHasErrors('message')
        ->assertSet('message', 'A weekly summary would be great.');
});

test('the cloud saves feedback from a Mac, tied to the account when it syncs', function () {
    $user = User::factory()->create();
    $connection = DesktopConnection::start(str_repeat('s', 64));
    $connection->approveFor($user);
    $token = $connection->fresh()->issueToken();

    $this->postJson('/api/feedback', ['kind' => 'idea', 'message' => 'Dark mode icons please.', 'app_version' => '1.4.0'], ['Authorization' => 'Bearer '.$token])
        ->assertCreated();

    $this->postJson('/api/feedback', ['kind' => 'other', 'message' => 'Love it.', 'reply_to' => 'someone@example.test'])
        ->assertCreated();

    [$synced, $anonymous] = Feedback::query()->oldest('id')->get();

    expect($synced->user_id)->toBe($user->id)
        ->and($synced->source)->toBe('desktop')
        ->and($synced->app_version)->toBe('1.4.0')
        ->and($anonymous->user_id)->toBeNull()
        ->and($anonymous->reply_to)->toBe('someone@example.test');
});

test('the cloud rejects feedback without a message', function () {
    $this->postJson('/api/feedback', ['kind' => 'idea'])->assertUnprocessable();

    expect(Feedback::count())->toBe(0);
});

test('feedback can be read from the command line', function () {
    $user = User::factory()->create(['email' => 'reader@example.test']);
    Feedback::create(['user_id' => $user->id, 'kind' => 'idea', 'message' => 'Export to Markdown.', 'source' => 'web']);

    $this->artisan('feedback:list')
        ->expectsOutputToContain('reader@example.test')
        ->expectsOutputToContain('Export to Markdown.')
        ->assertSuccessful();
});
