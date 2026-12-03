<?php

use App\Models\User;
use Illuminate\Support\Facades\Http;

test('the home page sends signed in users to their updates', function () {
    $this->actingAs(User::factory()->create());

    $this->get(route('home'))->assertRedirect(route('dashboard'));
});

test('the home page shows guests on the web the landing page', function () {
    config(['nativephp-internal.running' => false]);

    $this->get(route('home'))
        ->assertOk()
        ->assertSee('Know what you did yesterday.')
        ->assertSee(route('login'))
        ->assertSee(route('register'));
});

test('the Mac app skips the landing page', function () {
    config(['nativephp-internal.running' => true]);

    $this->get(route('home'))->assertRedirect(route('dashboard'));
});

test('the landing page links to the Mac app download', function () {
    config(['nativephp-internal.running' => false]);

    $this->get(route('home'))->assertSee(route('download.mac'));
});

test('the Mac app download goes to the dmg of the latest release', function () {
    config(['services.mac_app.repo' => 'acme/daily-updates']);
    Http::fake([
        'api.github.com/repos/acme/daily-updates/releases/latest' => Http::response(['assets' => [
            ['name' => 'Daily-Updates-1.2.3-arm64.zip', 'browser_download_url' => 'https://example.test/app.zip'],
            ['name' => 'Daily-Updates-1.2.3-arm64.dmg', 'browser_download_url' => 'https://example.test/app.dmg'],
        ]]),
    ]);

    $this->get(route('download.mac'))->assertRedirect('https://example.test/app.dmg');
    $this->get(route('download.mac'))->assertRedirect('https://example.test/app.dmg');

    Http::assertSentCount(1);
});

test('the Mac app download falls back to the releases page when GitHub cannot be reached', function () {
    config(['services.mac_app.repo' => 'acme/daily-updates']);
    Http::fake(['api.github.com/*' => Http::response(null, 500)]);

    $this->get(route('download.mac'))
        ->assertRedirect('https://github.com/acme/daily-updates/releases/latest');
});
