<?php

namespace App\Events;

use Native\Desktop\Events\Contracts\DispatchableFromNative;

/**
 * Fired by the Mac app's Help > Send Feedback menu item. NativePHP passes it on its
 * "nativephp" channel to the window, where the feedback form hears it and opens.
 */
class FeedbackRequested implements DispatchableFromNative
{
    /**
     * NativePHP passes the clicked menu item and any key combination.
     *
     * @param  array<string, mixed>  $item
     * @param  array<string, mixed>  $combo
     */
    public function __construct(public array $item = [], public array $combo = []) {}

    /**
     * @return list<string>
     */
    public function broadcastOn(): array
    {
        return ['nativephp'];
    }
}
