<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#0f766e">
    <meta name="robots" content="noindex,nofollow">
    <title>Excusas y licencias · Familias</title>
    @vite(['resources/css/app.css','resources/js/app.js'])
</head>
<body class="min-h-screen bg-stone-100 text-slate-900 dark:bg-slate-950 dark:text-slate-100">
<main class="mx-auto max-w-2xl space-y-5 p-4 pb-12">
    <header class="rounded-3xl bg-gradient-to-br from-teal-950 to-emerald-700 p-6 text-white">
        <a href="{{ route('families.dashboard') }}" class="text-sm font-bold text-emerald-100">← Mi familia</a>
        <h1 class="mt-4 text-2xl font-black">Excusas y licencias médicas</h1>
        <p class="mt-2 text-sm text-emerald-100">Envía el motivo y una nota de voz para revisión del centro.</p>
    </header>
    @if(session('success'))<p class="rounded-xl bg-emerald-100 p-4 text-emerald-900">{{ session('success') }}</p>@endif
    @if($errors->any())<ul class="rounded-xl bg-rose-100 p-4 text-rose-900">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>@endif
    <form action="{{ route('families.excuses.store') }}" method="POST" enctype="multipart/form-data" class="space-y-4 rounded-3xl bg-white p-5 shadow-sm dark:bg-slate-900">
        @csrf
        <h2 class="text-lg font-black">Nueva excusa</h2>
        <label class="block text-sm font-bold">Estudiante
            <select name="student_id" required class="mt-2 w-full rounded-xl border border-slate-300 bg-transparent p-3 dark:bg-slate-950 dark:border-slate-700">
                <option value="">Selecciona un estudiante</option>
                @foreach($students as $student)<option value="{{ $student->id }}" @selected(old('student_id', request('student')) == $student->id)>{{ $student->nombre }} {{ $student->apellido }}</option>@endforeach
            </select>
        </label>
        <label class="block text-sm font-bold">Tipo de excusa
            <select id="excuse-type" name="type" class="mt-2 w-full rounded-xl border border-slate-300 bg-transparent p-3 dark:bg-slate-950 dark:border-slate-700">
                <option value="ordinary" @selected(old('type') === 'ordinary')>Excusa</option>
                <option value="medical" @selected(old('type') === 'medical')>Licencia médica</option>
            </select>
        </label>
        <div id="certificate-section" class="space-y-3 rounded-xl border border-slate-300 p-4 dark:border-slate-700" @if(old('type') !== 'medical') hidden @endif>
            <label for="certificate" class="block text-sm font-bold">Imagen de la licencia médica (obligatoria)</label>
            <p class="text-xs text-slate-500">Toma una foto legible del documento o selecciona una imagen JPG, PNG o WebP de hasta 2 MB.</p>
            <input id="certificate" name="certificate" type="file" accept="image/jpeg,image/png,image/webp" @required(old('type') === 'medical') @disabled(old('type') !== 'medical') class="block w-full text-sm">
            <p id="certificate-status" class="text-xs text-slate-500" role="status"></p>
            <img id="certificate-preview" class="hidden max-h-64 w-full rounded-lg object-contain" alt="Vista previa de la licencia médica">
        </div>
        <label class="block text-sm font-bold">Fecha de inicio
            <input name="starts_on" type="date" required value="{{ old('starts_on', today()->toDateString()) }}" class="mt-2 w-full rounded-xl border border-slate-300 bg-transparent p-3 dark:border-slate-700">
        </label>
        <label class="block text-sm font-bold">Motivo escrito
            <textarea name="message" required maxlength="2000" rows="4" class="mt-2 w-full rounded-xl border border-slate-300 bg-transparent p-3 dark:border-slate-700">{{ old('message') }}</textarea>
        </label>
        <div class="space-y-3 rounded-xl border border-slate-300 p-4 dark:border-slate-700">
            <p class="text-sm font-bold">Nota de voz del padre o tutor (obligatoria)</p>
            <p class="text-xs text-slate-500">Graba un mensaje explicando el motivo. El encargado revisará ambas evidencias.</p>
            <button id="record" type="button" class="rounded-xl bg-teal-700 px-4 py-3 text-sm font-bold text-white">Grabar voz</button>
            <button id="stop" type="button" disabled class="rounded-xl bg-slate-700 px-4 py-3 text-sm font-bold text-white disabled:opacity-40">Detener</button>
            <p id="record-status" role="status" class="text-sm"></p>
            <audio id="preview" controls class="hidden w-full"></audio>
            <label for="voice" class="block text-sm font-bold">Adjuntar archivo de audio</label>
            <input id="voice" type="file" name="voice_note" accept="audio/*,.webm,.m4a,.mp4,.wav,.mp3,.ogg,.opus,.aac,.flac" required class="block w-full text-sm">
            <p class="text-xs text-slate-500">Desde la PC puedes elegir una grabación WAV, MP3, M4A u otro formato de audio de hasta 2 MB. En licencias médicas el encargado determina los días autorizados.</p>
        </div>
        <button @disabled($students->isEmpty()) type="submit" class="w-full rounded-xl bg-teal-700 p-4 font-black text-white disabled:opacity-50">Enviar excusa</button>
    </form>
    <section class="space-y-3">
        <h2 class="text-lg font-black">Mis excusas</h2>
        @forelse($excuses as $excuse)
            <article class="rounded-2xl bg-white p-4 shadow-sm dark:bg-slate-900">
                <div class="flex flex-wrap items-center justify-between gap-2"><strong>{{ $excuse->student->nombre }} {{ $excuse->student->apellido }}</strong><span class="rounded-full px-3 py-1 text-xs font-bold {{ $excuse->status === 'approved' ? 'bg-emerald-100 text-emerald-800' : ($excuse->status === 'rejected' ? 'bg-rose-100 text-rose-800' : 'bg-amber-100 text-amber-800') }}">{{ ['pending'=>'Pendiente','approved'=>'Aprobada','rejected'=>'Rechazada'][$excuse->status] }}</span></div>
                <p class="mt-2 text-sm">{{ $excuse->type === 'medical' ? 'Licencia médica' : 'Excusa' }} · {{ $excuse->starts_on->format('d/m/Y') }} @if($excuse->ends_on && !$excuse->ends_on->eq($excuse->starts_on)) al {{ $excuse->ends_on->format('d/m/Y') }} @endif</p>
                @if($excuse->certificate_path)<p class="mt-1 text-xs font-bold text-teal-600">Imagen de licencia adjunta</p>@endif
                @if($excuse->review_note)<p class="mt-2 text-sm text-slate-500">{{ $excuse->review_note }}</p>@endif
            </article>
        @empty<p class="text-sm text-slate-500">Todavía no has enviado excusas.</p>@endforelse
        {{ $excuses->links() }}
    </section>
