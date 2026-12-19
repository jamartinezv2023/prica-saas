import assert from 'node:assert/strict';
import { mkdtempSync, readFileSync, writeFileSync, rmSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { join } from 'node:path';
import { spawnSync } from 'node:child_process';
import { pathToFileURL } from 'node:url';

// Exercise the actual production JS in a headless browser, without credentials,
// network requests or a real student record. The HTTP test validates the matching
// server-rendered contract and the real MariaDB upload separately.
const richSource = readFileSync(new URL('../../public/scripts/prica-circuit-r2.js', import.meta.url), 'utf8');
const dropSource = readFileSync(new URL('../../public/scripts/gid-experience.js', import.meta.url), 'utf8');
const tmp = mkdtempSync(join(tmpdir(), 'prica-editor-'));
const chrome = process.env.PRICA_CHROME || 'google-chrome';
try {
    writeFileSync(join(tmp, 'rich.js'), richSource);
    writeFileSync(join(tmp, 'drop.js'), dropSource);
    writeFileSync(join(tmp, 'check.js'), String.raw`
        const require = (condition, label) => { if (!condition) throw new Error(label); };
        try {
            const fields = Array.from(document.querySelectorAll('textarea[data-prica-rich]'));
            require(fields.length === 3, 'fixture_fields');
            for (const f of fields) {
                const buttons = f.closest('.prica-rich-field').querySelectorAll('.prica-rich-toolbar button');
                require(buttons.length === 6, 'toolbar_count');
                require(Array.from(buttons).every(b => b.type === 'button'), 'no_accidental_submit');
            }
            const f = document.querySelector('#content');
            const container = f.closest('.prica-rich-field');
            const buttons = container.querySelectorAll('button');
            f.value = 'Resultado';
            f.setSelectionRange(0, f.value.length);
            buttons[0].click();
            require(f.value === '**Resultado**', 'bold_edit');
            buttons[5].click();
            const panel = container.querySelector('[data-prica-rich-preview]');
            require(!panel.hidden && panel.querySelector('strong')?.textContent === 'Resultado', 'bold_preview');
            f.value = '<img src=x onerror=alert(1)>';
            f.dispatchEvent(new Event('input', {bubbles:true}));
            require(!panel.querySelector('img') && panel.textContent === f.value, 'escaped_preview');
            buttons[5].click();
            require(panel.hidden && buttons[5].getAttribute('aria-expanded') === 'false', 'preview_toggle');
            const zone = document.querySelector('[data-exp-drop]');
            const input = zone.querySelector('input[type=file]');
            const transfer = new DataTransfer();
            transfer.items.add(new File(['synthetic'], 'synthetic.txt', {type:'text/plain'}));
            zone.dispatchEvent(new DragEvent('drop', {bubbles:true, cancelable:true, dataTransfer:transfer}));
            require(input.files.length === 1 && input.files[0].name === 'synthetic.txt', 'drop_file');
            require(zone.querySelector('[data-exp-file-status]').textContent.includes('synthetic.txt'), 'drop_status');
            const invalid = new DataTransfer();
            invalid.items.add(new File([''], 'empty.txt', {type:'text/plain'}));
            input.files = invalid.files;
            input.dispatchEvent(new Event('change', {bubbles:true}));
            require(!input.checkValidity(), 'empty_file_rejected');
            document.documentElement.dataset.qaResult = 'PASS';
        } catch (e) {
            document.documentElement.dataset.qaResult = 'FAIL';
            document.documentElement.dataset.qaError = e.message;
        }
    `);
    writeFileSync(join(tmp, 'index.html'), `<!doctype html><html lang="es"><head><meta charset="utf-8">
      <script defer src="rich.js"></script><script defer src="drop.js"></script><script defer src="check.js"></script>
      </head><body><form id="module-entry"><label for="content">Descripción</label><textarea id="content" name="content" maxlength="9000" data-prica-rich></textarea>
      <label for="objective">Objetivo</label><textarea id="objective" name="objective" maxlength="2000" data-prica-rich></textarea>
      <label for="goal">Seguimiento</label><textarea id="goal" name="goal" maxlength="1500" data-prica-rich></textarea></form>
      <form data-exp-upload><div data-exp-drop><input type="file" name="support" required><p data-exp-file-status></p></div></form></body></html>`);
    const run = spawnSync(chrome, ['--headless', '--disable-gpu', '--disable-dev-shm-usage', '--no-first-run', '--no-default-browser-check', '--disable-background-networking', '--user-data-dir='+join(tmp,'profile'), '--dump-dom', pathToFileURL(join(tmp,'index.html')).href], { encoding:'utf8', timeout:45000, maxBuffer:2*1024*1024 });
    if (run.error) throw run.error;
    assert.equal(run.status, 0, run.stderr);
    assert.match(run.stdout, /<html[^>]*data-qa-result="PASS"/u, run.stdout.match(/data-qa-error="[^"]+"/u)?.[0] || 'editor browser contract failed');
    console.log('EXPERIENCE_EDITOR_AND_DROP_REAL_CHROME=PASS');
} finally {
    rmSync(tmp, {recursive:true,force:true});
}
