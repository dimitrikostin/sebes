// Подключается в <head> без defer: тема должна встать до первой отрисовки.
(() => {
    const root = document.documentElement;
    const dark = matchMedia('(prefers-color-scheme: dark)');
    let stored = null;
    try { stored = localStorage.getItem('theme'); } catch { /* хранилище недоступно */ }
    root.dataset.theme = stored || (dark.matches ? 'dark' : 'light');

    let timer;
    function toast(text) {
        const box = document.getElementById('toast');
        box.textContent = text;
        box.classList.add('on');
        clearTimeout(timer);
        timer = setTimeout(() => box.classList.remove('on'), 2200);
    }

    async function copy(text) {
        // navigator.clipboard есть только на HTTPS и localhost.
        if (navigator.clipboard && window.isSecureContext) {
            return navigator.clipboard.writeText(text);
        }
        const area = document.createElement('textarea');
        area.value = text;
        area.className = 'sr';
        document.body.append(area);
        area.select();
        const ok = document.execCommand('copy');
        area.remove();
        if (!ok) throw new Error('copy');
    }

    document.addEventListener('click', (event) => {
        const button = event.target.closest('[data-copy]');
        if (button) {
            copy(button.dataset.copy).then(() => toast('Скопировано'), () => toast('Не удалось скопировать'));
        }
        if (event.target.closest('[data-theme-toggle]')) {
            root.dataset.theme = root.dataset.theme === 'dark' ? 'light' : 'dark';
            try { localStorage.setItem('theme', root.dataset.theme); } catch { /* не запомнится */ }
        }
    });

    document.addEventListener('livewire:init', () => {
        Livewire.on('toast', (event) => toast((Array.isArray(event) ? event[0] : event).text));
    });

    // Livewire вставляет окно в страницу, а браузер открывает его модально:
    // фокус остаётся внутри, Esc закрывает.
    document.addEventListener('DOMContentLoaded', () => {
        new MutationObserver(() => {
            document.querySelectorAll('dialog[data-modal]:not([open])').forEach((dialog) => dialog.showModal());
        }).observe(document.body, { childList: true, subtree: true });
    });

    // Скачивание файла не уводит со страницы, поэтому о несохранённом не предупреждаем.
    let exporting = false;
    document.addEventListener('click', (event) => {
        if (event.target.closest('[data-export]')) {
            exporting = true;
            setTimeout(() => { exporting = false; }, 1000);
        }
    });

    addEventListener('beforeunload', (event) => {
        if (!exporting && document.querySelector('[data-dirty]')) event.preventDefault();
    });

    // Страница из истории браузера могла остаться после выхода.
    addEventListener('pageshow', (event) => { if (event.persisted) location.reload(); });
})();
