<?php

use App\Models\CloudLink;
use App\Models\Feedback;
use App\Models\User;
use App\Support\Desktop;
use App\Sync\CloudSync;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('cloud-plan:grant {email} {--revoke : Take the cloud plan away again}', function (string $email) {
    $user = User::query()->where('email', $email)->first();

    if ($user === null) {
        $this->error("No account uses {$email}.");

        return 1;
    }

    $user->forceFill(['cloud_plan_granted' => ! $this->option('revoke')])->save();

    $this->info($this->option('revoke')
        ? "{$email} no longer has the cloud plan."
        : "{$email} has the cloud plan, with full history.");

    return 0;
})->purpose('Give an account the cloud plan without a subscription, or take it away');

Artisan::command('feedback:list {--limit=20 : How many to show, newest first} {--kind= : Only idea, problem or other}', function () {
    $feedback = Feedback::query()
        ->with('user')
        ->when($this->option('kind'), fn ($query, $kind) => $query->where('kind', $kind))
        ->latest('id')
        ->limit((int) $this->option('limit'))
        ->get();

    if ($feedback->isEmpty()) {
        $this->comment('No feedback yet.');

        return 0;
    }

    foreach ($feedback as $item) {
        $from = $item->user->email ?? $item->reply_to ?? 'anonymous';

        $this->line("<info>#{$item->id}</info> {$item->created_at->format('Y-m-d H:i')} · ".Feedback::KINDS[$item->kind]." · {$item->source} · {$from}".($item->page ? " · {$item->page}" : ''));
        $this->line($item->message);
        $this->newLine();
    }

    return 0;
})->purpose('Read the feedback people sent from the app, newest first');

Artisan::command('cloud:sync', function (CloudSync $sync) {
    if ($sync->link() === null) {
        $this->comment('This Mac isn\'t syncing with the cloud.');

        return 0;
    }

    $sync->run();

    $this->info(CloudLink::current()->last_error ?? 'Synced.');

    return 0;
})->purpose('Mac app: sync this Mac\'s logs and todos with the cloud');

// Mac app: NativePHP runs the scheduler every minute, so the Mac picks up changes made elsewhere.
Schedule::command('cloud:sync')->everyMinute()->when(fn () => Desktop::running())->withoutOverlapping();
