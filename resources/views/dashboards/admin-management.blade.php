@php
    $fieldClass = 'w-full rounded-xl border border-stone-200 bg-stone-50 px-3 py-3 text-sm outline-none transition focus:border-teal-500 focus:ring-4 focus:ring-teal-500/10 dark:border-slate-700 dark:bg-slate-950';
    $cardClass = 'scroll-mt-32 overflow-hidden rounded-2xl border border-stone-200 bg-white shadow-sm dark:border-slate-800 dark:bg-slate-900';
@endphp

@if ($activePage === 'students' && ! $isSuperadmin)
    @include('dashboards.students-console')
@endif

@if ($activePage === 'students' && $isSuperadmin)
<section id="students" class="{{ $cardClass }}">
    <div class="border-b border-stone-100 px-5 py-5 sm:px-6 dark:border-slate-800">
        <p class="text-xs font-black uppercase tracking-[.18em] text-teal-700 dark:text-teal-300">Comunidad educativa</p>
        <h2 class="mt-1 text-xl font-black">Registrar estudiante</h2>
        <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">Matrícula, número de lista, curso y vínculo biométrico en un solo perfil.</p>
    </div>
    <form class="grid gap-4 p-5 sm:grid-cols-2 xl:grid-cols-4 sm:p-6" action="{{ route('students.store') }}" method="POST">
        @csrf
        <label class="text-sm font-bold"><span class="mb-2 block">Escuela</span><select class="{{ $fieldClass }}" name="school_id" required>@foreach ($schools as $school)<option value="{{ $school->id }}">{{ $school->name }}</option>@endforeach</select></label>
        <label class="text-sm font-bold"><span class="mb-2 block">Curso</span><select class="{{ $fieldClass }}" name="course_id" required><option value="">Seleccionar</option>@foreach ($allCourses->where('is_active', true) as $course)<option value="{{ $course->id }}">{{ $course->school?->short_name ?? $course->school?->code }} · {{ $course->name }}</option>@endforeach</select></label>
        @foreach ([['matricula', 'Matrícula', '2026-001'], ['numero_lista', 'N.º de lista', '1'], ['nombre', 'Nombre', 'Nombre'], ['apellido', 'Apellido', 'Apellido'], ['id_lector', 'ID biométrico', '1001']] as [$name, $label, $placeholder])
            <label class="text-sm font-bold"><span class="mb-2 block">{{ $label }}</span><input class="{{ $fieldClass }}" name="{{ $name }}" {{ $name === 'numero_lista' ? 'type=number min=1 max=999' : '' }} required value="{{ old($name) }}" placeholder="{{ $placeholder }}"></label>
        @endforeach
        <div class="flex items-end"><button class="w-full rounded-xl bg-slate-900 px-5 py-3 text-sm font-black text-white hover:bg-slate-700 dark:bg-amber-300 dark:text-teal-950" type="submit">Guardar estudiante</button></div>
    </form>
    <div class="overflow-x-auto border-t border-stone-100 dark:border-slate-800">
        <table class="w-full min-w-[920px] text-left text-sm"><thead class="bg-stone-50 text-xs uppercase tracking-wider text-slate-500 dark:bg-slate-950"><tr><th class="px-5 py-3">Lista</th><th class="px-5 py-3">Estudiante</th><th class="px-5 py-3">Matrícula</th><th class="px-5 py-3">Área / curso</th><th class="px-5 py-3">ID lector</th><th class="px-5 py-3">Acciones</th></tr></thead>
        <tbody class="divide-y divide-stone-100 dark:divide-slate-800">@forelse ($students as $student)<tr><td class="px-5 py-4 font-black">{{ $student->numero_lista ?? '—' }}</td><td class="px-5 py-4 font-bold">{{ $student->nombre }} {{ $student->apellido }}</td><td class="px-5 py-4 font-mono text-xs">{{ $student->matricula }}</td><td class="px-5 py-4">{{ $student->area ?: 'General' }} · {{ $student->curso }}{{ $student->seccion ? ' / '.$student->seccion : '' }}</td><td class="px-5 py-4 font-mono">{{ $student->id_lector }}</td><td class="px-5 py-4"><details><summary class="cursor-pointer font-black text-teal-700 dark:text-teal-300">Editar</summary><form class="mt-3 grid w-[34rem] grid-cols-2 gap-2" action="{{ route('students.update', $student) }}" method="POST">@csrf @method('PUT')<input type="hidden" name="school_id" value="{{ $student->school_id }}"><select class="{{ $fieldClass }}" name="course_id">@foreach ($allCourses->where('school_id', $student->school_id) as $course)<option value="{{ $course->id }}" @selected($student->course_id === $course->id)>{{ $course->name }}</option>@endforeach</select><input class="{{ $fieldClass }}" name="matricula" value="{{ $student->matricula }}"><input class="{{ $fieldClass }}" name="numero_lista" type="number" min="1" max="999" value="{{ $student->numero_lista }}"><input class="{{ $fieldClass }}" name="nombre" value="{{ $student->nombre }}"><input class="{{ $fieldClass }}" name="apellido" value="{{ $student->apellido }}"><input class="{{ $fieldClass }}" name="id_lector" value="{{ $student->id_lector }}"><button class="rounded-xl bg-teal-700 px-4 py-2 font-black text-white" type="submit">Actualizar</button></form><form class="mt-2" action="{{ route('students.destroy', $student) }}" method="POST">@csrf @method('DELETE')<button class="text-xs font-black text-rose-600" type="submit">Desactivar estudiante</button></form></details></td></tr>@empty<tr><td class="px-5 py-10 text-center text-slate-500" colspan="6">No hay estudiantes registrados.</td></tr>@endforelse</tbody></table>
    </div>
