(() => {
    const publicKey = document.querySelector('meta[name="web-push-public-key"]')?.content;
    const subscribeUrl = document.querySelector('meta[name="web-push-subscribe-url"]')?.content;
    const csrfToken = document.querySelector('meta[name="csrf-token"]')?.content;
    const buttons = [...document.querySelectorAll('[data-family-notifications]')];
    const states = [...document.querySelectorAll('[data-family-notification-state]')];

    if (buttons.length === 0) {
        return;
    }

    const setState = (message, enabled = false) => {
        states.forEach((state) => {
            state.textContent = message;
        });
        buttons.forEach((button) => {
            button.dataset.enabled = enabled ? 'true' : 'false';
            button.querySelector('[data-family-notification-title]')?.replaceChildren(
                document.createTextNode(enabled ? 'Avisos activados' : 'Activar avisos'),
            );
        });
    };

    const toUint8Array = (value) => {
        const padding = '='.repeat((4 - (value.length % 4)) % 4);
        const base64 = (value + padding).replace(/-/g, '+').replace(/_/g, '/');
        return Uint8Array.from(atob(base64), (character) => character.charCodeAt(0));
    };

    const isIos = /iphone|ipad|ipod/i.test(navigator.userAgent);
    const isStandalone = window.matchMedia('(display-mode: standalone)').matches || window.navigator.standalone === true;
    const supported = 'serviceWorker' in navigator && 'PushManager' in window && 'Notification' in window;

    const subscriptionPayload = (subscription) => {
        const payload = subscription.toJSON();
        payload.contentEncoding = (window.PushManager.supportedContentEncodings ?? ['aes128gcm'])[0];

        return payload;
    };

    const saveSubscription = async (subscription) => {
        const response = await fetch(subscribeUrl, {
            method: 'POST',
            headers: {
                Accept: 'application/json',
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': csrfToken,
            },
            body: JSON.stringify(subscriptionPayload(subscription)),
        });

        if (!response.ok) {
            throw new Error('No se pudo guardar la suscripción.');
        }
    };

    const currentSubscription = async () => {
        const registration = await navigator.serviceWorker.ready;

        return registration.pushManager.getSubscription();
    };

    const refreshState = async () => {
        if (!publicKey || !subscribeUrl) {
            setState('Avisos temporalmente no disponibles.');
            return;
        }

        if (isIos && !isStandalone) {
            setState('En iPhone, instala la app en la pantalla de inicio.');
            return;
        }

        if (!supported) {
            setState('Este navegador no admite notificaciones.');
            return;
        }

        if (Notification.permission === 'denied') {
            setState('Permiso bloqueado en los ajustes del teléfono.');
            return;
        }

        const subscription = await currentSubscription();

        if (subscription && Notification.permission === 'granted') {
            await saveSubscription(subscription);
            setState('Recibirás entradas y salidas.', true);
        }
    };

    const subscribe = async () => {
        if (isIos && !isStandalone) {
            setState('Instala la app: Compartir → Agregar a inicio.');
            return;
        }

        if (!supported || !publicKey) {
            setState('Notificaciones no disponibles en este dispositivo.');
            return;
        }

        buttons.forEach((button) => {
            button.disabled = true;
        });
        setState('Activando…');

        try {
            const permission = await Notification.requestPermission();

            if (permission !== 'granted') {
                setState('No autorizaste las notificaciones.');
                return;
            }

            const registration = await navigator.serviceWorker.ready;
            let subscription = await registration.pushManager.getSubscription();

            subscription ??= await registration.pushManager.subscribe({
                userVisibleOnly: true,
                applicationServerKey: toUint8Array(publicKey),
            });

            await saveSubscription(subscription);
            setState('Recibirás entradas y salidas.', true);
        } catch {
            setState('No se pudo activar. Inténtalo nuevamente.');
        } finally {
            buttons.forEach((button) => {
                button.disabled = false;
            });
        }
    };

    navigator.serviceWorker?.register('/families-sw.js', { scope: '/familias/' });
    buttons.forEach((button) => button.addEventListener('click', subscribe));
    refreshState().catch(() => setState('No se pudo verificar el estado.'));
})();
