<div>
    <label for="customer_note" class="label">Note for the employee <span class="font-normal text-stone-600">(optional)</span></label>
    <textarea id="customer_note" name="customer_note" rows="2" maxlength="500" @class(['input', 'border-red-700' => $errors->has('customer_note')])
        @error('customer_note') aria-invalid="true" @enderror
        aria-describedby="customer_note-help @error('customer_note') customer_note-error @enderror">{{ old('customer_note') }}</textarea>
    @error('customer_note')<p id="customer_note-error" class="mt-1 text-sm text-red-700">{{ $message }}</p>@enderror
    {{-- SDD 7.4: do not invite sensitive data. --}}
    <p id="customer_note-help" class="mt-1 text-xs text-stone-600">Please do not include health, financial or other sensitive information.</p>
</div>
