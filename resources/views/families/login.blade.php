<!DOCTYPE html>
<html lang="es">
<head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1,viewport-fit=cover"><meta name="theme-color" content="#0f766e"><meta name="robots" content="noindex,nofollow"><link rel="manifest" href="{{ route('families.manifest') }}"><link rel="icon" href="{{ asset('pwa/guardian-icon.svg') }}"><title>Entrar · Familias</title>@vite(['resources/css/app.css','resources/js/app.js'])</head>
<body class="min-h-screen bg-gradient-to-br from-teal-950 via-teal-900 to-emerald-800 text-white antialiased">
<main class="mx-auto flex min-h-screen max-w-md flex-col justify-center px-5 py-10"><header class="mb-8 text-center"><span class="mx-auto flex h-16 w-16 items-center justify-center rounded-3xl bg-white/15 text-xl font-black ring-1 ring-white/20">FA</span><p class="mt-5 text-xs font-black uppercase tracking-[.2em] text-emerald-200">Asistencia escolar</p><h1 class="mt-2 text-3xl font-black">Hola, familia</h1><p class="mt-2 text-sm text-white/70">Entra para consultar la asistencia de tus hijos.</p></header>
    <form class="space-y-5 rounded-[2rem] bg-white p-6 text-slate-900 shadow-2xl" method="POST" action="{{ route('families.login.attempt') }}">@csrf
        @if ($errors->any())<div class="rounded-2xl bg-rose-50 p-4 text-sm font-bold text-rose-700" role="alert">{{ $errors->first() }}</div>@endif
        <div><label class="text-xs font-black uppercase tracking-wider text-slate-500" for="email">Correo</label><input class="mt-2 w-full rounded-xl border border-stone-200 bg-stone-50 px-4 py-3.5 text-base outline-none focus:border-teal-500" id="email" name="email" type="email" value="{{ old('email') }}" autocomplete="email" required></div>
        <div><label class="text-xs font-black uppercase tracking-wider text-slate-500" for="password">Contraseña</label><input class="mt-2 w-full rounded-xl border border-stone-200 bg-stone-50 px-4 py-3.5 text-base outline-none focus:border-teal-500" id="password" name="password" type="password" autocomplete="current-password" required></div>
        <button class="w-full rounded-xl bg-teal-700 px-4 py-4 text-sm font-black text-white" type="submit">Entrar</button>
        <p class="text-center text-sm text-slate-500">¿Primera vez? <a class="font-black text-teal-700" href="{{ route('families.register') }}">Crear cuenta</a></p>
    </form>
    <p class="mt-5 text-center text-xs leading-5 text-white/60">Al entrar, este dispositivo permanecerá conectado durante un año, salvo que cierres sesión.</p>
</main><script>if('serviceWorker'in navigator)navigator.serviceWorker.register('/families-sw.js',{scope:'/familias/'});</script></body>
</html>
