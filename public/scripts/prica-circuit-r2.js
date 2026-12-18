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
    // Explicit opt-in: original textarea remains the only submitted control.
    let serial=0;
    const el=(tag,cls,text)=>{const n=document.createElement(tag); if(cls)n.className=cls;if(text)n.textContent=text;return n;};
    const uniqueId=()=>{let id;do{id='prica-rich-'+(++serial);}while(document.getElementById(id));return id;};
    const operations=[['bold','N','Negrita'],['italic','C','Cursiva'],['heading','Subtítulo','Subtítulo'],['bullet','Viñetas','Lista con viñetas'],['number','Numeración','Lista numerada'],['preview','Vista previa','Vista previa']];
    document.querySelectorAll('textarea[data-prica-rich]').forEach(field=>{
        if(field.disabled||field.readOnly)return;
        if(!field.id)field.id=uniqueId();
        const parentLabel=field.closest('label');
        // Move an implicitly labelled textarea out of the label, retaining its accessible name.
        if(parentLabel){parentLabel.htmlFor=field.id;parentLabel.after(field);}
        const label=field.labels?.[0]?.textContent.trim()||field.name||'Texto';
        const wrap=el('div','prica-rich-field');
        field.before(wrap);wrap.append(field);field.classList.add('form-control');
        const bar=el('div','prica-rich-toolbar');bar.setAttribute('role','group');bar.setAttribute('aria-label','Formato de '+label);
        const panel=el('div','prica-rich-preview');panel.id=uniqueId();panel.hidden=true;panel.dataset.pricaRichPreview='';panel.setAttribute('aria-label','Vista previa de '+label);
        const status=el('small','d-block text-body-secondary');status.setAttribute('role','status');
        wrap.prepend(bar);wrap.append(panel,status);
        const refresh=()=>{if(!panel.hidden)preview(panel,field.value);if(field.maxLength>=0)status.textContent=field.value.length+' / '+field.maxLength+' caracteres';};
        for(const [code,labelText,accessible] of operations){
            const button=el('button','btn btn-sm btn-outline-secondary',labelText);button.type='button';button.setAttribute('aria-label',accessible+' — '+label);bar.append(button);
            if(code==='preview'){button.setAttribute('aria-controls',panel.id);button.setAttribute('aria-expanded','false');button.addEventListener('click',()=>{panel.hidden=!panel.hidden;button.setAttribute('aria-expanded',String(!panel.hidden));refresh();});continue;}
            button.addEventListener('click',()=>{
                const start=field.selectionStart,end=field.selectionEnd,selected=field.value.slice(start,end);
                let replacement;
                if(code==='bold')replacement='**'+(selected||'texto')+'**';
                else if(code==='italic')replacement='*'+(selected||'texto')+'*';
                else if(code==='heading')replacement='## '+(selected||'Subtítulo');
                else replacement=(selected||'Elemento').split('\n').map((line,i)=>(code==='bullet'?'- ':(i+1)+'. ')+line).join('\n');
                if(['heading','bullet','number'].includes(code)){if(start>0&&field.value[start-1]!=='\n')replacement='\n'+replacement;if(end<field.value.length&&field.value[end]!=='\n')replacement+='\n';}
                if(field.maxLength>=0&&field.value.length-(end-start)+replacement.length>field.maxLength){status.textContent='El formato supera la longitud permitida.';return;}
                field.setRangeText(replacement,start,end,'select');field.focus();field.dispatchEvent(new Event('input',{bubbles:true}));
            });
        }
        field.addEventListener('input',refresh);refresh();
    });
    const form=document.getElementById('module-entry');
    if(form){
        const scope=form.querySelector('#scope'), roster=form.querySelector('[data-prica-roster]'), list=roster?.querySelector('[data-prica-roster-list]');
        if(scope&&roster&&list){
            const checks=Array.from(list.querySelectorAll('input[type=checkbox]'));
            const search=el('input','form-control mb-2');search.type='search';search.placeholder='Buscar estudiante';search.setAttribute('aria-label','Buscar estudiante');
            const count=el('p','small mb-2');count.setAttribute('role','status');
            roster.insertBefore(search,list);roster.insertBefore(count,list);
            const editing=form.dataset.editing==='yes';
            const originalScope=scope.value, period=form.querySelector('#period'), originalPeriod=period?.value;
            const originalChecks=new Map(checks.map(c=>[c,c.checked]));
            const update=()=>{
                const group=scope.value==='group';roster.hidden=group;
                const n=checks.filter(c=>c.checked).length;
                count.textContent=n+' estudiante(s) seleccionado(s)'+(editing?' · participantes conservados':'');
            };
            search.addEventListener('input',()=>{const term=search.value.trim().toLocaleLowerCase('es');checks.forEach(c=>{const row=c.closest('.form-check');row.hidden=!!term&&!row.textContent.toLocaleLowerCase('es').includes(term);});});
            scope.addEventListener('change',()=>{
                if(editing){scope.value=originalScope;return;}
                if(scope.value==='group')checks.forEach(c=>{c.checked=false;});
                if(scope.value==='individual'){let found=false;checks.forEach(c=>{if(c.checked){if(found)c.checked=false;else found=true;}});}
                update();
            });
            period?.addEventListener('change',()=>{if(editing)period.value=originalPeriod;});
            checks.forEach(c=>c.addEventListener('change',()=>{if(editing)c.checked=originalChecks.get(c);else if(scope.value==='individual'&&c.checked)checks.forEach(other=>{if(other!==c)other.checked=false;});update();}));
            if(editing){const note=el('p','alert alert-info','En edición se conservan período, alcance y participantes.');form.prepend(note);}
            if(scope.value==='group'&&!editing)checks.forEach(c=>{c.checked=false;});
            update();
        }
    }
    // Existing multipart endpoints only. No simulated upload and no new authorization.
    document.querySelectorAll('input[type=file][data-prica-drop]').forEach(input=>{
        const zone=el('div','prica-drop-zone');const help=el('p','small mb-2','Arrastre aquí un archivo autorizado o utilice el selector.');const status=el('p','small mb-0');status.setAttribute('role','status');
        input.before(zone);zone.append(help,input,status);
        const refresh=()=>{status.textContent=input.files?.length?Array.from(input.files).map(f=>f.name).join(', '):'Ningún archivo seleccionado.';};
        zone.addEventListener('dragover',e=>{e.preventDefault();zone.classList.add('is-dragover');});
        zone.addEventListener('dragleave',()=>zone.classList.remove('is-dragover'));
        zone.addEventListener('drop',e=>{e.preventDefault();zone.classList.remove('is-dragover');const files=e.dataTransfer?.files;if(!files?.length||(!input.multiple&&files.length!==1)){status.textContent='Seleccione el número de archivos permitido.';return;}try{input.files=files;input.dispatchEvent(new Event('change',{bubbles:true}));}catch{status.textContent='Utilice el selector de archivos.';}});
        input.addEventListener('change',refresh);refresh();
    });
})();
