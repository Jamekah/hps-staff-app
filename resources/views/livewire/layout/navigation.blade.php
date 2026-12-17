<?php

use App\Livewire\Actions\Logout;
use Livewire\Volt\Component;

new class extends Component
{
    /**
     * Log the current user out of the application.
     */
    public function logout(Logout $logout): void
    {
        $logout();

        $this->redirect('/', navigate: true);
    }
}; ?>

@php
    /*
     * The desktop bar appears only where this user's links fit on one row; below that, the
     * menu button. Measured (Source Sans 3, 14px): the logo and wordmark take 160px, the bell
     * and a 9rem name about 216px, and the nine possible links 563px plus gaps.
     *   up to 5 links (staff, testers, clinic staff)  → fits from lg (1024px)
     *   6 or more (admins, the super admin)            → fits from xl (1280px), gaps 24px
     * Below 1024px every role uses the menu: even staff's four links overflowed 640–767px.
     * Tailwind needs whole class names in the source, hence the two literal sets.
     */
    $navUser = auth()->user();
    $navLinkCount = 4
        + (int) $navUser->can('use-clinic')
        + (int) $navUser->can('view-own-appointments')
        + (int) $navUser->can('manage-availability')
        + (int) $navUser->can('use-testing')
        + (int) $navUser->can('manage-users');
    $navWide = $navLinkCount > 5;
@endphp

{{-- safe-top keeps the header clear of the phone's status bar; the white
     background extends up behind it so the band reads as part of the app. --}}
