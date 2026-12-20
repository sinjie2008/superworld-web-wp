(() => {
    'use strict';
    const root = document.getElementById('sw-database');
    if (!root) return;
    const field = name => root.querySelector('[name="' + name + '"]');
    const button = name => root.querySelector('[data-command="' + name + '"]');
    const message = root.querySelector('[data-message]');
    const bar = root.querySelector('progress');
    const stage = root.querySelector('[data-stage]');
    const env = field('environment');
    let run = Number(root.dataset.run);
    let busy = false;
    let cancel = false;
    const notice = sessionStorage.getItem('superworld-sync-notice');
    if (notice) {
        sessionStorage.removeItem('superworld-sync-notice');
        message.textContent = notice;
    }
    function reload(text) {
        sessionStorage.setItem('superworld-sync-notice', text);
        const url = new URL(location.href);
        if (env) url.searchParams.set('candidate',env.value);
        location.replace(url);
    }
    env?.addEventListener('change', () => reload(''));
    field('url')?.addEventListener('input', () => {
        const changed = field('url').value !== JSON.parse(root.dataset.urls)[env.value];
        for (const node of root.querySelectorAll('section:first-of-type dd')) {
            if (node.closest('div').querySelector('dt').textContent.startsWith('Active')) continue;
            node.dataset.saved ??= node.textContent;
            node.textContent = changed ? 'Unvalidated' : node.dataset.saved;
        }
    });
    for (const radio of root.querySelectorAll('input[name=mode]')) {
        radio.addEventListener('change', () => {
            root.querySelector('section:last-of-type dd').textContent = radio.parentElement.textContent.trim();
        });
    }
    async function send(command, confirmed) {
        const body = new URLSearchParams({action:'superworld_catalog_management',command,
            nonce:root.dataset.nonce, run_id:String(run), confirm:confirmed?'yes':'',
            mode:root.querySelector('input[name=mode]:checked')?.value || ''});
        for (const name of ['environment','url','timeout','cooldown']) {
            if (field(name)) body.set(name, field(name).value);
        }
        const response = await fetch(window.ajaxurl, {method:'POST',credentials:'same-origin',body});
        const result = await response.json();
        if (!response.ok || !result.success) throw new Error(result.data?.message || 'Request failed. Refresh and retry.');
        return result.data;
    }
    function draw(data) {
        run = data.run_id;
        stage.textContent = data.stage + ' · ' + data.completed + ' / ' + data.total;
        bar.max = Math.max(data.total,1);
        bar.value = data.completed;
        button('cancel').disabled = cancel || data.state !== 'running';
    }
    root.addEventListener('click', async event => {
        const control = event.target.closest('button[data-command]');
        if (!control) return;
        const action = control.dataset.command;
        if (busy) {
            if (action === 'cancel') {
                cancel = true;
                control.disabled = true;
                message.textContent = 'Cancelling after this batch…';
            }
            return;
        }
        const prompts = {
            repair:'Repair database structures? Missing records cannot be restored by repair.',
            restore:'Restore the previous database and media snapshot together?'
        };
        if (prompts[action] && !window.confirm(prompts[action])) return;
        busy = true;
        const enabled = Array.from(root.querySelectorAll('button:enabled, input:enabled, select:enabled'));
        enabled.forEach(node => { node.disabled = true; });
        message.textContent = action === 'sync' ? 'Preparing sync. Keep this page open or resume later.' : 'Working…';
        try {
            let data = await send(action,!!prompts[action]);
            if (data.stage) draw(data);
            while (data.state === 'running') {
                data = await send(cancel ? 'cancel' : 'step',false);
                draw(data);
            }
            reload(data.message || ('Synchronization ' + data.state + '.'));
        } catch (error) {
            message.textContent = error.message;
            if (stage && (run || action === 'sync')) {
                stage.textContent = 'Stopped. Refresh to review or resume the saved job.';
            }
            enabled.forEach(node => { node.disabled = false; });
            busy = false;
            cancel = false;
        }
    });
})();