</section>
@endif

@if ($activePage === 'courses')
<section id="courses" class="{{ $cardClass }}">
    <div class="border-b border-stone-100 px-5 py-5 sm:px-6 dark:border-slate-800"><p class="text-xs font-black uppercase tracking-[.18em] text-teal-700 dark:text-teal-300">Organización académica</p><h2 class="mt-1 text-xl font-black">Cursos, áreas y secciones</h2></div>
    <form class="grid gap-4 p-5 sm:grid-cols-2 xl:grid-cols-4 sm:p-6" action="{{ route('courses.store') }}" method="POST">@csrf
        <label class="text-sm font-bold"><span class="mb-2 block">Escuela</span><select class="{{ $fieldClass }}" name="school_id" required>@foreach ($schools as $school)<option value="{{ $school->id }}">{{ $school->name }}</option>@endforeach</select></label>
        @foreach ([['code', 'Código', '1A-2026'], ['name', 'Nombre', '1.º A'], ['grade', 'Grado', 'Primero'], ['area', 'Área', 'Primaria'], ['section', 'Sección', 'A'], ['shift', 'Tanda', 'Matutina']] as [$name, $label, $placeholder])<label class="text-sm font-bold"><span class="mb-2 block">{{ $label }}</span><input class="{{ $fieldClass }}" name="{{ $name }}" {{ in_array($name, ['code', 'name'], true) ? 'required' : '' }} placeholder="{{ $placeholder }}"></label>@endforeach
        <div class="flex items-end"><button class="w-full rounded-xl bg-teal-700 px-5 py-3 text-sm font-black text-white" type="submit">Crear curso</button></div>
    </form>
    <div class="grid gap-3 border-t border-stone-100 p-5 md:grid-cols-2 xl:grid-cols-3 dark:border-slate-800">@forelse ($allCourses as $course)<article class="rounded-xl border border-stone-200 p-4 dark:border-slate-700"><div class="flex justify-between gap-3"><div><p class="font-black">{{ $course->name }}</p><p class="mt-1 text-xs text-slate-500">{{ $course->school?->name }} · {{ $course->students_count }} alumnos</p></div><span class="text-xs font-bold {{ $course->is_active ? 'text-emerald-600' : 'text-slate-400' }}">{{ $course->is_active ? 'Activo' : 'Inactivo' }}</span></div><p class="mt-3 text-sm">{{ $course->area ?: 'Área general' }} · {{ $course->grade ?: 'Sin grado' }} · Sección {{ $course->section ?: '—' }} · {{ $course->shift ?: 'Sin tanda' }}</p><div class="mt-3 flex items-center gap-3">@if ($course->is_active)<form action="{{ route('courses.destroy', $course) }}" method="POST">@csrf @method('DELETE')<button class="text-xs font-black text-rose-600" type="submit">Desactivar curso</button></form>@else<form action="{{ route('courses.activate', $course) }}" method="POST">@csrf @method('PATCH')<button class="rounded-lg bg-emerald-600 px-3 py-2 text-xs font-black text-white" type="submit">Activar curso</button></form>@endif<details><summary class="cursor-pointer text-xs font-black text-teal-700 dark:text-teal-300">Editar curso</summary><form class="mt-3 grid grid-cols-2 gap-2" action="{{ route('courses.update', $course) }}" method="POST">@csrf @method('PUT')<input type="hidden" name="school_id" value="{{ $course->school_id }}">@foreach (['code', 'name', 'grade', 'area', 'section', 'shift'] as $name)<input class="{{ $fieldClass }}" name="{{ $name }}" value="{{ $course->{$name} }}" placeholder="{{ ucfirst($name) }}"></input>@endforeach<button class="rounded-xl bg-teal-700 px-4 py-2 text-sm font-black text-white" type="submit">Guardar</button></form></details></div></article>@empty<p class="text-sm text-slate-500">No hay cursos registrados.</p>@endforelse</div>
