<x-app-layout>
    <x-slot name="header">Our deployments</x-slot>

    <div class="cr-page">
        <div class="cr-page-head">
            <h1>Our deployments</h1>
            <p>The certified mechanics {{ auth()->user()->currentTeam->name ?? 'your team' }} uses, with the outcomes recorded for each.</p>
        </div>

        <livewire:mechanic-deployments />
    </div>
</x-app-layout>
