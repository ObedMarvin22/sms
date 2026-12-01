<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8" />
        <meta name="viewport" content="width=device-width, initial-scale=1.0" />
        <meta name="robots" content="noindex" />
        <title>{{ filled($title ?? null) ? $title.' · '.$currentSchool->name : $currentSchool->name }}</title>
        <link rel="icon" href="/favicon.ico" sizes="any">
        @fonts
        @vite(['resources/css/app.css', 'resources/js/app.js'])
        {{-- No @fluxAppearance: public pages stay light whatever the visitor's setting. --}}
    </head>
    {{-- Public school pages (online admissions): the school's name, logo and colour, light only. --}}
    <body class="min-h-screen bg-zinc-50 text-zinc-900 antialiased" style="--school: {{ $currentSchool->primary_colour ?? '#0A7D3C' }}">
        <header class="border-b border-zinc-200 bg-white">
            <div class="mx-auto flex max-w-3xl items-center gap-3 px-4 py-4">
                @if ($currentSchool->logo_path)
                    <img src="{{ route('school.logo') }}?v={{ $currentSchool->updated_at?->timestamp }}" alt="" class="size-11 object-contain">
                @else
                    <span class="grid size-11 place-items-center rounded-xl text-lg font-bold text-white" style="background: var(--school)">{{ mb_substr($currentSchool->name, 0, 1) }}</span>
                @endif
                <div>
                    <div class="font-semibold leading-tight">{{ $currentSchool->name }}</div>
                    @if ($currentSchool->phone)<div class="text-sm text-zinc-500">{{ $currentSchool->phone }}</div>@endif
                </div>
            </div>
            <div class="h-1" style="background: var(--school)"></div>
        </header>

        <main class="mx-auto max-w-3xl px-4 py-8">
            {{ $slot }}
        </main>

        <footer class="mx-auto max-w-3xl px-4 pb-10 text-center text-xs text-zinc-400">
            {{ __('Your details are used only for this application.') }}
        </footer>

        @persist('toast')
            <flux:toast.group>
                <flux:toast />
            </flux:toast.group>
        @endpersist

        @fluxScripts
    </body>
</html>
