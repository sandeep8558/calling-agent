<x-app-layout>
    <x-slot name="header">
        <div>
            <h1 class="font-bold text-2xl text-slate-900 dark:text-white tracking-tight">
                {{ __('Profile Settings') }}
            </h1>
            <p class="text-sm text-slate-500 dark:text-slate-400 mt-0.5">Manage your personal details, login credentials, and account security.</p>
        </div>
    </x-slot>

    <div class="py-6 px-4 sm:px-6 lg:px-8 space-y-6">
        <div class="grid grid-cols-1 xl:grid-cols-2 gap-6">
            <div class="p-6 sm:p-8 bg-white dark:bg-slate-900 border border-slate-200/80 dark:border-slate-800 shadow-sm rounded-3xl">
                <livewire:profile.update-profile-information-form />
            </div>

            <div class="p-6 sm:p-8 bg-white dark:bg-slate-900 border border-slate-200/80 dark:border-slate-800 shadow-sm rounded-3xl">
                <livewire:profile.update-password-form />
            </div>
        </div>

        <div class="p-6 sm:p-8 bg-white dark:bg-slate-900 border border-rose-200/70 dark:border-rose-900/40 shadow-sm rounded-3xl">
            <div class="max-w-xl">
                <livewire:profile.delete-user-form />
            </div>
        </div>
    </div>
</x-app-layout>
