'use strict';
(() => {
    // Same intentionally small format as the server. All user text enters the DOM as text.
    const inline = (parent, value) => {
        const tokens = value.split(/(\*\*[^*\n]+\*\*|\*[^*\n]+\*)/u);
        tokens.forEach((token, index) => {
            if (index % 2 === 0) {
                parent.append(document.createTextNode(token));
            } else {
                const bold = token.startsWith('**');
                const node = document.createElement(bold ? 'strong' : 'em');
                node.textContent = token.slice(bold ? 2 : 1, bold ? -2 : -1);
                parent.append(node);
            }
        });
    };
    const preview = (target, value) => {
        target.replaceChildren();
        let list = null;
        value.replace(/\r\n?/g, '\n').split('\n').forEach(line => {
            const bullet = line.match(/^- (.*)$/u);
            const number = line.match(/^[0-9]+\. (.*)$/u);
            const kind = bullet ? 'ul' : number ? 'ol' : '';
            if (kind) {
                if (!list || list.localName !== kind) {
                    list = document.createElement(kind);
                    target.append(list);
                }
                const li = document.createElement('li');
                inline(li, (bullet || number)[1]);
                list.append(li);
            } else {
                list = null;
                if (!line) return;
                const heading = line.startsWith('## ');
                const node = document.createElement(heading ? 'h4' : 'p');
                inline(node, heading ? line.slice(3) : line);
                target.append(node);
            }
        });
    };
    document.querySelectorAll('[data-exp-format]').forEach(button => {
        const field = document.getElementById(button.dataset.expTarget);
        const panel = document.getElementById('preview-' + button.dataset.expTarget);
        if (!(field instanceof HTMLTextAreaElement) || !panel) return;
        if (button.dataset.expFormat === 'preview') {
            field.addEventListener('input', () => { if (!panel.hidden) preview(panel, field.value); });
            button.addEventListener('click', () => {
                panel.hidden = !panel.hidden;
                button.setAttribute('aria-expanded', String(!panel.hidden));
                if (!panel.hidden) preview(panel, field.value);
            });
            return;
        }
        button.addEventListener('click', () => {
            const start = field.selectionStart;
            const end = field.selectionEnd;
            const selected = field.value.slice(start, end);
            let replacement;
            switch (button.dataset.expFormat) {
                case 'bold': replacement = '**' + (selected || 'texto') + '**'; break;
                case 'italic': replacement = '*' + (selected || 'texto') + '*'; break;
                case 'heading': replacement = '## ' + (selected || 'Subtítulo'); break;
                case 'bullet': replacement = (selected || 'Elemento').split('\n').map(line => '- ' + line).join('\n'); break;
                case 'number': replacement = (selected || 'Elemento').split('\n').map((line, i) => (i + 1) + '. ' + line).join('\n'); break;
                default: return;
            }
            if (['heading', 'bullet', 'number'].includes(button.dataset.expFormat)) {
                if (start > 0 && field.value[start - 1] !== '\n') replacement = '\n' + replacement;
                if (end < field.value.length && field.value[end] !== '\n') replacement += '\n';
            }
            if (field.maxLength >= 0 && field.value.length - (end - start) + replacement.length > field.maxLength) return;
            field.setRangeText(replacement, start, end, 'select');
            field.focus();
            field.dispatchEvent(new Event('input', {bubbles: true}));
        });
    });
    document.querySelectorAll('[data-exp-upload]').forEach(form => {
        const zone = form.querySelector('[data-exp-drop]');
        const input = form.querySelector('input[type=file]');
        const status = form.querySelector('[data-exp-file-status]');
        if (!zone || !input || !status) return;
        const validate = () => {
            const file = input.files && input.files[0];
            input.setCustomValidity('');
            if (!file) {
                status.textContent = 'Seleccione un soporte.';
            } else if (file.size === 0 || file.size > 5 * 1024 * 1024) {
                status.textContent = 'El archivo debe tener entre 1 byte y 5 MiB.';
                input.setCustomValidity(status.textContent);
            } else {
                status.textContent = file.name + ' · ' + file.size + ' bytes. Pulse Adjuntar soporte.';
            }
        };
        input.addEventListener('change', validate);
        zone.addEventListener('dragover', event => { event.preventDefault(); zone.classList.add('border-primary'); });
        zone.addEventListener('dragleave', () => zone.classList.remove('border-primary'));
        zone.addEventListener('drop', event => {
            event.preventDefault();
            zone.classList.remove('border-primary');
            const files = event.dataTransfer && event.dataTransfer.files;
            if (!files || files.length !== 1) {
                input.value = '';
                status.textContent = 'Arrastre un solo archivo cada vez.';
                return;
            }
            try {
                input.files = files;
                validate();
            } catch {
                status.textContent = 'Use el selector de archivos de su navegador.';
            }
        });
    });
})();
