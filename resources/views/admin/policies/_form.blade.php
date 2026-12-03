<div class="grid gap-8 lg:grid-cols-[1fr_22rem]">
    <div class="card space-y-6 p-6 sm:p-8"
         x-data="{ body: @js(old('body', $policy->body ?? '')), max: {{ \App\Models\ResortPolicy::BODY_MAX }} }">
        <div>
            <x-input-label for="title" value="Rule name" />
            <x-text-input id="title" name="title" class="mt-1.5" :value="old('title', $policy->title)" required maxlength="{{ \App\Models\ResortPolicy::TITLE_MAX }}" autofocus placeholder="e.g. Extra person" />
            <x-input-error :messages="$errors->get('title')" class="mt-2" />
        </div>

        <div>
            <div class="flex items-baseline justify-between gap-3">
                <x-input-label for="body" value="The rule, as guests should hear it" />
                <span class="text-xs tabular-nums transition-colors duration-200"
                      :class="body.length > max - 40 ? 'text-coral-600' : 'text-gray-500'"
                      x-text="`${body.length} / ${max}`" aria-hidden="true"></span>
            </div>
            <textarea id="body" name="body" rows="4" maxlength="{{ \App\Models\ResortPolicy::BODY_MAX }}" class="field mt-1.5" x-model="body" required
                      placeholder="e.g. ₱100 per person, per night, for guests above the unit's capacity."
                      @if($errors->has('body')) aria-invalid="true" @endif>{{ old('body', $policy->body) }}</textarea>
            <p class="mt-1.5 text-xs text-gray-500">Plain text. The chatbot repeats this word for word, so write amounts and limits exactly.</p>
            <x-input-error :messages="$errors->get('body')" class="mt-2" />
        </div>
    </div>

    <div class="space-y-6">
        <div class="card p-6">
            <x-input-label for="sort_order" value="Position in the list" />
            <x-text-input id="sort_order" name="sort_order" type="number" min="0" max="999" class="mt-1.5" :value="old('sort_order', $policy->sort_order)" />
            <p class="mt-1.5 text-xs text-gray-500">Lower numbers come first.</p>
            <x-input-error :messages="$errors->get('sort_order')" class="mt-2" />
        </div>

        <label class="flex cursor-pointer items-center justify-between gap-4 rounded-2xl border border-sand-200 bg-sand-50 p-4">
            <span>
                <span class="block font-semibold text-lagoon-900">Chatbot may quote it</span>
                <span class="block text-sm text-gray-600">Turn off to keep the rule here without the chatbot using it.</span>
            </span>
            <input type="hidden" name="is_active" value="0">
            <input type="checkbox" name="is_active" value="1" class="peer sr-only" @checked(old('is_active', $policy->is_active))>
            <span class="relative h-7 w-12 shrink-0 rounded-full bg-gray-300 transition-colors duration-300 peer-checked:bg-lagoon-600 peer-focus-visible:ring-2 peer-focus-visible:ring-lagoon-400 peer-focus-visible:ring-offset-2
                         after:absolute after:left-1 after:top-1 after:h-5 after:w-5 after:rounded-full after:bg-white after:shadow after:transition-transform after:duration-300 after:ease-spring peer-checked:after:translate-x-5"></span>
        </label>
    </div>
</div>
