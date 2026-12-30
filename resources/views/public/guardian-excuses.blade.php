<section class="mt-6 space-y-4" id="excusas">
    <div class="flex flex-wrap items-center justify-between gap-4">
        <div>
            <h2 class="text-2xl font-black tracking-tight">Excusas y licencias médicas</h2>
            <p class="mt-1 text-sm text-slate-400">Revisa las excusas o selecciona las que deseas imprimir.</p>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            <span class="rounded-lg bg-amber-400/10 px-3 py-2 text-xs font-bold text-amber-300"><strong class="mr-1 text-base">{{ $pendingExcuses }}</strong> Pendientes</span>
            <span class="rounded-lg bg-emerald-400/10 px-3 py-2 text-xs font-bold text-emerald-300"><strong class="mr-1 text-base">{{ max(0, $excuses->total() - $pendingExcuses) }}</strong> Revisadas</span>
            <span class="rounded-lg bg-sky-400/10 px-3 py-2 text-xs font-bold text-sky-300"><strong class="mr-1 text-base">{{ $excuses->total() }}</strong> Total</span>
        </div>
    </div>

    <div class="overflow-hidden rounded-xl bg-slate-900 ring-1 ring-inset ring-slate-800">
        <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-800 px-4 py-3 sm:px-5">
            <div class="flex items-center gap-3"><h3 class="font-black">Excusas recibidas</h3><span class="text-xs font-semibold text-slate-400">{{ $excuses->total() }} registros</span></div>
            <form id="print-excuses-form" action="{{ route('public.early-departures.excuses.print-batch', $token) }}" method="GET" target="_blank" rel="noopener noreferrer" class="flex flex-wrap items-center gap-2">
                <span id="print-excuses-count" class="text-xs font-semibold text-slate-400" aria-live="polite">Selecciona las excusas</span>
                <button id="print-excuses-button" type="submit" disabled class="rounded-lg bg-sky-700 px-4 py-2.5 text-xs font-black text-white hover:bg-sky-600 disabled:cursor-not-allowed disabled:opacity-40">Imprimir</button>
            </form>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full min-w-[760px] text-left text-sm">
                <thead class="bg-slate-950/70 text-[11px] font-black uppercase tracking-wider text-slate-400">
                    <tr><th class="py-3 pl-5 pr-1"><input id="print-excuses-all" type="checkbox" aria-label="Seleccionar todas para imprimir" class="h-4 w-4 accent-teal-500" @disabled($excuses->isEmpty())></th><th class="px-3 py-3">Estudiante</th><th class="px-3 py-3">Tipo</th><th class="px-3 py-3">Fecha</th><th class="px-3 py-3">Estado</th><th class="px-5 py-3 text-right">Acciones</th></tr>
                </thead>
                <tbody class="divide-y divide-slate-800">
                    @forelse($excuses as $excuse)
                        <tr class="transition hover:bg-slate-800/50">
                            <td class="py-3 pl-5 pr-1"><input type="checkbox" name="excuse_ids[]" value="{{ $excuse->id }}" form="print-excuses-form" data-print-excuse class="h-4 w-4 accent-teal-500" aria-label="Seleccionar excusa de {{ $excuse->student->nombre }} {{ $excuse->student->apellido }} para imprimir"></td>
                            <td class="px-3 py-3">
                                <div class="flex items-center gap-3">
                                    <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-teal-400/10 text-sm font-black text-teal-300">{{ Str::upper(Str::substr($excuse->student->nombre, 0, 1).Str::substr($excuse->student->apellido, 0, 1)) }}</span>
                                    <div><p class="font-black text-white">{{ $excuse->student->nombre }} {{ $excuse->student->apellido }}</p><p class="mt-0.5 text-xs text-slate-400">{{ $excuse->student->curso }}</p></div>
                                </div>
                            </td>
                            <td class="px-3 py-3"><span class="rounded-lg bg-sky-400/10 px-2.5 py-1.5 text-xs font-bold text-sky-300">{{ $excuse->type === 'medical' ? 'Licencia médica' : 'Excusa' }}</span></td>
                            <td class="px-3 py-3"><p class="font-bold text-slate-200">{{ $excuse->starts_on->format('d/m/Y') }}</p>@if($excuse->ends_on && !$excuse->ends_on->eq($excuse->starts_on))<p class="text-xs text-slate-400">al {{ $excuse->ends_on->format('d/m/Y') }}</p>@endif</td>
                            <td class="px-3 py-3">
                                <span class="inline-flex items-center gap-1.5 rounded-full px-2.5 py-1.5 text-xs font-black {{ $excuse->status === 'approved' ? 'bg-emerald-400/10 text-emerald-300' : ($excuse->status === 'rejected' ? 'bg-rose-400/10 text-rose-300' : 'bg-amber-400/10 text-amber-300') }}">
                                    <span class="h-1.5 w-1.5 rounded-full bg-current"></span>{{ ['pending'=>'Pendiente','approved'=>'Aprobada','rejected'=>'Rechazada'][$excuse->status] }}
                                </span>
                            </td>
                            <td class="px-5 py-3">
                                <div class="flex justify-end gap-2">
                                    <button type="button" data-open-dialog="excuse-{{ $excuse->id }}" class="rounded-lg bg-teal-700 px-3 py-2 text-xs font-black text-white hover:bg-teal-600">{{ $excuse->status === 'pending' ? 'Revisar' : 'Ver detalle' }}</button>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="py-12 text-center text-sm text-slate-400">No hay excusas recibidas.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($excuses->hasPages())<div class="border-t border-slate-800 p-4">{{ $excuses->links() }}</div>@endif
    </div>

    @foreach($excuses as $excuse)
        <dialog id="excuse-{{ $excuse->id }}" aria-labelledby="excuse-title-{{ $excuse->id }}" class="m-auto max-h-[90vh] w-[min(960px,94vw)] overflow-y-auto rounded-2xl border border-slate-700 bg-slate-900 p-0 text-slate-100 shadow-2xl backdrop:bg-slate-950/80">
            <header class="sticky top-0 z-10 flex flex-wrap items-center justify-between gap-3 border-b border-slate-800 bg-slate-900 px-4 py-4 sm:px-5">
                <div class="flex min-w-0 items-center gap-3">
                    <span class="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl bg-teal-400/10 text-base font-black text-teal-300">{{ Str::upper(Str::substr($excuse->student->nombre, 0, 1).Str::substr($excuse->student->apellido, 0, 1)) }}</span>
                    <div class="min-w-0"><p class="text-[10px] font-black uppercase tracking-wider text-teal-400">{{ $excuse->type === 'medical' ? 'Licencia médica' : 'Excusa' }} · {{ ['pending'=>'Pendiente','approved'=>'Aprobada','rejected'=>'Rechazada'][$excuse->status] }}</p><h3 id="excuse-title-{{ $excuse->id }}" class="mt-1 text-lg font-black text-white">{{ $excuse->student->nombre }} {{ $excuse->student->apellido }}</h3><p class="text-xs text-slate-400">{{ $excuse->student->curso }} · Tutor: {{ $excuse->guardian->name }}</p></div>
                </div>
                <div class="flex items-center gap-2">
                    <button type="button" data-close-dialog aria-label="Cerrar" class="rounded-lg px-3 py-1 text-2xl text-slate-400 hover:bg-slate-800 hover:text-white">×</button>
                </div>
            </header>
                <div class="grid gap-4 p-4 sm:p-5 lg:grid-cols-[minmax(0,1fr)_minmax(0,0.85fr)]">
                    <div class="min-w-0 space-y-4">
                        <div class="flex flex-wrap gap-x-6 gap-y-2">
                            <div><p class="text-[10px] font-black uppercase tracking-wider text-slate-500">Fecha de ausencia</p><p class="mt-1 text-sm font-black text-slate-200">{{ $excuse->starts_on->format('d/m/Y') }} @if($excuse->ends_on && !$excuse->ends_on->eq($excuse->starts_on)) al {{ $excuse->ends_on->format('d/m/Y') }} @endif</p></div>
                            <div><p class="text-[10px] font-black uppercase tracking-wider text-slate-500">Recibida</p><p class="mt-1 text-sm font-semibold text-slate-300">{{ $excuse->created_at->format('d/m/Y H:i') }}</p></div>
                        </div>
                        <div class="rounded-xl bg-slate-950/60 p-4 ring-1 ring-inset ring-slate-800">
                            <h4 class="text-xs font-black uppercase tracking-wider text-teal-400">Motivo de la excusa</h4>
                            <p class="mt-2 whitespace-pre-wrap break-words text-sm leading-relaxed text-slate-200">{{ $excuse->message }}</p>
                        </div>
                        <div class="rounded-xl bg-slate-950/60 p-4 ring-1 ring-inset ring-slate-800">
                            <div class="flex items-center justify-between gap-2">
                                <h4 class="text-xs font-black uppercase tracking-wider text-teal-400">Nota de voz del tutor</h4>
                                <span class="rounded-full bg-teal-400/10 px-2 py-1 text-[10px] font-bold text-teal-300">Audio adjunto</span>
                            </div>
                            <audio class="mt-3 block w-full" controls preload="none" src="{{ route('public.early-departures.excuses.audio', [$token, $excuse]) }}"></audio>
                        </div>
                        @if($excuse->certificate_path)
                            <div class="rounded-xl bg-slate-950/60 p-4 ring-1 ring-inset ring-slate-800">
                                <h4 class="mb-3 text-xs font-black uppercase tracking-wider text-teal-400">Licencia médica adjunta</h4>
                                <a href="{{ route('public.early-departures.excuses.certificate', [$token, $excuse]) }}" target="_blank" rel="noopener noreferrer" class="block">
                                    <img src="{{ route('public.early-departures.excuses.certificate', [$token, $excuse]) }}" loading="lazy" class="max-h-64 w-full rounded-lg object-contain" alt="Licencia médica adjunta">
                                    <span class="mt-2 block text-xs font-bold text-teal-300">Abrir imagen completa</span>
                                </a>
                            </div>
                        @elseif($excuse->type === 'medical')
                            <p class="rounded-lg bg-amber-400/10 p-3 text-xs font-bold text-amber-300">Excusa anterior sin imagen de licencia adjunta.</p>
                        @endif
                    </div>
                    <div class="min-w-0 rounded-xl bg-slate-950/60 p-4 ring-1 ring-inset ring-slate-800 sm:p-5">
                        @if($excuse->status === 'pending')
                            <h4 class="text-base font-black">Validar excusa</h4>
                            <p class="mt-1 text-xs leading-relaxed text-slate-400">La ausencia se justifica después de tu aprobación.</p>
                            <form action="{{ route('public.early-departures.excuses.review', [$token, $excuse]) }}" method="POST" class="mt-4 space-y-4">
                                @csrf
                                <div class="rounded-lg bg-slate-900 px-3 py-3 ring-1 ring-inset ring-slate-800">
                                    <p class="text-[10px] font-black uppercase tracking-wider text-slate-400">Responsable</p>
                                    <p class="mt-1 break-words text-sm font-bold text-slate-200">{{ $responsibleName }}</p>
                                    <p class="mt-1 text-xs text-teal-400">Registrado automáticamente por el sistema</p>
                                </div>
                                @if($excuse->type === 'medical')
                                    <label class="block text-xs font-black text-slate-300">Días de licencia
                                        <input name="license_days" type="number" min="1" max="365" value="1" class="mt-2 w-full rounded-lg border border-slate-700 bg-slate-900 px-3 py-3 text-sm font-medium text-white outline-none focus:border-teal-500">
                                        <span class="mt-1 block font-normal text-slate-500">Desde la fecha de inicio indicada.</span>
                                    </label>
                                @endif
                                <label class="block text-xs font-black text-slate-300">Observación <span class="font-normal text-slate-500">(opcional)</span>
                                    <textarea name="review_note" maxlength="1000" rows="3" placeholder="Añade una observación para la familia" class="mt-2 w-full resize-y rounded-lg border border-slate-700 bg-slate-900 px-3 py-3 text-sm font-medium text-white outline-none focus:border-teal-500 focus:ring-2 focus:ring-teal-500/20"></textarea>
                                </label>
                                <div class="grid grid-cols-2 gap-2 border-t border-slate-800 pt-4">
                                    <button name="decision" value="approved" class="rounded-lg bg-emerald-600 px-3 py-3 text-sm font-black text-white transition hover:bg-emerald-500">Aprobar</button>
                                    <button name="decision" value="rejected" class="rounded-lg bg-rose-400/10 px-3 py-3 text-sm font-black text-rose-300 ring-1 ring-inset ring-rose-800 transition hover:bg-rose-400/20">Rechazar</button>
                                </div>
                            </form>
                        @else
                            <h4 class="text-base font-black">Resultado de revisión</h4>
                            <p class="mt-3 text-[10px] font-black uppercase tracking-wider text-slate-500">Responsable</p>
                            <p class="mt-1 text-sm font-bold">{{ $excuse->reviewer_name }}</p>
                            <p class="mt-1 text-xs text-slate-400">{{ $excuse->reviewed_at?->format('d/m/Y H:i') }}</p>
                            @if($excuse->review_note)
                                <p class="mt-3 text-[10px] font-black uppercase tracking-wider text-slate-500">Observación</p>
                                <p class="mt-1 whitespace-pre-wrap text-sm text-slate-300">{{ $excuse->review_note }}</p>
                            @endif
                        @endif
                    </div>
                </div>
        </dialog>
    @endforeach
</section>
<script>
    (() => {
        const selectAll = document.getElementById('print-excuses-all');
        const boxes = Array.from(document.querySelectorAll('[data-print-excuse]'));
        const button = document.getElementById('print-excuses-button');
        const label = document.getElementById('print-excuses-count');

        function refreshPrintSelection() {
            const selected = boxes.filter(box => box.checked).length;
            button.disabled = selected === 0;
            selectAll.checked = boxes.length > 0 && selected === boxes.length;
            selectAll.indeterminate = selected > 0 && selected < boxes.length;
            const sheets = Math.ceil(selected / 2);
            label.textContent = selected === 0 ? 'Selecciona las excusas' : selected === 1 ? '1 excusa · 2 copias' : selected + ' excusas · ' + sheets + (sheets === 1 ? ' hoja' : ' hojas');
        }

        selectAll.addEventListener('change', () => {
            boxes.forEach(box => { box.checked = selectAll.checked; });
            refreshPrintSelection();
        });
        boxes.forEach(box => box.addEventListener('change', refreshPrintSelection));
        refreshPrintSelection();
    })();
</script>
