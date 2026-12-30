<section class="space-y-6">
    <header class="flex flex-wrap items-end justify-between gap-3 border-b border-stone-200 pb-5 dark:border-slate-800">
        <div>
            <p class="text-[11px] font-black uppercase tracking-[.2em] text-teal-600 dark:text-teal-400">Comunicaciones escolares</p>
            <h1 class="mt-1 text-2xl font-black tracking-tight">Avisos a familias</h1>
            <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">Publica comunicados en la app de familias y envía una notificación a los dispositivos suscritos.</p>
        </div>
    </header>

    @if($isSuperadmin)
        <form method="GET" action="{{ route($dashboardPageRoute, 'announcements') }}" class="flex flex-wrap items-end gap-3 rounded-xl bg-white p-4 ring-1 ring-stone-200 dark:bg-slate-900 dark:ring-slate-800">
            <label class="min-w-52 flex-1 text-xs font-bold">Centro educativo
                <select name="school_id" required class="mt-2 w-full rounded-xl border border-stone-200 bg-stone-50 p-3 text-sm dark:border-slate-700 dark:bg-slate-950">
                    <option value="">Selecciona un centro</option>
                    @foreach($schools as $school)<option value="{{ $school->id }}" @selected($announcementSchool?->id === $school->id)>{{ $school->name }}</option>@endforeach
                </select>
            </label>
            <button class="rounded-xl bg-teal-700 px-4 py-3 text-sm font-black text-white">Seleccionar</button>
        </form>
    @endif

    @if($announcementSchool)
        <div class="grid gap-5 xl:grid-cols-[minmax(0,1.1fr)_minmax(0,0.9fr)]">
            <form method="POST" action="{{ route('schools.announcements.store', $announcementSchool) }}" data-announcement-composer class="space-y-5 rounded-2xl border border-stone-200 bg-white p-5 shadow-sm dark:border-slate-800 dark:bg-slate-900 sm:p-6">
                @csrf
                <input type="hidden" name="request_id" value="{{ old('request_id', (string) Str::uuid()) }}">
                <div>
                    <h2 class="text-lg font-black">Nuevo aviso</h2>
                    <p class="mt-1 text-xs text-slate-500">{{ $announcementSchool->name }}</p>
                </div>
                <label class="block text-xs font-black text-slate-600 dark:text-slate-300">Título
                    <input name="title" required maxlength="100" value="{{ old('title') }}" placeholder="Ej. Cambio de horario de salida" class="mt-2 w-full rounded-xl border border-stone-200 bg-stone-50 px-4 py-3 text-sm dark:border-slate-700 dark:bg-slate-950">
                </label>
                <label class="block text-xs font-black text-slate-600 dark:text-slate-300">Mensaje
                    <textarea name="message" required maxlength="1000" rows="4" placeholder="Ej. Hoy los estudiantes serán despachados a las 2:00 p. m." class="mt-2 w-full resize-y rounded-xl border border-stone-200 bg-stone-50 px-4 py-3 text-sm dark:border-slate-700 dark:bg-slate-950">{{ old('message') }}</textarea>
                </label>
                <fieldset class="space-y-3">
                    <legend class="text-xs font-black text-slate-600 dark:text-slate-300">Destinatarios</legend>
                    <label class="flex cursor-pointer items-center gap-3 rounded-xl border border-stone-200 p-3 text-sm font-bold dark:border-slate-700"><input type="radio" name="audience" value="school" @checked(old('audience', 'school') === 'school') class="h-4 w-4 accent-teal-600">Todas las familias del centro</label>
                    <label class="flex cursor-pointer items-center gap-3 rounded-xl border border-stone-200 p-3 text-sm font-bold dark:border-slate-700"><input type="radio" name="audience" value="courses" @checked(old('audience') === 'courses') class="h-4 w-4 accent-teal-600">Solo cursos seleccionados</label>
                    <div class="max-h-48 overflow-y-auto rounded-xl bg-stone-50 p-3 dark:bg-slate-950">
                        <p class="mb-2 text-xs text-slate-500 dark:text-slate-400">Marca los cursos si eliges el envío por curso.</p>
                        <div class="grid gap-2 sm:grid-cols-2">
                            @forelse($announcementCourses as $course)
                                <label class="flex items-center gap-2 rounded-lg border border-stone-200 bg-white px-3 py-2 text-xs font-bold dark:border-slate-800 dark:bg-slate-900"><input type="checkbox" name="course_ids[]" value="{{ $course->id }}" @checked(in_array((string) $course->id, array_map('strval', old('course_ids', [])), true)) class="h-4 w-4 accent-teal-600">{{ $course->name }}</label>
                            @empty<p class="text-xs text-slate-500">No hay cursos activos.</p>@endforelse
                        </div>
                    </div>
                </fieldset>
                <div class="flex flex-wrap items-center justify-between gap-3 border-t border-stone-200 pt-4 dark:border-slate-800">
                    <p class="max-w-sm text-xs text-slate-500">Cada familia recibe el mismo aviso una sola vez en su app, aunque tenga varios hijos.</p>
                    <button type="submit" class="rounded-xl bg-teal-700 px-5 py-3 text-sm font-black text-white hover:bg-teal-600">Publicar aviso</button>
                </div>
            </form>

            <section class="space-y-3 rounded-2xl border border-stone-200 bg-white p-5 shadow-sm dark:border-slate-800 dark:bg-slate-900 sm:p-6">
                <div class="flex items-center justify-between gap-2"><h2 class="text-lg font-black">Historial de avisos</h2><span class="rounded-full bg-teal-50 px-3 py-1 text-xs font-black text-teal-700 dark:bg-teal-400/10 dark:text-teal-300">{{ $schoolAnnouncements->total() }}</span></div>
                @forelse($schoolAnnouncements as $announcement)
                    <article class="rounded-xl border border-stone-200 p-4 dark:border-slate-800">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <h3 class="font-black">{{ $announcement->title }}</h3>
                            <span class="rounded-full px-2.5 py-1 text-[10px] font-black {{ $announcement->push_status === 'sent' ? 'bg-emerald-100 text-emerald-700 dark:bg-emerald-400/10 dark:text-emerald-300' : (in_array($announcement->push_status, ['failed', 'partial'], true) ? 'bg-rose-100 text-rose-700 dark:bg-rose-400/10 dark:text-rose-300' : 'bg-stone-100 text-slate-600 dark:bg-slate-800 dark:text-slate-300') }}">{{ $announcement->pushStatusLabel() }}</span>
                        </div>
                        <p class="mt-2 whitespace-pre-wrap break-words text-sm text-slate-600 dark:text-slate-300">{{ $announcement->message }}</p>
                        <p class="mt-3 text-xs font-bold text-teal-600 dark:text-teal-400">{{ $announcement->audienceLabel() }}</p>
                        <div class="mt-3 grid grid-cols-3 gap-2 border-t border-stone-200 pt-3 text-xs dark:border-slate-800">
                            <div><p class="font-black text-slate-900 dark:text-slate-100">{{ $announcement->recipient_count }}</p><p class="text-slate-500">Familias</p></div>
                            <div><p class="font-black text-emerald-600 dark:text-emerald-400">{{ $announcement->push_sent }}</p><p class="text-slate-500">Push enviados</p></div>
                            <div><p class="font-black text-rose-600 dark:text-rose-400">{{ $announcement->push_failed }}</p><p class="text-slate-500">Sin entrega</p></div>
                        </div>
                        <p class="mt-3 text-xs text-slate-500">{{ $announcement->created_at->format('d/m/Y H:i') }} · {{ $announcement->created_by_name }}</p>
                    </article>
                @empty
                    <div class="flex min-h-44 items-center justify-center rounded-xl bg-stone-50 p-5 text-center text-sm text-slate-500 dark:bg-slate-950">Aún no se han publicado avisos.</div>
                @endforelse
                {{ $schoolAnnouncements->links() }}
            </section>
        </div>
    @else
        <div class="rounded-xl bg-white p-8 text-center text-sm text-slate-500 dark:bg-slate-900">Selecciona un centro para publicar avisos.</div>
    @endif
</section>
