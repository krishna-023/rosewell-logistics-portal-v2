(() => {
    const button = document.getElementById('install-driver-app');
    if (!button) return;
    let deferredPrompt = null;
    const isIOS = /iPhone|iPad|iPod/i.test(navigator.userAgent) && !window.MSStream;
    if (isIOS) button.hidden = false;

    window.addEventListener('beforeinstallprompt', (event) => {
        event.preventDefault();
        deferredPrompt = event;
        button.hidden = false;
    });

    button.addEventListener('click', async () => {
        if (!deferredPrompt) {
            alert('On iPhone, open this site in Safari, tap Share, then choose Add to Home Screen. On Android, use the browser menu and choose Install app.');
            return;
        }
        deferredPrompt.prompt();
        await deferredPrompt.userChoice;
        deferredPrompt = null;
        button.hidden = true;
    });

    window.addEventListener('appinstalled', () => {
        button.hidden = true;
        button.textContent = 'App installed';
    });
})();
