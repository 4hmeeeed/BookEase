<x-app-layout>
    <x-slot name="header">
        <a href="{{ route('admin.policies.index') }}" class="link-underline text-sm">&larr; House rules</a>
        <div class="mt-3"><x-page-header eyebrow="Edit rule" :title="$policy->title" /></div>
    </x-slot>

    <form method="POST" action="{{ route('admin.policies.update', $policy) }}" class="mx-auto max-w-7xl px-4 py-8 sm:px-6 lg:px-8">
        @csrf
        @method('PUT')
        @include('admin.policies._form')

        <div class="mt-8 flex justify-end gap-3">
            <a href="{{ route('admin.policies.index') }}" class="btn-ghost">Cancel</a>
            <x-primary-button>Save changes</x-primary-button>
        </div>
    </form>
</x-app-layout>
