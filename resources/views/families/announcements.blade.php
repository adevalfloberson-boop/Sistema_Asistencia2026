<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="theme-color" content="#0f766e">
    <meta name="robots" content="noindex,nofollow">
    <title>Avisos del centro · Familias</title>
    @vite(['resources/css/app.css','resources/js/app.js'])
</head>
<body class="min-h-screen bg-stone-100 text-slate-900 dark:bg-slate-950 dark:text-slate-100">
<main class="mx-auto max-w-2xl space-y-4 p-4 pb-12">
    <header class="rounded-3xl bg-gradient-to-br from-teal-950 to-emerald-700 p-6 text-white">
        <a href="{{ route('families.dashboard') }}" class="text-sm font-bold text-emerald-100">← Mi familia</a>
        <h1 class="mt-4 text-2xl font-black">Avisos del centro</h1>
        <p class="mt-2 text-sm text-emerald-100">Comunicados dirigidos a tu familia.</p>
    </header>
    @forelse($announcements as $announcement)
        <article class="rounded-2xl bg-white p-5 shadow-sm ring-1 ring-slate-900/5 dark:bg-slate-900 dark:ring-white/10">
            <p class="text-xs font-bold text-teal-700 dark:text-teal-300">{{ $announcement->school->name }}</p>
            <h2 class="mt-2 text-lg font-black">{{ $announcement->title }}</h2>
            <p class="mt-2 whitespace-pre-wrap break-words text-sm leading-relaxed text-slate-600 dark:text-slate-200">{{ $announcement->message }}</p>
            <p class="mt-4 border-t border-stone-100 pt-3 text-xs text-slate-500 dark:border-slate-800">{{ $announcement->created_at->locale('es')->isoFormat('D MMM YYYY') }} · {{ $announcement->created_at->format('h:i A') }}</p>
        </article>
    @empty
        <p class="rounded-2xl bg-white p-8 text-center text-sm text-slate-500 dark:bg-slate-900">Todavía no tienes avisos del centro.</p>
    @endforelse
    {{ $announcements->links() }}
</main>
</body>
</html>
