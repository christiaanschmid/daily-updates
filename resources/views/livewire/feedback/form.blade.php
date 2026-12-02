<div>
    <flux:modal name="send-feedback" class="w-full max-w-lg">
        <form wire:submit="send" class="space-y-6">
            <div>
                <flux:heading size="lg">{{ __('Send feedback') }}</flux:heading>
                <flux:subheading>{{ __('What would make Daily Updates better for you? Ideas, problems and small annoyances are all welcome.') }}</flux:subheading>
            </div>

            <flux:radio.group wire:model="kind" variant="segmented" :label="__('This is')">
                @foreach (\App\Models\Feedback::KINDS as $value => $label)
                    <flux:radio :value="$value" :label="__($label)" />
                @endforeach
            </flux:radio.group>

            <flux:textarea
                wire:model="message"
                :label="__('Your feedback')"
                rows="5"
                maxlength="{{ \App\Models\Feedback::MAX_MESSAGE_LENGTH }}"
                :placeholder="__('I wish I could…')"
                required
                data-test="feedback-message"
            />

            @desktop
                <flux:input
                    wire:model="reply_to"
                    type="email"
                    :label="__('Email for a reply')"
                    :description="__('Optional. Only used to answer you.')"
                    autocomplete="email"
                />
            @else
                <flux:text class="text-[13px]">{{ __('We may reply to your account email.') }}</flux:text>
            @enddesktop

            <div class="flex justify-end gap-2">
                <flux:modal.close>
                    <flux:button variant="filled">{{ __('Cancel') }}</flux:button>
                </flux:modal.close>

                <flux:button variant="primary" type="submit">{{ __('Send') }}</flux:button>
            </div>
        </form>
    </flux:modal>
</div>
