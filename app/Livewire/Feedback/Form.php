<?php

namespace App\Livewire\Feedback;

use App\Events\FeedbackRequested;
use App\Models\CloudLink;
use App\Models\Feedback;
use App\Support\CloudClient;
use App\Support\Desktop;
use Flux\Flux;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * The "Send feedback" dialog, opened from the account menu on the web and from the
 * toolbar or Help menu in the Mac app. Feedback always ends up on the hosted app:
 * the web saves it there directly, and the Mac app sends it there.
 */
class Form extends Component
{
    public string $kind = 'idea';

    public string $message = '';

    /**
     * Mac app only: where to answer, since its account has no real email address.
     */
    public string $reply_to = '';

    /**
     * The page the dialog was opened on, for context.
     */
    public string $page = '';

    public function mount(): void
    {
        $this->page = (string) request()->path();
    }

    #[On('native:'.FeedbackRequested::class)]
    public function open(): void
    {
        Flux::modal('send-feedback')->show();
    }

    public function send(CloudClient $cloud): void
    {
        $rules = Feedback::rules();

        if (! Desktop::running()) {
            unset($rules['reply_to']);
        }

        $validated = $this->validate($rules);

        $feedback = [
            ...$validated,
            'page' => mb_substr('/'.ltrim($this->page, '/'), 0, 255),
            'app_version' => Desktop::running() ? (string) config('nativephp.version') : null,
        ];

        if (Desktop::running()) {
            $link = CloudLink::current();

            try {
                $cloud->sendFeedback($feedback, $link?->url, $link?->token);
            } catch (\Throwable $e) {
                Log::warning('Sending feedback failed: '.$e->getMessage());

                $this->addError('message', __('Your feedback couldn’t be sent. Check your internet connection and try again.'));

                return;
            }
        } else {
            Feedback::create([
                ...$feedback,
                'user_id' => Auth::id(),
                'reply_to' => null,
                'source' => 'web',
            ]);
        }

        $this->reset('kind', 'message', 'reply_to');

        Flux::modal('send-feedback')->close();
        Flux::toast(variant: 'success', text: __('Thanks! Your feedback was sent.'));
    }

    public function render(): View
    {
        return view('livewire.feedback.form');
    }
}
