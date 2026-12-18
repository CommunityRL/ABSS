{{-- Phone and notification choice (CR-07), shared by registration and the profile page. --}}
@use('App\Enums\NotifyVia')
@php($current = old('notify_via', ($user ?? null)?->notify_via?->value ?? NotifyVia::Email->value))
<fieldset>
    <legend class="label">Send confirmations and reminders by</legend>
    <div class="space-y-2">
        @foreach (NotifyVia::cases() as $option)
            <label class="flex items-center gap-2">
                <input type="radio" name="notify_via" value="{{ $option->value }}" class="size-4 accent-teal-700" @checked($current === $option->value)>
                {{ $option->label() }}
            </label>
        @endforeach
    </div>
    @error('notify_via')<p class="mt-1 text-sm text-red-700">{{ $message }}</p>@enderror
</fieldset>
<x-field name="phone" label="Mobile phone (needed for text messages)" type="tel" autocomplete="tel"
    :value="($user ?? null)?->phone" placeholder="+371 20000000" aria-describedby="phone-help" />
<p id="phone-help" class="muted -mt-2">International format, starting with + and the country code.</p>