</main>
<script>
const excuseType = document.getElementById('excuse-type');
const certificateSection = document.getElementById('certificate-section');
const certificateInput = document.getElementById('certificate');
const certificatePreview = document.getElementById('certificate-preview');
const certificateStatus = document.getElementById('certificate-status');
let certificateUrl;
function updateCertificateField() {
    const medical = excuseType.value === 'medical';
    certificateSection.hidden = !medical;
    certificateInput.required = medical;
    certificateInput.disabled = !medical;
}
excuseType.addEventListener('change', updateCertificateField);
updateCertificateField();
certificateInput.addEventListener('change', async () => {
    if (certificateUrl) URL.revokeObjectURL(certificateUrl);
    certificatePreview.classList.add('hidden');
    certificateInput.setCustomValidity('');
    certificateStatus.textContent = '';
    let file = certificateInput.files[0];
    if (!file) return;
    const limit = 2 * 1024 * 1024;
    if (file.size > limit && window.createImageBitmap && window.DataTransfer) {
        certificateInput.setCustomValidity('Procesando imagen...');
        certificateStatus.textContent = 'Preparando la imagen…';
        const selectedFile = file;
        try {
            const bitmap = await createImageBitmap(file);
            const scale = Math.min(1, 2000 / Math.max(bitmap.width, bitmap.height));
            const canvas = document.createElement('canvas');
            canvas.width = Math.round(bitmap.width * scale);
            canvas.height = Math.round(bitmap.height * scale);
            const context = canvas.getContext('2d');
            context.fillStyle = '#fff';
            context.fillRect(0, 0, canvas.width, canvas.height);
            context.drawImage(bitmap, 0, 0, canvas.width, canvas.height);
            bitmap.close();
            const blob = await new Promise(resolve => canvas.toBlob(resolve, 'image/jpeg', 0.85));
            if (certificateInput.files[0] !== selectedFile) return;
            if (blob && blob.size <= limit) {
                file = new File([blob], 'licencia.jpg', {type: 'image/jpeg'});
                const transfer = new DataTransfer();
                transfer.items.add(file);
                certificateInput.files = transfer.files;
            }
        } catch (error) {
            if (certificateInput.files[0] !== selectedFile) return;
        }
    }
    if (file.size > limit) {
        certificateInput.setCustomValidity('Selecciona una imagen de hasta 2 MB.');
        certificateStatus.textContent = 'Selecciona una imagen de hasta 2 MB.';
        return;
    }
    certificateInput.setCustomValidity('');
    certificateStatus.textContent = 'Imagen lista para enviar.';
    certificateUrl = URL.createObjectURL(file);
    certificatePreview.src = certificateUrl;
    certificatePreview.classList.remove('hidden');
});
const start = document.getElementById('record'), stop = document.getElementById('stop'), input = document.getElementById('voice'), preview = document.getElementById('preview'), status = document.getElementById('record-status');
let recorder, stream, timer, previewUrl;
function showPreview(file) {
    if (previewUrl) URL.revokeObjectURL(previewUrl);
    previewUrl = URL.createObjectURL(file);
    preview.src = previewUrl;
    preview.classList.remove('hidden');
}
function validateVoice(file) {
    input.setCustomValidity('');
    if (!file) {
        preview.classList.add('hidden');
        status.textContent = '';
        return;
    }
    if (file.size === 0 || file.size > 2 * 1024 * 1024) {
        const message = file.size === 0 ? 'El archivo de audio está vacío.' : 'El audio supera el límite de 2 MB. Selecciona una grabación más corta.';
        input.setCustomValidity(message);
        preview.classList.add('hidden');
        status.textContent = message;
        return;
    }
    showPreview(file);
    status.textContent = 'Nota de voz lista para enviar.';
}
input.addEventListener('change', () => validateVoice(input.files[0]));
start.addEventListener('click', async () => {
    if (!navigator.mediaDevices?.getUserMedia || !window.MediaRecorder || !window.DataTransfer) { status.textContent = 'Adjunta un archivo de audio desde tu dispositivo.'; return; }
    start.disabled = true;
    try {
        stream = await navigator.mediaDevices.getUserMedia({audio:true});
        const format = ['audio/webm;codecs=opus','audio/mp4','audio/ogg;codecs=opus'].find(type => MediaRecorder.isTypeSupported(type));
        recorder = new MediaRecorder(stream, format ? {mimeType:format, audioBitsPerSecond:64000} : {audioBitsPerSecond:64000});
        const chunks = [];
        recorder.ondataavailable = event => { if(event.data.size) chunks.push(event.data); };
        recorder.onstop = () => {
            clearTimeout(timer); stream.getTracks().forEach(track => track.stop());
            const type = recorder.mimeType.split(';')[0] || 'audio/webm';
            const extension = type.includes('mp4') ? 'm4a' : (type.includes('ogg') ? 'ogg' : 'webm');
            const file = new File(chunks, 'nota.'+extension, {type});
            const transfer = new DataTransfer(); transfer.items.add(file); input.files = transfer.files;
            validateVoice(file); start.disabled = false; stop.disabled = true;
        };
        recorder.start(); input.setCustomValidity('Detén la grabación antes de enviar la excusa.'); stop.disabled = false; status.textContent = 'Grabando…';
        timer = setTimeout(() => { if(recorder.state === 'recording') recorder.stop(); }, 120000);
    } catch(error) {
        stream?.getTracks().forEach(track => track.stop()); start.disabled = false;
        status.textContent = 'No se pudo iniciar el micrófono. Adjunta una nota de voz.';
    }
});
stop.addEventListener('click', () => { if(recorder?.state === 'recording') recorder.stop(); });
</script>
</body>
</html>
