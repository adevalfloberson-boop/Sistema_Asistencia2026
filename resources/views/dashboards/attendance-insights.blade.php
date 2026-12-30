<section class="space-y-4" aria-labelledby="automatic-insights-heading">
    <div class="flex flex-wrap items-start justify-between gap-3">
        <div>
            <p class="text-[11px] font-black uppercase tracking-[.2em] text-teal-600 dark:text-teal-400">Seguimiento automático</p>
            <h2 id="automatic-insights-heading" class="mt-1 text-xl font-black">Reportes inteligentes</h2>
            <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">Indicadores de asistencia diaria generados al cierre de la jornada.</p>
        </div>
        @if($automaticInsights->isNotEmpty())
            <span class="rounded-full bg-teal-50 px-3 py-2 text-xs font-black text-teal-700 dark:bg-teal-400/10 dark:text-teal-300">Corte: {{ $automaticInsights->max('as_of')->format('d/m/Y') }} · {{ $automaticInsights->count() }} estudiantes</span>
        @else
            <span class="rounded-full bg-stone-100 px-3 py-2 text-xs font-bold text-slate-500 dark:bg-slate-800 dark:text-slate-300">Esperando el primer cierre automático</span>
        @endif
    </div>
    @if($automaticInsights->isNotEmpty() && $automaticInsights->every(fn ($insight) => $insight->metrics['month']['expected'] === 0))
        <p class="rounded-xl bg-amber-50 px-4 py-3 text-xs font-bold text-amber-800 dark:bg-amber-400/10 dark:text-amber-300">Aún no hay jornadas del mes actual con asistencia evaluable.</p>
    @endif
    <div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
        @foreach([
            ['accumulated', 'Inasistencia acumulada', 'Semana, mes y año escolar', 'text-rose-600 dark:text-rose-400', 'bg-rose-500'],
            ['consecutive', 'Ausencias y tardanzas consecutivas', 'Rachas de días lectivos', 'text-amber-600 dark:text-amber-400', 'bg-amber-500'],
            ['risk', 'Riesgo por baja asistencia', 'Porcentaje del mes actual', 'text-violet-600 dark:text-violet-400', 'bg-violet-500'],
            ['decline', 'Descenso recurrente', 'Comparación con el mes anterior', 'text-sky-600 dark:text-sky-400', 'bg-sky-500'],
        ] as [$key, $title, $description, $color, $accent])
            @php($matches = $automaticInsights->filter(fn ($insight) => in_array($key, $insight->flags, true))->sortBy(fn ($insight) => $insight->student->curso.' '.$insight->student->apellido))
            <button type="button" data-open-dialog="insight-{{ $key }}" class="relative min-h-32 overflow-hidden rounded-xl bg-white px-5 py-4 text-left shadow-sm ring-1 ring-inset ring-stone-200 transition hover:-translate-y-0.5 dark:bg-slate-900 dark:ring-slate-800">
                <span class="absolute inset-y-0 left-0 w-1 {{ $accent }}"></span>
                <span class="block min-h-8 text-xs font-black uppercase tracking-wider text-slate-500 dark:text-slate-400">{{ $title }}</span>
                <span class="mt-1 block text-4xl font-black tabular-nums {{ $color }}">{{ $matches->count() }}</span>
                <span class="mt-2 block text-xs text-slate-500 dark:text-slate-400">{{ $description }} · Ver detalle</span>
            </button>
            <dialog id="insight-{{ $key }}" class="m-auto max-h-[90vh] w-[min(960px,94vw)] overflow-y-auto rounded-2xl border border-stone-200 bg-white p-0 text-slate-900 shadow-2xl backdrop:bg-slate-950/80 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100">
                <header class="sticky top-0 flex items-start justify-between gap-3 border-b border-stone-200 bg-white p-5 dark:border-slate-800 dark:bg-slate-900">
                    <div><p class="text-xs font-black uppercase tracking-wider text-teal-600 dark:text-teal-400">Reporte automático</p><h3 class="mt-1 text-xl font-black">{{ $title }}</h3><p class="mt-1 text-sm text-slate-500">{{ $matches->count() }} estudiantes · {{ $description }}</p></div>
                    <button type="button" data-close-dialog aria-label="Cerrar" class="rounded-lg px-3 py-1 text-2xl text-slate-400 hover:bg-stone-100 dark:hover:bg-slate-800">×</button>
                </header>
                <div class="overflow-x-auto">
                    <table class="w-full min-w-[620px] text-left text-sm">
                        <thead class="bg-stone-100 text-xs uppercase text-slate-500 dark:bg-slate-950"><tr><th class="px-5 py-3">Estudiante</th><th class="px-3 py-3">Curso</th><th class="px-3 py-3">Indicador</th><th class="px-3 py-3">Corte</th></tr></thead>
                        <tbody class="divide-y divide-stone-200 dark:divide-slate-800">
                            @forelse($matches as $insight)
                                @php($metric = $insight->metrics)
                                <tr>
                                    <td class="px-5 py-3"><p class="font-black">{{ $insight->student->nombre }} {{ $insight->student->apellido }}</p><p class="text-xs text-slate-500">{{ $insight->school->name }}</p></td>
                                    <td class="px-3 py-3 font-semibold">{{ $insight->student->curso }}</td>
                                    <td class="px-3 py-3">
                                        @if($key === 'accumulated')
                                            @foreach(['week' => 'Semana', 'month' => 'Mes', 'year' => 'Año'] as $period => $label)
                                                <span class="mr-1 inline-flex rounded-lg px-2 py-1 text-xs font-bold {{ in_array($period, $metric['accumulated_periods'], true) ? 'bg-rose-100 text-rose-700 dark:bg-rose-400/10 dark:text-rose-300' : 'bg-stone-100 text-slate-500 dark:bg-slate-800 dark:text-slate-300' }}">{{ $label }} {{ $metric[$period]['absent'] }}</span>
                                            @endforeach
                                        @elseif($key === 'consecutive')
                                            <p class="font-black {{ $color }}">{{ $metric['streak']['days'] }} {{ $metric['streak']['type'] === 'absent' ? 'ausencias' : 'tardanzas' }} consecutivas</p>
                                            <p class="text-xs text-slate-500">Desde {{ \Carbon\Carbon::parse($metric['streak']['starts_on'])->format('d/m/Y') }}</p>
                                        @elseif($key === 'risk')
                                            <p class="font-black {{ $color }}">{{ number_format($metric['month']['percentage'], 1) }}%</p><p class="text-xs text-slate-500">{{ $metric['month']['present'] + $metric['month']['late'] }}/{{ $metric['month']['expected'] }} días · límite {{ $metric['thresholds']['risk_percentage'] }}%</p>
                                        @else
                                            <p class="font-black {{ $color }}">{{ number_format($metric['previous_month']['percentage'], 1) }}% → {{ number_format($metric['month']['percentage'], 1) }}%</p><p class="text-xs text-slate-500">Caída de {{ number_format($metric['decline_points'], 1) }} puntos porcentuales</p>
                                        @endif
                                    </td>
                                    <td class="px-3 py-3 text-xs text-slate-500">{{ $insight->as_of->format('d/m/Y') }}</td>
                                </tr>
                            @empty
                                <tr><td colspan="4" class="p-10 text-center text-sm text-slate-500">No se detectaron estudiantes con este indicador.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
                @if($key === 'consecutive' && $automaticInsightAlerts->isNotEmpty())
                    <div class="border-t border-stone-200 p-4 dark:border-slate-800">
                        <h4 class="font-black">Avisos generados en los últimos 30 días</h4>
                        <div class="mt-3 divide-y divide-stone-200 dark:divide-slate-800">
                            @foreach($automaticInsightAlerts as $alert)
                                <div class="flex flex-wrap items-center justify-between gap-2 py-3">
                                    <div><p class="text-sm font-black">{{ $alert->student->nombre }} {{ $alert->student->apellido }}</p><p class="text-xs text-slate-500">{{ $alert->student->curso }} · {{ $alert->label() }} · {{ $alert->days }} días</p></div>
                                    <span class="text-xs text-slate-500">{{ $alert->starts_on->format('d/m/Y') }} – {{ $alert->last_seen_on->format('d/m/Y') }} · {{ $alert->resolved_on ? 'Finalizada' : 'Activa' }}</span>
                                </div>
                            @endforeach
                        </div>
                    </div>
                @endif
            </dialog>
        @endforeach
    </div>
    @if($insightSchool && $canManageSchool)
        @php($insightSettings = $insightSchool->insightSettings())
        <details class="rounded-xl border border-stone-200 bg-white shadow-sm dark:border-slate-800 dark:bg-slate-900">
            <summary class="cursor-pointer px-5 py-4 text-sm font-black">Configurar indicadores de {{ $insightSchool->name }}</summary>
            <form method="POST" action="{{ route('schools.attendance-insights.update', $insightSchool) }}" class="grid gap-4 border-t border-stone-200 p-5 sm:grid-cols-2 xl:grid-cols-4 dark:border-slate-800">
                @csrf @method('PUT')
                @foreach([
                    ['weekly_absences', 'Más de X ausencias por semana', 0, 5],
                    ['monthly_absences', 'Más de X ausencias por mes', 0, 31],
                    ['yearly_absences', 'Más de X ausencias por año', 0, 365],
                    ['consecutive_days', 'Días consecutivos para alertar', 2, 30],
                    ['risk_percentage', 'Asistencia inferior a (%)', 1, 100],
                    ['decline_points', 'Caída mínima (puntos porcentuales)', 1, 100],
                ] as [$name, $label, $min, $max])
                    <label class="text-xs font-bold text-slate-500">{{ $label }}<input required type="number" name="{{ $name }}" min="{{ $min }}" max="{{ $max }}" value="{{ old($name, $insightSettings[$name]) }}" class="mt-2 w-full rounded-xl border border-stone-200 bg-stone-50 px-3 py-3 text-sm font-black dark:border-slate-700 dark:bg-slate-950 dark:text-slate-100"></label>
                @endforeach
                <label class="text-xs font-bold text-slate-500">Mes de inicio del año escolar
                    <select name="school_year_start_month" class="mt-2 w-full rounded-xl border border-stone-200 bg-stone-50 px-3 py-3 text-sm font-black dark:border-slate-700 dark:bg-slate-950 dark:text-slate-100">
                        @foreach(range(1, 12) as $month)<option value="{{ $month }}" @selected($insightSettings['school_year_start_month'] === $month)>{{ \Carbon\Carbon::create(2000, $month, 1)->locale('es')->isoFormat('MMMM') }}</option>@endforeach
                    </select>
                </label>
                <div class="flex items-end"><button class="w-full rounded-xl bg-teal-700 px-4 py-3 text-sm font-black text-white" type="submit">Guardar configuración</button></div>
            </form>
        </details>
    @endif
    <p class="text-xs leading-relaxed text-slate-500">Se excluyen los días no lectivos, pasantías, excepciones individuales y ausencias con excusa aprobada. Los días sin entradas confirmadas del centro quedan fuera del cálculo. Las rachas nuevas generan un aviso en la aplicación familiar.</p>
</section>