<nav x-data="{ open: false }" class="safe-top border-b-2 border-ink bg-white">
    <!-- Primary Navigation Menu -->
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
        <div class="flex h-16 justify-between">
            <div class="flex min-w-0">
                <!-- Logo + app heading -->
                <div class="flex shrink-0 items-center">
                    <a href="{{ route('calendar') }}" wire:navigate class="flex items-center gap-2.5 py-1.5">
                        <x-application-logo class="block h-8 w-auto object-contain" />
                        <span class="whitespace-nowrap text-[15px] font-bold tracking-tight text-ink sm:text-[17px]">HPS Operations</span>
                    </a>
                </div>

                <!-- Navigation Links -->
                <div @class([
                    'hidden',
                    'lg:ms-12 lg:flex lg:items-center lg:gap-7' => ! $navWide,
                    'xl:ms-12 xl:flex xl:items-center xl:gap-6' => $navWide,
                ])>
                    <x-nav-link :href="route('calendar')" :active="request()->routeIs('calendar')" wire:navigate>
                        {{ __('Calendar') }}
                    </x-nav-link>

                    <x-nav-link :href="route('gym')" :active="request()->routeIs('gym')" wire:navigate>
                        {{ __('Gym Schedule') }}
                    </x-nav-link>

                    <x-nav-link :href="route('announcements')" :active="request()->routeIs('announcements')" wire:navigate>
                        {{ __('Announcements') }}
                    </x-nav-link>

                    <x-nav-link :href="route('documents.index')" :active="request()->routeIs('documents.*')" wire:navigate>
                        {{ __('Files') }}
                    </x-nav-link>

                    @can('use-clinic')
                        <x-nav-link :href="route('clinic')" :active="request()->routeIs('clinic')" wire:navigate>
                            {{ __('SM Clinic') }}
                        </x-nav-link>
                    @endcan

                    @can('view-own-appointments')
                        <x-nav-link :href="route('clinic.mine')" :active="request()->routeIs('clinic.mine')" wire:navigate>
                            {{ __('My Appointments') }}
                        </x-nav-link>
                    @endcan

                    @can('manage-availability')
                        <x-nav-link :href="route('availability')" :active="request()->routeIs('availability')" wire:navigate>
                            {{ __('Availability') }}
                        </x-nav-link>
                    @endcan

                    @can('use-testing')
                        <x-nav-link :href="route('testing.index')" :active="request()->routeIs('testing.*')" wire:navigate>
                            {{ __('Testing') }}
                        </x-nav-link>
                    @endcan

                    @can('manage-users')
                        <x-nav-link :href="route('users.index')" :active="request()->routeIs('users.*')" wire:navigate>
                            {{ __('Users') }}
                        </x-nav-link>
                    @endcan
                </div>
            </div>

            <!-- Settings Dropdown -->
            <div @class([
                'hidden',
                'lg:ms-6 lg:flex lg:items-center lg:gap-4' => ! $navWide,
                'xl:ms-6 xl:flex xl:items-center xl:gap-4' => $navWide,
            ])>
                <livewire:notifications.notification-bell />

                <x-dropdown align="right" width="48">
                    <x-slot name="trigger">
                        <button class="inline-flex items-center gap-1 text-sm font-semibold text-ink transition hover:text-accent focus:outline-none">
                            <div class="max-w-[9rem] truncate" x-data="{{ json_encode(['name' => auth()->user()->name]) }}" x-text="name" x-on:profile-updated.window="name = $event.detail.name"></div>

                            <svg class="h-4 w-4 shrink-0 fill-current" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20">
                                <path fill-rule="evenodd" d="M5.293 7.293a1 1 0 011.414 0L10 10.586l3.293-3.293a1 1 0 111.414 1.414l-4 4a1 1 0 01-1.414 0l-4-4a1 1 0 010-1.414z" clip-rule="evenodd" />
                            </svg>
                        </button>
                    </x-slot>

                    <x-slot name="content">
                        <x-dropdown-link :href="route('profile')" wire:navigate>
                            {{ __('Profile') }}
                        </x-dropdown-link>

                        <!-- Authentication -->
                        <button wire:click="logout" x-on:click="window.hpsClearTestingDrafts?.()" class="w-full text-start">
                            <x-dropdown-link>
                                {{ __('Log Out') }}
                            </x-dropdown-link>
                        </button>
                    </x-slot>
                </x-dropdown>
            </div>

            <!-- Hamburger -->
            <div @class([
                '-me-2 flex items-center gap-2',
                'lg:hidden' => ! $navWide,
                'xl:hidden' => $navWide,
            ])>
                <livewire:notifications.notification-bell />
                <button @click="open = ! open" class="inline-flex items-center justify-center p-2.5 text-ink transition hover:bg-ink-100 focus:outline-none" aria-label="Menu">
                    <svg class="h-6 w-6" stroke="currentColor" fill="none" viewBox="0 0 24 24">
                        <path :class="{'hidden': open, 'inline-flex': ! open }" class="inline-flex" stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16" />
                        <path :class="{'hidden': ! open, 'inline-flex': open }" class="hidden" stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                    </svg>
                </button>
            </div>
        </div>
    </div>

    <!-- Responsive Navigation Menu -->
    <div :class="{'block': open, 'hidden': ! open}" @class([
        'hidden border-t-2 border-ink',
        'lg:hidden' => ! $navWide,
        'xl:hidden' => $navWide,
    ])>
        <div class="py-2">
            <x-responsive-nav-link :href="route('calendar')" :active="request()->routeIs('calendar')" wire:navigate>
                {{ __('Calendar') }}
            </x-responsive-nav-link>

            <x-responsive-nav-link :href="route('gym')" :active="request()->routeIs('gym')" wire:navigate>
                {{ __('Gym Schedule') }}
            </x-responsive-nav-link>

            <x-responsive-nav-link :href="route('announcements')" :active="request()->routeIs('announcements')" wire:navigate>
                {{ __('Announcements') }}
            </x-responsive-nav-link>

            <x-responsive-nav-link :href="route('documents.index')" :active="request()->routeIs('documents.*')" wire:navigate>
                {{ __('Files') }}
            </x-responsive-nav-link>

            @can('use-clinic')
                <x-responsive-nav-link :href="route('clinic')" :active="request()->routeIs('clinic')" wire:navigate>
                    {{ __('SM Clinic') }}
                </x-responsive-nav-link>
            @endcan

            @can('view-own-appointments')
                <x-responsive-nav-link :href="route('clinic.mine')" :active="request()->routeIs('clinic.mine')" wire:navigate>
                    {{ __('My Appointments') }}
                </x-responsive-nav-link>
            @endcan

            @can('manage-availability')
                <x-responsive-nav-link :href="route('availability')" :active="request()->routeIs('availability')" wire:navigate>
                    {{ __('Availability') }}
                </x-responsive-nav-link>
            @endcan

            @can('use-testing')
                <x-responsive-nav-link :href="route('testing.index')" :active="request()->routeIs('testing.*')" wire:navigate>
                    {{ __('Testing') }}
                </x-responsive-nav-link>
            @endcan

            @can('manage-users')
                <x-responsive-nav-link :href="route('users.index')" :active="request()->routeIs('users.*')" wire:navigate>
                    {{ __('Users') }}
                </x-responsive-nav-link>
            @endcan
        </div>

        <!-- Responsive Settings Options -->
        <div class="border-t border-ink-300 py-3">
            <div class="px-4 pb-2">
                <div class="text-base font-bold text-ink" x-data="{{ json_encode(['name' => auth()->user()->name]) }}" x-text="name" x-on:profile-updated.window="name = $event.detail.name"></div>
                <div class="text-sm text-ink-600">{{ auth()->user()->email }}</div>
            </div>

            <x-responsive-nav-link :href="route('profile')" wire:navigate>
                {{ __('Profile') }}
            </x-responsive-nav-link>

            <!-- Authentication -->
            <button wire:click="logout" x-on:click="window.hpsClearTestingDrafts?.()" class="w-full text-start">
                <x-responsive-nav-link>
                    {{ __('Log Out') }}
                </x-responsive-nav-link>
            </button>
        </div>
    </div>
</nav>