</section>
@endif

@if ($activePage === 'teachers')
<section id="teachers" class="{{ $cardClass }}">
    <div class="border-b border-stone-100 px-5 py-5 sm:px-6 dark:border-slate-800"><p class="text-xs font-black uppercase tracking-[.18em] text-teal-700 dark:text-teal-300">Equipo del centro</p><h2 class="mt-1 text-xl font-black">Usuarios, roles y cursos</h2></div>
    <form class="grid gap-4 p-5 sm:grid-cols-2 xl:grid-cols-4 sm:p-6" action="{{ route('teachers.store') }}" method="POST">@csrf
        <label class="text-sm font-bold"><span class="mb-2 block">Escuela</span><select class="{{ $fieldClass }}" name="school_id" required>@foreach ($schools as $school)<option value="{{ $school->id }}">{{ $school->name }}</option>@endforeach</select></label>
        <label class="text-sm font-bold"><span class="mb-2 block">Rol</span><select class="{{ $fieldClass }}" name="role"><option value="teacher">Docente · pasa lista</option><option value="viewer">Visualización · solo consulta</option><option value="admin">Admin · un centro</option></select></label>
        @foreach ([['name', 'Nombre completo', 'Docente'], ['username', 'Usuario', 'docente01'], ['email', 'Correo', 'docente@escuela.edu'], ['password', 'Contraseña', '10 caracteres mínimo'], ['password_confirmation', 'Confirmar contraseña', 'Repetir contraseña']] as [$name, $label, $placeholder])<label class="text-sm font-bold"><span class="mb-2 block">{{ $label }}</span><input class="{{ $fieldClass }}" name="{{ $name }}" type="{{ str_contains($name, 'password') ? 'password' : ($name === 'email' ? 'email' : 'text') }}" required placeholder="{{ $placeholder }}"></label>@endforeach
        <fieldset class="text-sm font-bold sm:col-span-2">
            <legend class="mb-2">Cursos asignados</legend>
            <div class="grid max-h-52 gap-2 overflow-y-auto rounded-xl border border-stone-200 bg-stone-50 p-3 dark:border-slate-700 dark:bg-slate-950 sm:grid-cols-2">
                @foreach ($allCourses->where('is_active', true) as $course)
                    <label class="flex cursor-pointer items-center gap-3 rounded-lg px-3 py-2 font-semibold hover:bg-white dark:hover:bg-slate-900">
                        <input class="h-4 w-4 rounded border-stone-300 text-teal-700 focus:ring-teal-500" name="course_ids[]" type="checkbox" value="{{ $course->id }}" @checked(in_array($course->id, old('course_ids', [])))>
                        <span>{{ $course->school?->code }} · {{ $course->name }}</span>
                    </label>
                @endforeach
            </div>
            <p class="mt-2 text-xs font-normal text-slate-500">Marca uno o varios cursos.</p>
        </fieldset>
        <div class="flex items-end"><button class="w-full rounded-xl bg-slate-900 px-5 py-3 text-sm font-black text-white dark:bg-amber-300 dark:text-teal-950" type="submit">Crear docente</button></div>
    </form>
    <div class="grid gap-3 border-t border-stone-100 p-5 md:grid-cols-2 xl:grid-cols-3 dark:border-slate-800">
        @forelse ($teachers as $teacher)
            <article class="rounded-xl border border-stone-200 p-4 dark:border-slate-700">
                <div class="flex justify-between"><p class="font-black">{{ $teacher->name }}</p><span class="text-xs font-bold {{ $teacher->is_active ? 'text-emerald-600' : 'text-slate-400' }}">{{ $teacher->is_active ? 'Activo' : 'Inactivo' }}</span></div>
                <p class="mt-1 text-xs text-slate-500">{{ $teacher->username }} · {{ $teacher->email }}</p>
                <p class="mt-3 text-sm font-semibold">{{ $teacher->courses->pluck('name')->join(', ') ?: 'Sin cursos' }}</p>
                <details class="mt-3">
                    <summary class="cursor-pointer text-xs font-black text-teal-700 dark:text-teal-300">Editar docente</summary>
                    <form class="mt-3 grid grid-cols-2 gap-2" action="{{ route('teachers.update', $teacher) }}" method="POST">
                        @csrf @method('PUT')
                        <input type="hidden" name="school_id" value="{{ $teacher->school_id }}">
                        <input type="hidden" name="role" value="{{ $teacher->role }}">
                        <input class="{{ $fieldClass }}" name="name" value="{{ $teacher->name }}" required>
                        <input class="{{ $fieldClass }}" name="username" value="{{ $teacher->username }}" required>
                        <input class="{{ $fieldClass }} col-span-2" name="email" type="email" value="{{ $teacher->email }}" required>
                        <input class="{{ $fieldClass }}" name="password" type="password" placeholder="Nueva clave (opcional)">
                        <input class="{{ $fieldClass }}" name="password_confirmation" type="password" placeholder="Confirmar nueva clave">
                        <fieldset class="col-span-2">
                            <legend class="mb-2 text-sm font-bold">Cursos asignados</legend>
                            <div class="grid max-h-48 gap-2 overflow-y-auto rounded-xl border border-stone-200 bg-stone-50 p-3 dark:border-slate-700 dark:bg-slate-950 sm:grid-cols-2">
                                @foreach ($allCourses->where('school_id', $teacher->school_id)->where('is_active', true) as $course)
                                    <label class="flex cursor-pointer items-center gap-3 rounded-lg px-3 py-2 text-sm font-semibold hover:bg-white dark:hover:bg-slate-900">
                                        <input class="h-4 w-4 rounded border-stone-300 text-teal-700 focus:ring-teal-500" name="course_ids[]" type="checkbox" value="{{ $course->id }}" @checked($teacher->courses->contains($course))>
                                        <span>{{ $course->name }}</span>
                                    </label>
                                @endforeach
                            </div>
                        </fieldset>
                        <button class="rounded-xl bg-teal-700 px-4 py-2 text-sm font-black text-white" type="submit">Guardar docente</button>
                    </form>
                </details>
                @if ($teacher->is_active)<form class="mt-3" action="{{ route('teachers.destroy', $teacher) }}" method="POST">@csrf @method('DELETE')<button class="text-xs font-black text-rose-600" type="submit">Desactivar docente</button></form>@endif
            </article>
        @empty
            <p class="text-sm text-slate-500">No hay docentes registrados.</p>
        @endforelse
    </div>
