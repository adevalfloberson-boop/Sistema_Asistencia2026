<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <meta name="robots" content="noindex,nofollow">
    <meta name="theme-color" content="#0f766e">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="default">
    <meta name="apple-mobile-web-app-title" content="Familias">
    <link rel="manifest" href="{{ route('guardian.manifest', $student->guardian_portal_token) }}">
    <link rel="icon" href="{{ asset('pwa/guardian-icon.svg') }}" type="image/svg+xml">
    <title>{{ $student->nombre }} · Portal familiar</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen bg-stone-100 text-slate-900 antialiased dark:bg-slate-950 dark:text-slate-100">
    @php
        $toneClasses = [
            'present' => 'bg-emerald-500 text-white shadow-emerald-900/20',
            'late' => 'bg-amber-400 text-amber-950 shadow-amber-900/20',
            'departed' => 'bg-sky-500 text-white shadow-sky-900/20',
            'pending' => 'bg-slate-700 text-white shadow-slate-950/20',
        ];
    @endphp
    <main class="mx-auto min-h-screen max-w-2xl pb-[calc(6rem+env(safe-area-inset-bottom))]">
        <header class="relative overflow-hidden bg-gradient-to-br from-teal-950 via-teal-800 to-emerald-700 px-5 pb-20 pt-[calc(1.25rem+env(safe-area-inset-top))] text-white">
            <div class="absolute -right-16 -top-20 h-56 w-56 rounded-full bg-white/10 blur-2xl"></div>
            <div class="relative flex items-center justify-between gap-4">
                <div class="flex min-w-0 items-center gap-3"><span class="flex h-11 w-11 shrink-0 items-center justify-center rounded-2xl bg-white/15 text-sm font-black ring-1 ring-white/20">{{ strtoupper(substr($student->school->short_name ?: $student->school->name, 0, 2)) }}</span><div class="min-w-0"><p class="text-[10px] font-black uppercase tracking-[.2em] text-emerald-200">Portal de familias</p><p class="truncate text-sm font-bold text-white/90">{{ $student->school->name }}</p></div></div>
                <button class="hidden rounded-xl bg-white/15 px-3 py-2 text-xs font-black ring-1 ring-white/20" type="button" data-install-pwa>Instalar</button>
            </div>
            <div class="relative mt-8 flex items-center gap-4">
                @if ($student->photoUrl())<img class="h-20 w-20 rounded-3xl object-cover ring-4 ring-white/20" src="{{ $student->photoUrl() }}" alt="Foto de {{ $student->nombre }} {{ $student->apellido }}">@else<span class="flex h-20 w-20 items-center justify-center rounded-3xl bg-white/15 text-2xl font-black ring-4 ring-white/20">{{ strtoupper(substr($student->nombre, 0, 1).substr($student->apellido, 0, 1)) }}</span>@endif
                <div><p class="text-sm font-bold text-emerald-100">Seguimiento de</p><h1 class="mt-1 text-2xl font-black leading-tight">{{ $student->nombre }} {{ $student->apellido }}</h1><p class="mt-1 text-sm text-white/70">{{ $student->curso }} · Matrícula {{ $student->matricula }}</p></div>
            </div>
        </header>

        <section class="relative -mt-12 space-y-4 px-4">
            <article class="rounded-[1.75rem] bg-white p-5 shadow-xl shadow-slate-900/10 ring-1 ring-slate-900/5 dark:bg-slate-900 dark:ring-white/10">
                <div class="flex items-start justify-between gap-4"><div><p class="text-[10px] font-black uppercase tracking-[.2em] text-slate-400">Estado de hoy</p><h2 class="mt-1 text-2xl font-black" data-guardian-status-label>{{ $portal['status']['label'] }}</h2><p class="mt-1 text-sm text-slate-500 dark:text-slate-400" data-guardian-status-detail>{{ $portal['status']['detail'] }}</p></div><span class="h-3 w-3 shrink-0 rounded-full bg-emerald-400 shadow-[0_0_0_6px_rgba(52,211,153,.13)]" data-live-indicator></span></div>
                <div class="mt-5 rounded-2xl px-4 py-4 text-center font-black shadow-lg {{ $toneClasses[$portal['status']['tone']] }}" data-guardian-status-card data-tone="{{ $portal['status']['tone'] }}">{{ $portal['status']['label'] }}</div>
            </article>

            <div class="grid grid-cols-2 gap-3">
                <button class="rounded-2xl bg-white p-4 text-left shadow-sm ring-1 ring-slate-900/5 dark:bg-slate-900 dark:ring-white/10" type="button" data-enable-notifications><span class="flex h-10 w-10 items-center justify-center rounded-xl bg-amber-100 text-xl dark:bg-amber-400/10">🔔</span><span class="mt-3 block text-sm font-black">Activar avisos</span><span class="mt-1 block text-xs leading-5 text-slate-500" data-notification-state>Recibe alertas mientras usas la aplicación.</span></button>
                <button class="rounded-2xl bg-white p-4 text-left shadow-sm ring-1 ring-slate-900/5 dark:bg-slate-900 dark:ring-white/10" type="button" data-refresh-guardian><span class="flex h-10 w-10 items-center justify-center rounded-xl bg-teal-100 text-xl dark:bg-teal-400/10">↻</span><span class="mt-3 block text-sm font-black">Actualizar</span><span class="mt-1 block text-xs leading-5 text-slate-500" data-last-update>Información en tiempo real.</span></button>
            </div>

            <article class="overflow-hidden rounded-[1.75rem] bg-white shadow-sm ring-1 ring-slate-900/5 dark:bg-slate-900 dark:ring-white/10">
                <header class="border-b border-stone-100 px-5 py-4 dark:border-slate-800"><p class="text-[10px] font-black uppercase tracking-[.2em] text-teal-600 dark:text-teal-400">Hoy</p><h2 class="mt-1 text-lg font-black">Marcaciones del día</h2></header>
                <div class="divide-y divide-stone-100 dark:divide-slate-800" data-guardian-today>
                    @forelse ($portal['today'] as $record)
                        <div class="flex items-center gap-4 px-5 py-4"><span class="flex h-11 w-11 items-center justify-center rounded-2xl {{ $record['type'] === 'Entrada' ? 'bg-emerald-100 text-emerald-700 dark:bg-emerald-400/10 dark:text-emerald-300' : 'bg-sky-100 text-sky-700 dark:bg-sky-400/10 dark:text-sky-300' }}">{{ $record['type'] === 'Entrada' ? '↓' : '↑' }}</span><div class="min-w-0 flex-1"><p class="font-black">{{ $record['type'] }}</p><p class="truncate text-xs text-slate-500">{{ $record['reader'] }} · {{ $record['status'] }}</p></div><time class="font-mono text-lg font-black text-teal-700 dark:text-teal-300">{{ $record['time'] }}</time></div>
                    @empty
                        <p class="px-5 py-10 text-center text-sm text-slate-500" data-empty-today>No hay marcaciones registradas hoy.</p>
                    @endforelse
                </div>
            </article>

            <article class="overflow-hidden rounded-[1.75rem] bg-white shadow-sm ring-1 ring-slate-900/5 dark:bg-slate-900 dark:ring-white/10">
                <header class="border-b border-stone-100 px-5 py-4 dark:border-slate-800"><p class="text-[10px] font-black uppercase tracking-[.2em] text-teal-600 dark:text-teal-400">Historial reciente</p><h2 class="mt-1 text-lg font-black">Últimos movimientos</h2></header>
                <div class="divide-y divide-stone-100 dark:divide-slate-800" data-guardian-recent>
                    @forelse ($portal['recent'] as $record)
                        <div class="grid grid-cols-[1fr_auto] gap-3 px-5 py-4"><div><p class="font-black">{{ $record['type'] }} · {{ $record['status'] }}</p><p class="mt-1 text-xs text-slate-500">{{ $record['date'] }} · {{ $record['reader'] }}</p></div><time class="font-mono font-black text-slate-700 dark:text-slate-200">{{ $record['time'] }}</time></div>
                    @empty
                        <p class="px-5 py-10 text-center text-sm text-slate-500">El historial aparecerá después de la primera marcación.</p>
                    @endforelse
                </div>
            </article>

            <aside class="rounded-2xl border border-teal-200 bg-teal-50 p-4 text-xs leading-5 text-teal-900 dark:border-teal-900 dark:bg-teal-950/40 dark:text-teal-100"><strong>Enlace privado.</strong> Esta vista muestra únicamente la asistencia de este estudiante. Si el enlace fue compartido por error, solicita a la escuela que lo regenere.</aside>
        </section>
    </main>

    <script>
        (() => {
            const endpoint = @json(route('guardian.activity', $student->guardian_portal_token));
            const studentName = @json($student->nombre.' '.$student->apellido);
            const toneClasses = {
                present: 'bg-emerald-500 text-white shadow-emerald-900/20',
                late: 'bg-amber-400 text-amber-950 shadow-amber-900/20',
                departed: 'bg-sky-500 text-white shadow-sky-900/20',
                pending: 'bg-slate-700 text-white shadow-slate-950/20',
            };
            let lastRecordId = @json($portal['last_record_id']);
            let installPrompt = null;
            const escapeHtml = (value) => String(value ?? '').replace(/[&<>'"]/g, (character) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', "'": '&#039;', '"': '&quot;' })[character]);

            const recordMarkup = (record, today = false) => today
                ? `<div class="flex items-center gap-4 px-5 py-4"><span class="flex h-11 w-11 items-center justify-center rounded-2xl ${record.type === 'Entrada' ? 'bg-emerald-100 text-emerald-700' : 'bg-sky-100 text-sky-700'}">${record.type === 'Entrada' ? '↓' : '↑'}</span><div class="min-w-0 flex-1"><p class="font-black">${escapeHtml(record.type)}</p><p class="truncate text-xs text-slate-500">${escapeHtml(record.reader)} · ${escapeHtml(record.status)}</p></div><time class="font-mono text-lg font-black text-teal-700">${escapeHtml(record.time)}</time></div>`
                : `<div class="grid grid-cols-[1fr_auto] gap-3 px-5 py-4"><div><p class="font-black">${escapeHtml(record.type)} · ${escapeHtml(record.status)}</p><p class="mt-1 text-xs text-slate-500">${escapeHtml(record.date)} · ${escapeHtml(record.reader)}</p></div><time class="font-mono font-black">${escapeHtml(record.time)}</time></div>`;

            const notify = async (record) => {
                if (!('Notification' in window) || Notification.permission !== 'granted' || !record) return;
                const registration = await navigator.serviceWorker?.ready;
                registration?.showNotification(`${record.type} registrada`, {
                    body: `${studentName} · ${record.time} · ${record.reader}`,
                    icon: @json(asset('pwa/guardian-icon.svg')),
                    tag: `attendance-${record.id}`,
                    data: { url: window.location.href },
                });
            };

            const refresh = async (announce = true) => {
                const indicator = document.querySelector('[data-live-indicator]');
                try {
                    const response = await fetch(endpoint, { headers: { Accept: 'application/json' }, cache: 'no-store' });
                    if (!response.ok) throw new Error('No disponible');
                    const data = await response.json();
                    document.querySelector('[data-guardian-status-label]').textContent = data.status.label;
                    document.querySelector('[data-guardian-status-detail]').textContent = data.status.detail;
                    const card = document.querySelector('[data-guardian-status-card]');
                    card.className = `mt-5 rounded-2xl px-4 py-4 text-center font-black shadow-lg ${toneClasses[data.status.tone]}`;
                    card.textContent = data.status.label;
                    document.querySelector('[data-guardian-today]').innerHTML = data.today.length ? data.today.map((record) => recordMarkup(record, true)).join('') : '<p class="px-5 py-10 text-center text-sm text-slate-500">No hay marcaciones registradas hoy.</p>';
                    document.querySelector('[data-guardian-recent]').innerHTML = data.recent.length ? data.recent.map((record) => recordMarkup(record)).join('') : '<p class="px-5 py-10 text-center text-sm text-slate-500">El historial aparecerá después de la primera marcación.</p>';
                    document.querySelector('[data-last-update]').textContent = `Actualizado a las ${new Date().toLocaleTimeString('es-DO', { hour: '2-digit', minute: '2-digit' })}.`;
                    indicator.classList.remove('bg-rose-400');
                    indicator.classList.add('bg-emerald-400');
                    if (announce && data.last_record_id && data.last_record_id !== lastRecordId) await notify(data.recent[0]);
                    lastRecordId = data.last_record_id;
                } catch {
                    indicator.classList.remove('bg-emerald-400');
                    indicator.classList.add('bg-rose-400');
                    document.querySelector('[data-last-update]').textContent = 'Sin conexión. Reintentaremos automáticamente.';
                }
            };

            if ('serviceWorker' in navigator) navigator.serviceWorker.register('/guardian-sw.js');
            window.addEventListener('beforeinstallprompt', (event) => { event.preventDefault(); installPrompt = event; document.querySelector('[data-install-pwa]').classList.remove('hidden'); });
            document.querySelector('[data-install-pwa]').addEventListener('click', async () => { if (installPrompt) { await installPrompt.prompt(); installPrompt = null; } });
            document.querySelector('[data-enable-notifications]').addEventListener('click', async () => {
                if (!('Notification' in window)) return;
                const permission = await Notification.requestPermission();
                document.querySelector('[data-notification-state]').textContent = permission === 'granted' ? 'Avisos activados en este dispositivo.' : 'El navegador no autorizó los avisos.';
            });
            document.querySelector('[data-refresh-guardian]').addEventListener('click', () => refresh(false));
            window.setInterval(refresh, 30000);
        })();
    </script>
</body>
</html>
