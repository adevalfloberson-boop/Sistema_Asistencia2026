<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex,nofollow">
    <meta name="referrer" content="no-referrer">
    <title>Impresión de excusas · {{ $school->name }}</title>
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; background: #e2e8f0; color: #111; font-family: Arial, Helvetica, sans-serif; font-size: 12pt; line-height: 1.5; }
        .toolbar { display: flex; flex-wrap: wrap; justify-content: center; align-items: center; gap: 12px; padding: 15px; background: #0f172a; color: white; }
        .toolbar button, .toolbar a { background: #0f766e; border: 0; color: white; border-radius: 7px; padding: 9px 16px; text-decoration: none; font: 600 14px Arial,sans-serif; cursor: pointer; }
        .toolbar a { background: #334155; }
        .toolbar span { font-size: 13px; color: #cbd5e1; }
        .paper { background: white; max-width: 8.5in; min-height: 11in; margin: 24px auto; padding: .45in .5in; box-shadow: 0 5px 25px #0f172a24; }
        .excuse-copy { min-height: 4.98in; padding: .08in 0 .12in; break-inside: avoid; }
        .excuse-copy + .excuse-copy { border-top: 1px dashed #999; padding-top: .22in; }
        .letterhead { display: flex; justify-content: space-between; align-items: flex-start; gap: 16px; margin-bottom: 24px; }
        .school { max-width: 65%; text-align: center; }
        .school img { display: block; height: 55px; max-width: 130px; object-fit: contain; margin: 0 auto 4px; }
        .school h1 { font-size: 15pt; margin: 0; line-height: 1.2; text-decoration: underline; }
        .school p { margin: 2px 0 0; font-size: 9pt; }
        .date { font-size: 11pt; text-align: right; margin: 10px 0 0; }
        .title { font-size: 14pt; text-align: center; text-transform: uppercase; margin: 0 0 14px; }
        .letter-body { margin: 0 0 12px; line-height: 1.65; }
        .reason { margin: 5px 0 12px; white-space: pre-wrap; overflow-wrap: anywhere; }
        .reference { margin: 12px 0 0; font-size: 9pt; color: #444; }
        .signature-row { display: flex; align-items: flex-start; justify-content: space-between; gap: 30px; margin-top: 48px; break-inside: avoid; }
        .signature, .seal { flex: 1; min-width: 0; max-width: 245px; border-top: 1px solid #111; padding-top: 4px; text-align: center; font-size: 10.5pt; }
        .signature strong { display: block; }
        @media screen and (max-width: 650px) {
            .paper { margin: 0 auto 12px; padding: 24px; min-height: 0; }
            .excuse-copy { min-height: 0; padding-bottom: 24px; }
            .letterhead { display: block; }
            .school { max-width: 100%; }
            .date { margin-top: 18px; }
            .signature-row { gap: 12px; }
            .signature { min-width: 0; flex: 1; max-width: none; }
        }
        @page { size: letter portrait; margin: .45in .5in; }
        @media print {
            body { background: white; }
            .toolbar { display: none !important; }
            .paper { margin: 0; padding: 0; min-height: 0; max-width: none; box-shadow: none; break-after: page; }
            .paper:last-child { break-after: auto; }
            .excuse-copy { min-height: 4.98in; }
            .letterhead { display: flex; }
            .school { max-width: 65%; }
            .date { margin-top: 10px; }
        }
    </style>
</head>
<body>
    <div class="toolbar">
        <a href="{{ route('public.early-departures.show', ['token' => $token, 'tab' => 'excusas']) }}">Volver a las excusas</a>
        <button type="button" onclick="window.print()">Imprimir / Guardar PDF</button>
        <span>{{ $printSheets->count() }} {{ $printSheets->count() === 1 ? 'hoja' : 'hojas' }} carta · 2 excusas por hoja</span>
    </div>
    @foreach($printSheets as $sheet)
    <main class="paper">
        @foreach($sheet as $excuse)
        <article class="excuse-copy">
        <header class="letterhead">
            <div class="school">
                @if($school->logo_path)
                    <img src="{{ str_contains($school->logo_path, '://') ? $school->logo_path : asset('storage/'.$school->logo_path) }}" alt="Logo de {{ $school->name }}">
                @endif
                <h1>{{ $school->name }}</h1>
                @if($school->address)<p>{{ $school->address }}</p>@endif
                @if($school->phone)<p>Tel. {{ $school->phone }}</p>@endif
            </div>
            <p class="date">{{ ($excuse->reviewed_at ?? now())->locale('es')->isoFormat('D [de] MMMM [de] YYYY') }}</p>
        </header>

        <h2 class="title">{{ $excuse->type === 'medical' ? 'Excusa por licencia médica' : 'Excusa de asistencia' }}</h2>
        <p class="letter-body">
            Por medio de la presente, se {{ $excuse->status === 'approved' ? 'justifica la' : 'comunica la excusa por la' }} ausencia del estudiante
            <strong>{{ $excuse->student->nombre }} {{ $excuse->student->apellido }}</strong>,
            del curso <strong>{{ $excuse->student->course?->name ?? $excuse->student->curso }}</strong>,
            correspondiente al <strong>{{ $excuse->starts_on->locale('es')->isoFormat('D [de] MMMM [de] YYYY') }}@if($excuse->ends_on && !$excuse->ends_on->eq($excuse->starts_on)) al {{ $excuse->ends_on->locale('es')->isoFormat('D [de] MMMM [de] YYYY') }}@endif</strong>.
        </p>

        <p><strong>Motivo de la excusa</strong></p>
        <p class="reason">{{ $excuse->message }}</p>
        @if($excuse->review_note)
            <p><strong>Observación del encargado</strong></p>
            <p class="reason">{{ $excuse->review_note }}</p>
        @endif

        <div class="signature-row">
            <div class="signature">
                @if($excuse->status === 'approved')<strong>{{ $excuse->reviewer_name }}</strong>@endif
                Firma del encargado del centro
            </div>
            <div class="seal">Sello del centro</div>
        </div>
        <p class="reference">Registro de excusa n.º {{ str_pad((string) $excuse->id, 6, '0', STR_PAD_LEFT) }}</p>
        </article>
        @endforeach
    </main>
    @endforeach
</body>
</html>