</section>
@endif

@if ($activePage === 'settings' && ! $isSuperadmin)
    @include('dashboards.settings-console')
@endif

@if ($activePage === 'settings' && $isSuperadmin)
<section id="settings" class="{{ $cardClass }}">
    <div class="border-b border-stone-100 px-5 py-5 sm:px-6 dark:border-slate-800"><p class="text-xs font-black uppercase tracking-[.18em] text-teal-700 dark:text-teal-300">Reglas del plantel</p><h2 class="mt-1 text-xl font-black">Horario, tardanzas y salidas</h2><p class="mt-1 text-sm text-slate-500 dark:text-slate-400">El primer ponche es entrada. Antes de la hora programada, la salida sólo se registra para estudiantes con autorización; al llegar la hora de salida, queda habilitada para todos.</p></div>
    <div class="grid gap-4 p-5 md:grid-cols-2 xl:grid-cols-3">@foreach ($schools as $school)<form class="rounded-xl border border-stone-200 p-4 dark:border-slate-700" action="{{ route('schools.settings.update', $school) }}" method="POST">@csrf @method('PUT')<p class="font-black">{{ $school->name }}</p><div class="mt-4 grid grid-cols-2 gap-3"><label class="block text-sm font-bold"><span class="mb-2 block">Hora de entrada</span><input class="{{ $fieldClass }}" name="attendance_entry_time" type="time" required value="{{ $school->attendance_entry_time?->format('H:i') ?? '08:00' }}"></label><label class="block text-sm font-bold"><span class="mb-2 block">Hora de salida</span><input class="{{ $fieldClass }}" name="attendance_exit_time" type="time" required value="{{ $school->attendance_exit_time?->format('H:i') ?? '14:00' }}"></label></div><label class="mt-3 block text-sm font-bold"><span class="mb-2 block">Margen antes de tardanza (minutos)</span><input class="{{ $fieldClass }}" name="attendance_late_grace_minutes" type="number" min="0" max="180" required value="{{ $school->attendance_late_grace_minutes }}"></label><p class="mt-3 rounded-xl bg-stone-50 p-3 text-xs font-bold text-slate-500 dark:bg-slate-950">Las salidas antes del horario requieren autorización individual.</p><button class="mt-3 rounded-xl bg-teal-700 px-4 py-2 text-sm font-black text-white" type="submit">Guardar reglas</button></form>@endforeach</div>
</section>
@endif
