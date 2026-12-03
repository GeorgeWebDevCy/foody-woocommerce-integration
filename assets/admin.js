/* Progressive enhancement: ordinary POST forms remain usable without JavaScript. */
(() => {
    'use strict';
    const config = window.gnFwiLive;
    if (!config) return;
    let busy = false, polling = false, stopped = false, timer, started = Date.now(), failures = 0, generation = 0;
    const root = () => document.getElementById('gn-fwi-admin');
    const feedback = (message, error = false) => {
        const box = document.getElementById('gn-fwi-feedback');
        if (!box) return;
        box.className = error ? 'notice notice-error' : '';
        box.replaceChildren();
        const p = document.createElement('p'); p.textContent = message; box.append(p);
    };
    async function request(data, timeout = 60000) {
        const controller = new AbortController();
        const deadline = setTimeout(() => controller.abort(), timeout);
        try {
            const response = await fetch(config.url, {method: 'POST', credentials: 'same-origin', body: data, cache: 'no-store', signal: controller.signal});
            const result = await response.json();
            if (!response.ok || !result.success) {
                const error = new Error(result.data?.message || config.error);
                error.confirmed = !!result.data?.message;
                throw error;
            }
            return result.data;
        } finally { clearTimeout(deadline); }
    }
    function replaceJobs(html) {
        const current = document.getElementById('gn-fwi-jobs');
        if (!current || current.contains(document.activeElement)) return;
        if (current.outerHTML === html) return;
        const template = document.createElement('template'); template.innerHTML = html;
        current.replaceWith(template.content);
    }
    function resumeButton(message) {
        feedback(message);
        const button = document.createElement('button'); button.type = 'button'; button.className = 'button';
        button.textContent = config.resume;
        button.addEventListener('click', () => { started = Date.now(); failures = 0; stopped = false; feedback(''); schedule(0); });
        document.getElementById('gn-fwi-feedback')?.append(button);
    }
    function schedule(delay = 10000) { clearTimeout(timer); timer = setTimeout(poll, delay); }
    async function poll() {
        if (!root() || stopped) return;
        if (Date.now() - started > 900000) { stopped = true; resumeButton(config.paused); return; }
        if (document.hidden || busy || polling) { schedule(); return; }
        // Settings/promotions forms are never replaced by background refreshes.
        if (!document.getElementById('gn-fwi-jobs') && !document.querySelector('#gn-fwi-progress section')) { schedule(); return; }
        polling = true;
        const snapshot = generation;
        try {
            const data = new FormData(); data.set('action', 'gn_fwi_status'); data.set('nonce', config.nonce);
            const result = await request(data, 25000);
            if (!busy && snapshot === generation) {
                const panel = document.getElementById('gn-fwi-progress');
                if (panel && panel.innerHTML !== result.progress) panel.innerHTML = result.progress;
                replaceJobs(result.jobs);
            }
            failures = 0;
        } catch (_) {
            if (!busy && snapshot === generation && ++failures >= 3) { stopped = true; resumeButton(config.offline); return; }
        } finally { polling = false; }
        schedule();
    }
    document.addEventListener('submit', async event => {
        const form = event.target;
        if (!(form instanceof HTMLFormElement) || !root()?.contains(form) || form.elements.action?.value !== 'gn_fwi_action') return;
        if (form.elements.operation?.value === 'log_export') return; // Real browser download.
        event.preventDefault();
        if (busy) return;
        busy = true;
        ++generation; // Discard any status response that predates this mutation.
        const data = new FormData(form); // Capture before controls are disabled.
        const controls = [...root().querySelectorAll('button, input[type=submit]')].filter(el => !el.disabled);
        controls.forEach(el => { el.disabled = true; });
        root().setAttribute('aria-busy', 'true');
        feedback(config.working);
        const indicator = document.createElement('progress'); indicator.setAttribute('aria-label', config.working);
        document.getElementById('gn-fwi-feedback')?.append(indicator);
        try {
            const result = await request(data);
            const documentResult = new DOMParser().parseFromString(result.html, 'text/html');
            const updated = documentResult.getElementById('gn-fwi-admin');
            if (!updated) throw new Error(config.error);
            root().replaceWith(updated);
            history.replaceState(null, '', result.url);
            // Match the native menu highlight after an action changes tabs.
            document.querySelectorAll('#toplevel_page_gn-fwi .wp-submenu li').forEach(li => {
                const link = li.querySelector('a');
                const url = link ? new URL(link.href, location.href) : null;
                const selected = url && (url.searchParams.get('tab') || 'settings') === result.tab;
                li.classList.toggle('current', !!selected);
                if (link) { link.classList.toggle('current', !!selected); if (selected) link.setAttribute('aria-current', 'page'); else link.removeAttribute('aria-current'); }
            });
            root().querySelector('.notice p, h1')?.setAttribute('tabindex', '-1');
            root().querySelector('.notice p, h1')?.focus();
            started = Date.now(); failures = 0; stopped = false;
        } catch (error) {
            feedback(error.confirmed ? error.message : config.error, true);
            // Never automatically replay a mutation after an uncertain network response.
        } finally {
            controls.forEach(el => { el.disabled = false; });
            root()?.removeAttribute('aria-busy'); busy = false; schedule(1000);
        }
    });
    document.addEventListener('visibilitychange', () => { if (!document.hidden) schedule(0); });
    schedule(1000);
})();
