(() => {
  'use strict';
  const form = document.getElementById('environmental-create-form');
  if (!form) return;
  const scope = JSON.parse(form.dataset.academicScope);
  const evidence = JSON.parse(form.dataset.evidenceScope);
  const group = form.elements.academic_group_id;
  const subject = form.elements.subject_id;
  const student = form.elements.student_id;
  const support = form.elements.evidence_id;
  function restrict(select, allowed) {
    for (const option of select.options) {
      const permitted = !option.value || allowed(option.value);
      option.disabled = !permitted;
      option.hidden = !permitted;
    }
    if (select.selectedOptions[0]?.disabled) select.value = '';
  }
  function refresh() {
    const current = scope[group.value];
    restrict(subject, id => current?.subjects.includes(id) ?? false);
    restrict(student, id => current?.students.includes(id) ?? false);
    restrict(support, id => evidence[id]?.[group.value]?.[subject.value]?.[student.value] === true);
  }
  for (const select of [group, subject, student]) select.addEventListener('change', refresh);
  refresh();
})();
