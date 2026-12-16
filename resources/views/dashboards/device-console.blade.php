@inject('deviceInventorySummaryService', 'App\Services\DeviceInventorySummary')
@php
    $inventorySummary = $deviceInventorySummaryService->summarize($devices);
@endphp

<section id="devices" class="scroll-mt-32 space-y-5" data-device-console>
    <div class="flex flex-col gap-4 border-b border-stone-200 pb-5 sm:flex-row sm:items-end sm:justify-between dark:border-slate-800">
        <div>
            <p class="text-[11px] font-black uppercase tracking-[.2em] text-teal-600 dark:text-teal-400">Red biométrica</p>
            <h1 class="mt-1 text-2xl font-black tracking-tight text-slate-950 dark:text-white">Lectores</h1>
            <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">Monitorea la conectividad y administra los dispositivos distribuidos por escuela.</p>
        </div>
        @if ($canManageSchool)
            <button class="inline-flex items-center justify-center gap-2 rounded-xl bg-teal-600 px-4 py-2.5 text-sm font-black text-white shadow-sm transition hover:bg-teal-500" type="button" data-open-dialog="add-device-dialog"><span class="text-lg leading-none">+</span>Añadir lector</button>
        @endif
    </div>

    <div id="device-connection-alert" class="hidden items-start gap-3 rounded-xl border border-amber-800/50 bg-amber-950/40 px-4 py-3 text-sm font-semibold text-amber-100" role="status"><span class="mt-0.5 flex h-6 w-6 shrink-0 items-center justify-center rounded-full bg-amber-400 font-black text-amber-950">!</span><span data-device-alert-message></span></div>

    <section class="grid grid-cols-2 overflow-hidden rounded-2xl border border-stone-200 bg-white shadow-sm lg:grid-cols-4 dark:border-slate-800 dark:bg-slate-900" aria-label="Resumen de lectores">
        @foreach ([
            ['Total de lectores', $deviceSummary['total'], 'text-slate-950 dark:text-white', 'Todos los dispositivos'],
            ['En línea', $deviceSummary['online'], 'text-emerald-600 dark:text-emerald-400', 'Comunicando ahora'],
            ['Sin comunicación', $deviceSummary['offline'], 'text-rose-600 dark:text-rose-400', 'Requieren revisión'],
            [
                'PIN únicos',
                $inventorySummary['unique_users'],
                'text-sky-600 dark:text-sky-400',
                $inventorySummary['is_exact']
                    ? number_format($inventorySummary['physical_users']).' registros físicos · '.number_format($inventorySummary['duplicate_copies']).' copias repetidas'
                    : number_format($inventorySummary['physical_users']).' registros físicos · inventario pendiente',
            ],
        ] as [$label, $value, $color, $caption])
            <article class="border-stone-200 px-4 py-4 even:border-l lg:border-l lg:first:border-l-0 dark:border-slate-800">
                <p class="text-xs font-bold text-slate-500 dark:text-slate-400">{{ $label }}</p>
                <p class="mt-1 text-2xl font-black tabular-nums {{ $color }}">{{ number_format($value) }}</p>
                <p class="mt-1 hidden text-[11px] text-slate-400 sm:block">{{ $caption }}</p>
            </article>
        @endforeach
    </section>

    <div class="grid gap-3 rounded-2xl border border-stone-200 bg-white p-3 shadow-sm md:grid-cols-[minmax(240px,1fr)_220px_190px_auto] dark:border-slate-800 dark:bg-slate-900">
        <label class="relative"><span class="sr-only">Buscar lectores</span><svg class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-width="2" d="m21 21-4.4-4.4m2.4-5.1a7.5 7.5 0 1 1-15 0 7.5 7.5 0 0 1 15 0Z"/></svg><input class="w-full rounded-xl border border-stone-200 bg-stone-50 py-2.5 pl-10 pr-3 text-sm outline-none transition focus:border-teal-500 focus:ring-2 focus:ring-teal-500/15 dark:border-slate-700 dark:bg-slate-950" type="search" placeholder="Buscar nombre, IP, MAC, serie o modelo…" data-device-search></label>
        @if ($isSuperadmin)
            <label><span class="sr-only">Filtrar por escuela</span><select class="w-full rounded-xl border border-stone-200 bg-stone-50 px-3 py-2.5 text-sm dark:border-slate-700 dark:bg-slate-950" data-device-school-filter><option value="">Todas las escuelas</option>@foreach ($schools as $school)<option value="{{ $school->id }}">{{ $school->short_name ?: $school->name }}</option>@endforeach<option value="unassigned">Sin asignar</option></select></label>
        @else
            <div class="flex min-w-0 items-center gap-3 rounded-xl border border-stone-200 bg-stone-50 px-3 py-2 dark:border-slate-700 dark:bg-slate-950"><span class="flex h-7 w-7 shrink-0 items-center justify-center rounded-lg bg-teal-100 text-xs font-black text-teal-700 dark:bg-teal-400/15 dark:text-teal-300">ES</span><div class="min-w-0"><p class="text-[10px] font-black uppercase tracking-wider text-slate-400">Escuela</p><p class="truncate text-xs font-bold text-slate-700 dark:text-slate-200">{{ $activeSchool?->short_name ?: $activeSchool?->name }}</p></div></div>
        @endif
        <label><span class="sr-only">Filtrar por estado</span><select class="w-full rounded-xl border border-stone-200 bg-stone-50 px-3 py-2.5 text-sm dark:border-slate-700 dark:bg-slate-950" data-device-status-filter><option value="">Todos los estados</option><option value="online">Conectado</option><option value="delayed">Advertencia</option><option value="offline,never_connected">Sin comunicación</option><option value="pending_assignment">Pendiente</option><option value="inactive">Inactivo</option></select></label>
        <div class="flex rounded-xl bg-stone-100 p-1 dark:bg-slate-950" aria-label="Tipo de vista"><button class="flex flex-1 items-center justify-center gap-2 rounded-lg bg-white px-3 py-2 text-xs font-black text-slate-800 shadow-sm dark:bg-slate-800 dark:text-white" type="button" data-device-view="cards" aria-pressed="true">▦ <span class="hidden lg:inline">Tarjetas</span></button><button class="flex flex-1 items-center justify-center gap-2 rounded-lg px-3 py-2 text-xs font-black text-slate-500" type="button" data-device-view="list" aria-pressed="false">☷ <span class="hidden lg:inline">Lista</span></button></div>
    </div>

    <p class="hidden rounded-xl border border-dashed border-slate-700 px-5 py-8 text-center text-sm text-slate-400" data-device-empty>No hay lectores que coincidan con los filtros.</p>

    <div class="space-y-4" data-device-groups>
        @php
            $deviceGroups = $devices->groupBy(fn ($device) => $device->school_id ? (string) $device->school_id : 'unassigned');
        @endphp
        @forelse ($deviceGroups as $groupKey => $schoolDevices)
            @php
                $groupSchool = $schoolDevices->first()?->school;
                $groupOnline = $schoolDevices->filter(fn ($device) => $device->connectionStatus() === 'online')->count();
                $groupOffline = $schoolDevices->filter(fn ($device) => in_array($device->connectionStatus(), ['offline', 'never_connected'], true))->count();
            @endphp
            <details class="group overflow-hidden rounded-2xl border border-stone-200 bg-white shadow-sm open:shadow-md dark:border-slate-800 dark:bg-slate-900" data-device-school-group="{{ $groupKey }}" open>
                <summary class="flex cursor-pointer list-none items-center justify-between gap-4 bg-stone-50/80 px-4 py-3.5 sm:px-5 dark:bg-slate-900">
                    <div class="min-w-0"><h2 class="truncate text-sm font-black uppercase tracking-[.08em] text-slate-900 dark:text-white">{{ $groupSchool?->name ?? 'Lectores sin asignar' }}</h2><p class="mt-1 text-xs text-slate-500 dark:text-slate-400">{{ $schoolDevices->count() }} {{ $schoolDevices->count() === 1 ? 'lector' : 'lectores' }} · {{ $groupOnline }} conectado{{ $groupOnline === 1 ? '' : 's' }} · {{ $groupOffline }} sin comunicación</p></div>
                    <svg class="h-5 w-5 shrink-0 text-slate-400 transition group-open:rotate-180" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="m6 9 6 6 6-6"/></svg>
                </summary>
                <div class="grid min-w-0 gap-3 border-t border-stone-100 p-3 sm:p-4 xl:grid-cols-2 2xl:grid-cols-3 dark:border-slate-800" data-device-grid>
                    @foreach ($schoolDevices as $device)
                        @php
                            $connectionStatus = $device->connectionStatus();
                            [$statusLabel, $statusClass, $statusDot] = $statusMeta[$connectionStatus];
                            $consoleStatusLabel = match ($connectionStatus) {
                                'online' => 'Conectado',
                                'delayed' => 'Advertencia',
                                'offline', 'never_connected' => 'Sin comunicación',
                                default => $statusLabel,
                            };
                            $searchableDevice = strtolower(implode(' ', array_filter([$device->name, $device->ip_address, $device->mac_address, $device->serial_number, $device->model, $device->location, $groupSchool?->name])));
                        @endphp
                        <article data-device-card data-device-id="{{ $device->id }}" data-device-school="{{ $groupKey }}" data-device-state="{{ $connectionStatus }}" data-device-searchable="{{ $searchableDevice }}" class="min-w-0 rounded-xl border border-stone-200 bg-white p-4 transition hover:border-slate-300 dark:border-slate-800 dark:bg-slate-950/55 dark:hover:border-slate-700">
                            <div class="flex items-start justify-between gap-4">
                                <div class="min-w-0"><h3 class="truncate text-base font-black text-slate-950 dark:text-white">{{ $device->name }}</h3><p class="mt-1 truncate text-xs text-slate-500">{{ $groupSchool?->short_name ?: ($groupSchool?->name ?? 'Sin asignar') }} · {{ $device->location ?: 'Ubicación no definida' }}</p></div>
                                <details class="relative shrink-0" data-device-actions><summary class="flex h-8 w-8 cursor-pointer list-none items-center justify-center rounded-lg text-xl font-black text-slate-400 hover:bg-stone-100 hover:text-slate-700 dark:hover:bg-slate-800 dark:hover:text-white" title="Más acciones">⋮</summary><div class="absolute right-0 z-20 mt-1 w-48 rounded-xl border border-stone-200 bg-white p-1.5 shadow-xl dark:border-slate-700 dark:bg-slate-900"><button class="w-full rounded-lg px-3 py-2 text-left text-xs font-bold hover:bg-stone-100 dark:hover:bg-slate-800" type="button" data-open-dialog="edit-device-{{ $device->id }}">Editar configuración</button>@if ($device->school_id !== null && in_array($device->connection_mode, ['adms', 'hybrid'], true))<button class="w-full rounded-lg px-3 py-2 text-left text-xs font-bold text-amber-700 hover:bg-amber-50 dark:text-amber-300 dark:hover:bg-amber-950/40" type="button" data-open-dialog="delete-device-users-{{ $device->id }}">Eliminar usuarios</button>@endif<form action="{{ route('devices.destroy', $device) }}" method="POST" data-confirm="¿Eliminar definitivamente el lector {{ $device->name }}?">@csrf @method('DELETE')<button class="w-full rounded-lg px-3 py-2 text-left text-xs font-bold text-rose-600 hover:bg-rose-50 dark:text-rose-300 dark:hover:bg-rose-950/40" type="submit">Eliminar lector</button></form></div></details>
                            </div>

                            <div class="mt-4 flex items-center justify-between gap-4 rounded-xl bg-stone-50 px-3 py-2.5 dark:bg-slate-900">
                                <div><span data-device-status class="inline-flex items-center gap-2 text-[11px] font-black uppercase tracking-[.08em] {{ str_replace(['bg-emerald-100 ', 'bg-amber-100 ', 'bg-rose-100 ', 'bg-slate-100 ', 'bg-sky-100 '], '', $statusClass) }}"><span data-device-status-dot class="h-2.5 w-2.5 rounded-full {{ $statusDot }}"></span><span data-device-status-label>{{ $consoleStatusLabel }}</span></span><p data-device-last-seen class="mt-1 text-[11px] text-slate-400">Último contacto: {{ $device->last_seen_at?->diffForHumans() ?? 'Nunca' }}</p></div><span class="rounded-lg bg-white px-2.5 py-1 font-mono text-[11px] font-black uppercase text-slate-500 shadow-sm dark:bg-slate-800 dark:text-slate-300">{{ $device->connection_mode }}</span>
                            </div>

                            <div class="mt-4 grid grid-cols-2 gap-x-4 gap-y-3 text-xs">
                                <div class="min-w-0"><p class="text-slate-400">Modelo</p><p class="mt-1 truncate font-bold text-slate-700 dark:text-slate-200">{{ $device->model ?: 'Por consultar' }}</p></div><div class="min-w-0"><p class="text-slate-400">Dirección IP</p><p class="mt-1 truncate font-mono font-bold text-slate-700 dark:text-slate-200">{{ $device->ip_address ?: 'Pendiente' }}</p></div>
                                <div class="min-w-0"><p class="text-slate-400">Usuarios / huellas</p><p data-device-inventory class="mt-1 font-black text-slate-800 dark:text-white">{{ number_format($device->user_count) }} / {{ number_format($device->fingerprint_count) }}</p></div><div class="min-w-0"><p class="text-slate-400">Último ponche</p><p class="mt-1 truncate font-bold text-slate-700 dark:text-slate-200">{{ $device->attendances_max_fecha_hora ? \Carbon\Carbon::parse($device->attendances_max_fecha_hora)->diffForHumans() : 'Ninguno' }}</p></div>
                            </div>
                            @if ($device->last_error)<p class="mt-3 rounded-lg bg-rose-950/40 px-3 py-2 text-xs text-rose-300">{{ $device->last_error }}</p>@endif
                            <div class="mt-4 flex flex-wrap gap-2 border-t border-stone-100 pt-3 dark:border-slate-800"><form action="{{ route('devices.inspect', $device) }}" method="POST">@csrf<button class="rounded-lg bg-teal-600 px-3 py-2 text-xs font-black text-white hover:bg-teal-500" type="submit">Consultar lector</button></form><form action="{{ route('devices.sync-time', $device) }}" method="POST">@csrf<button class="rounded-lg px-3 py-2 text-xs font-bold text-slate-600 ring-1 ring-inset ring-stone-200 hover:bg-stone-50 dark:text-slate-300 dark:ring-slate-700 dark:hover:bg-slate-900" type="submit">Sincronizar hora</button></form><form action="{{ route('devices.pull-attendance-logs', $device) }}" method="POST">@csrf<button class="rounded-lg px-3 py-2 text-xs font-bold text-sky-700 ring-1 ring-inset ring-sky-300 hover:bg-sky-50 dark:text-sky-300 dark:ring-sky-800 dark:hover:bg-sky-950/40" type="submit">Jalar historial</button></form></div>
                        </article>
                    @endforeach
                </div>
            </details>
        @empty
            <div class="rounded-2xl border border-dashed border-slate-700 p-10 text-center text-sm text-slate-400">Todavía no hay lectores registrados.</div>
        @endforelse
    </div>

    @if ($canManageSchool)
        <dialog id="add-device-dialog" class="m-0 ml-auto h-full max-h-none w-full max-w-xl border-0 bg-white p-0 text-slate-900 shadow-2xl backdrop:bg-slate-950/75 dark:bg-slate-900 dark:text-slate-100">
            <div class="flex h-full flex-col"><header class="flex items-start justify-between border-b border-stone-200 px-5 py-5 dark:border-slate-800"><div><p class="text-xs font-black uppercase tracking-[.18em] text-teal-600">Nuevo dispositivo</p><h2 class="mt-1 text-xl font-black">Añadir lector</h2><p class="mt-1 text-sm text-slate-500">Configura el acceso ADMS, SDK local o híbrido.</p></div><button class="rounded-lg p-2 text-xl text-slate-400 hover:bg-stone-100 dark:hover:bg-slate-800" type="button" data-close-dialog aria-label="Cerrar">×</button></header>
                <form class="flex flex-1 flex-col overflow-hidden" action="{{ route('devices.store') }}" method="POST">@csrf<div class="grid flex-1 gap-4 overflow-y-auto p-5 sm:grid-cols-2"><label class="text-xs font-bold text-slate-500 sm:col-span-2">Escuela<select class="mt-2 w-full rounded-xl border border-stone-200 bg-stone-50 px-3 py-3 text-sm dark:border-slate-700 dark:bg-slate-950" name="school_id" required>@foreach ($schools as $school)<option value="{{ $school->id }}">{{ $school->name }}</option>@endforeach</select></label><label class="text-xs font-bold text-slate-500 sm:col-span-2">Nombre<input class="mt-2 w-full rounded-xl border border-stone-200 bg-stone-50 px-3 py-3 text-sm dark:border-slate-700 dark:bg-slate-950" name="name" placeholder="Ej. Entrada principal" required></label><label class="text-xs font-bold text-slate-500 sm:col-span-2">Tipo de conexión<select class="mt-2 w-full rounded-xl border border-stone-200 bg-stone-50 px-3 py-3 text-sm dark:border-slate-700 dark:bg-slate-950" name="connection_mode" required><option value="adms">ADMS directo (M2F PRO-LR)</option><option value="sdk">SDK local (lector actual)</option><option value="hybrid">Híbrido</option></select></label><label class="text-xs font-bold text-slate-500">Número de serie<input class="mt-2 w-full rounded-xl border border-stone-200 bg-stone-50 px-3 py-3 font-mono text-sm dark:border-slate-700 dark:bg-slate-950" name="serial_number" placeholder="Serie ADMS"></label><label class="text-xs font-bold text-slate-500">MAC<input class="mt-2 w-full rounded-xl border border-stone-200 bg-stone-50 px-3 py-3 font-mono text-sm dark:border-slate-700 dark:bg-slate-950" name="mac_address" placeholder="MAC para SDK"></label><label class="text-xs font-bold text-slate-500">Modelo<input class="mt-2 w-full rounded-xl border border-stone-200 bg-stone-50 px-3 py-3 text-sm dark:border-slate-700 dark:bg-slate-950" name="model" value="M2F PRO-LR"></label><label class="text-xs font-bold text-slate-500">Ubicación<input class="mt-2 w-full rounded-xl border border-stone-200 bg-stone-50 px-3 py-3 text-sm dark:border-slate-700 dark:bg-slate-950" name="location" placeholder="Ej. Recepción"></label><label class="text-xs font-bold text-slate-500">Red SDK<input class="mt-2 w-full rounded-xl border border-stone-200 bg-stone-50 px-3 py-3 font-mono text-sm dark:border-slate-700 dark:bg-slate-950" name="network" placeholder="192.168.100"></label><label class="text-xs font-bold text-slate-500">IP opcional<input class="mt-2 w-full rounded-xl border border-stone-200 bg-stone-50 px-3 py-3 font-mono text-sm dark:border-slate-700 dark:bg-slate-950" name="ip_address" placeholder="192.168.100.4"></label><input type="hidden" name="port" value="4370"></div><footer class="flex justify-end gap-2 border-t border-stone-200 p-5 dark:border-slate-800"><button class="rounded-xl px-4 py-2.5 text-sm font-bold text-slate-500" type="button" data-close-dialog>Cancelar</button><button class="rounded-xl bg-teal-600 px-4 py-2.5 text-sm font-black text-white hover:bg-teal-500" type="submit">Añadir y conectar</button></footer></form>
            </div>
        </dialog>
    @endif

    @foreach ($devices as $device)
        <dialog id="edit-device-{{ $device->id }}" class="m-0 ml-auto h-full max-h-none w-full max-w-xl border-0 bg-white p-0 text-slate-900 shadow-2xl backdrop:bg-slate-950/75 dark:bg-slate-900 dark:text-slate-100">
            <div class="flex h-full flex-col"><header class="flex items-start justify-between border-b border-stone-200 px-5 py-5 dark:border-slate-800"><div><p class="text-xs font-black uppercase tracking-[.18em] text-teal-600">Configuración del lector</p><h2 class="mt-1 text-xl font-black">{{ $device->name }}</h2><p class="mt-1 font-mono text-xs text-slate-500">{{ $device->serial_number ?: $device->mac_address ?: $device->key }}</p></div><button class="rounded-lg p-2 text-xl text-slate-400 hover:bg-stone-100 dark:hover:bg-slate-800" type="button" data-close-dialog aria-label="Cerrar">×</button></header>
                <form class="flex flex-1 flex-col overflow-hidden" action="{{ route('devices.update', $device) }}" method="POST">@csrf @method('PUT')<div class="grid flex-1 gap-4 overflow-y-auto p-5 sm:grid-cols-2"><label class="text-xs font-bold text-slate-500 sm:col-span-2">Escuela<select class="mt-2 w-full rounded-xl border border-stone-200 bg-stone-50 px-3 py-3 text-sm dark:border-slate-700 dark:bg-slate-950" name="school_id" required>@foreach ($schools as $school)<option value="{{ $school->id }}" @selected($device->school_id === $school->id)>{{ $school->name }}</option>@endforeach</select></label><label class="text-xs font-bold text-slate-500 sm:col-span-2">Nombre<input class="mt-2 w-full rounded-xl border border-stone-200 bg-stone-50 px-3 py-3 text-sm dark:border-slate-700 dark:bg-slate-950" name="name" value="{{ $device->name }}" required></label><label class="text-xs font-bold text-slate-500">Conexión<select class="mt-2 w-full rounded-xl border border-stone-200 bg-stone-50 px-3 py-3 text-sm dark:border-slate-700 dark:bg-slate-950" name="connection_mode"><option value="sdk" @selected($device->connection_mode === 'sdk')>SDK local</option><option value="adms" @selected($device->connection_mode === 'adms')>ADMS directo</option><option value="hybrid" @selected($device->connection_mode === 'hybrid')>Híbrido</option></select></label><label class="text-xs font-bold text-slate-500">Número de serie<input class="mt-2 w-full rounded-xl border border-stone-200 bg-stone-50 px-3 py-3 font-mono text-sm dark:border-slate-700 dark:bg-slate-950" name="serial_number" value="{{ $device->serial_number }}"></label><label class="text-xs font-bold text-slate-500">MAC<input class="mt-2 w-full rounded-xl border border-stone-200 bg-stone-50 px-3 py-3 font-mono text-sm dark:border-slate-700 dark:bg-slate-950" name="mac_address" value="{{ $device->mac_address }}"></label><label class="text-xs font-bold text-slate-500">Modelo<input class="mt-2 w-full rounded-xl border border-stone-200 bg-stone-50 px-3 py-3 text-sm dark:border-slate-700 dark:bg-slate-950" name="model" value="{{ $device->model }}"></label><label class="text-xs font-bold text-slate-500">Ubicación<input class="mt-2 w-full rounded-xl border border-stone-200 bg-stone-50 px-3 py-3 text-sm dark:border-slate-700 dark:bg-slate-950" name="location" value="{{ $device->location }}"></label><label class="text-xs font-bold text-slate-500">Red SDK<input class="mt-2 w-full rounded-xl border border-stone-200 bg-stone-50 px-3 py-3 font-mono text-sm dark:border-slate-700 dark:bg-slate-950" name="network" value="{{ $device->network }}"></label><label class="text-xs font-bold text-slate-500">Dirección IP<input class="mt-2 w-full rounded-xl border border-stone-200 bg-stone-50 px-3 py-3 font-mono text-sm dark:border-slate-700 dark:bg-slate-950" name="ip_address" value="{{ $device->ip_address }}"></label><label class="text-xs font-bold text-slate-500 sm:col-span-2">Nueva clave del lector (opcional)<input class="mt-2 w-full rounded-xl border border-stone-200 bg-stone-50 px-3 py-3 text-sm dark:border-slate-700 dark:bg-slate-950" name="device_password"></label><input type="hidden" name="port" value="{{ $device->port }}"><label class="flex items-center gap-2 text-sm font-bold sm:col-span-2"><input type="checkbox" name="is_active" value="1" @checked($device->is_active)>Lector activo</label></div><footer class="flex justify-end gap-2 border-t border-stone-200 p-5 dark:border-slate-800"><button class="rounded-xl px-4 py-2.5 text-sm font-bold text-slate-500" type="button" data-close-dialog>Cancelar</button><button class="rounded-xl bg-teal-600 px-4 py-2.5 text-sm font-black text-white hover:bg-teal-500" type="submit">Guardar cambios</button></footer></form>
            </div>
        </dialog>

        @if ($device->school_id !== null && in_array($device->connection_mode, ['adms', 'hybrid'], true))
            <dialog id="delete-device-users-{{ $device->id }}" class="m-0 ml-auto h-full max-h-none w-full max-w-xl border-0 bg-white p-0 text-slate-900 shadow-2xl backdrop:bg-slate-950/75 dark:bg-slate-900 dark:text-slate-100">
                <div class="flex h-full flex-col">
                    <header class="flex items-start justify-between border-b border-stone-200 px-5 py-5 dark:border-slate-800"><div><p class="text-xs font-black uppercase tracking-[.18em] text-rose-600">Acción irreversible</p><h2 class="mt-1 text-xl font-black">Eliminar usuarios del lector</h2><p class="mt-1 text-sm text-slate-500">{{ $device->name }} · La asistencia histórica del servidor se conservará.</p></div><button class="rounded-lg p-2 text-xl text-slate-400 hover:bg-stone-100 dark:hover:bg-slate-800" type="button" data-close-dialog aria-label="Cerrar">×</button></header>
                    <form data-device-user-deletion class="flex flex-1 flex-col overflow-hidden" action="{{ route('devices.delete-users', $device) }}" method="POST" data-confirm="Esta acción eliminará del lector los usuarios indicados y sus datos biométricos. ¿Deseas continuar?">
                        @csrf
                        <div class="flex-1 space-y-5 overflow-y-auto p-5">
                            <div class="rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm leading-6 text-amber-900 dark:border-amber-900 dark:bg-amber-950/30 dark:text-amber-100">Elimina solamente los PIN indicados. Nunca uses esta herramienta para borrar todos los datos del lector.</div>
                            <label class="block text-xs font-bold text-slate-500">PIN o rangos<textarea data-delete-user-ids class="mt-2 min-h-28 w-full rounded-xl border border-stone-200 bg-stone-50 px-3 py-3 font-mono text-sm text-slate-900 dark:border-slate-700 dark:bg-slate-950 dark:text-white" name="user_ids" placeholder="124-142, 144-191" required></textarea></label>
                            <p class="text-sm leading-6 text-rose-700 dark:text-rose-300">Se eliminarán <strong data-delete-user-count>0</strong> usuarios. Escribe <code data-delete-user-confirmation class="rounded bg-rose-100 px-1.5 py-1 font-black dark:bg-rose-900">ELIMINAR 0</code> para confirmar.</p>
                            <label class="block text-xs font-bold text-slate-500">Confirmación<input data-delete-user-confirmation-input class="mt-2 w-full rounded-xl border border-stone-200 bg-stone-50 px-3 py-3 font-mono text-sm dark:border-slate-700 dark:bg-slate-950" name="confirmation" autocomplete="off" placeholder="ELIMINAR 0" required></label>
                        </div>
                        <footer class="flex justify-end gap-2 border-t border-stone-200 p-5 dark:border-slate-800"><button class="rounded-xl px-4 py-2.5 text-sm font-bold text-slate-500" type="button" data-close-dialog>Cancelar</button><button data-delete-user-submit class="rounded-xl bg-rose-700 px-4 py-2.5 text-sm font-black text-white enabled:hover:bg-rose-600 disabled:cursor-not-allowed disabled:opacity-40" type="submit" disabled>Enviar eliminaciones</button></footer>
                    </form>
                </div>
            </dialog>
        @endif
    @endforeach
</section>
