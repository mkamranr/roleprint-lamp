/* Roleprint front-end. Vanilla JS, no build step, CSP-friendly (no inline scripts). */
(function () {
  'use strict';

  const $ = (sel, root = document) => root.querySelector(sel);
  const $$ = (sel, root = document) => Array.from(root.querySelectorAll(sel));
  const csrf = () => $('meta[name="csrf-token"]')?.content || '';
  const esc = (s) => String(s ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));

  async function api(url, body, opts = {}) {
    const res = await fetch(url, {
      method: opts.method || 'POST',
      headers: { 'Content-Type': 'application/json', 'Accept': opts.accept || 'application/json', 'X-CSRF-Token': csrf() },
      body: body === undefined ? undefined : JSON.stringify(body),
      credentials: 'same-origin',
    });
    return res;
  }

  /* ---------- Global UI ---------- */

  // Regions that scroll sideways (wide tables, code) must be reachable by keyboard (WCAG 2.1.1).
  const markScrollable = () => $$('.table-wrap, pre').forEach((el) => {
    const scrolls = el.scrollWidth > el.clientWidth + 1 || el.scrollHeight > el.clientHeight + 1;
    if (scrolls && !el.hasAttribute('tabindex')) {
      el.setAttribute('tabindex', '0');
      if (!el.hasAttribute('role')) el.setAttribute('role', 'region');
      if (!el.hasAttribute('aria-label')) {
        const cap = el.querySelector('caption')?.textContent || el.closest('.card')?.querySelector('h2, h3')?.textContent || 'Scrollable content';
        el.setAttribute('aria-label', cap.trim());
      }
    }
  });
  markScrollable();
  window.addEventListener('resize', () => { clearTimeout(markScrollable.t); markScrollable.t = setTimeout(markScrollable, 200); });
  document.addEventListener('click', (e) => {
    const dismiss = e.target.closest('[data-dismiss]');
    if (dismiss) dismiss.closest('.alert')?.remove();

    const toggle = e.target.closest('[data-toggle-sidebar]');
    if (toggle) $('#sidebar')?.classList.toggle('open');

    const opener = e.target.closest('[data-open]');
    if (opener) {
      const panel = $(`[data-panel="${opener.dataset.open}"]`);
      if (panel) { e.preventDefault(); panel.hidden = false; panel.scrollIntoView({ behavior: 'smooth', block: 'start' }); panel.querySelector('input,select,textarea')?.focus(); }
    }
    // Close <details> menus when clicking elsewhere.
    $$('details.menu[open], details.user-menu[open]').forEach((d) => { if (!d.contains(e.target)) d.removeAttribute('open'); });
  });
  document.addEventListener('keydown', (e) => {
    if (e.key === 'Escape') $$('details.menu[open], details.user-menu[open]').forEach((d) => d.removeAttribute('open'));
  });
  // Keep an opened menu inside the screen (on phones a right-aligned menu can run off the left edge).
  $$('details.menu, details.user-menu').forEach((d) => d.addEventListener('toggle', () => {
    const dd = $('.dropdown', d); if (!dd || !d.open) return;
    dd.style.left = ''; dd.style.right = '';
    const r = dd.getBoundingClientRect(), box = d.getBoundingClientRect(), gap = 8;
    if (r.left < gap) { dd.style.right = 'auto'; dd.style.left = (gap - box.left) + 'px'; }
    else if (r.right > innerWidth - gap) { dd.style.left = 'auto'; dd.style.right = (box.right - innerWidth + gap) + 'px'; }
  }));
  document.addEventListener('submit', (e) => {
    const form = e.target.closest('form[data-confirm]');
    if (form && !window.confirm(form.dataset.confirm)) e.preventDefault();
    const btn = e.submitter;
    if (!e.defaultPrevented && btn && !form?.hasAttribute('target') && e.target.getAttribute('method') !== 'dialog') setTimeout(() => btn.classList.add('is-busy'), 0);
  });
  if (location.hash === '#new') { const p = $('[data-panel="new-resume"]'); if (p) p.hidden = false; }

  /* ---------- Admin → Updates: run the update step by step with a progress bar ---------- */
  $$('[data-update-form]').forEach((form) => {
    const box = $('[data-update-progress]');
    if (!box) return;
    const question = form.dataset.confirm;
    form.removeAttribute('data-confirm'); // confirmed here instead, before any request
    const bar = $('[data-update-bar]', box), label = $('[data-update-label]', box), pct = $('[data-update-percent]', box), err = $('[data-update-error]', box);
    const sleep = (ms) => new Promise((r) => setTimeout(r, ms));
    const show = (p) => {
      const n = Math.max(0, Math.min(100, p.percent || 0));
      bar.value = n; bar.textContent = n + '%'; pct.textContent = n + '%';
      if (p.label) label.textContent = p.label;
    };
    const fail = (msg) => {
      window.removeEventListener('beforeunload', guard);
      err.hidden = false;
      $('div', err).innerHTML = `${esc(msg)} <a href="">Reload the page</a>`;
      label.textContent = 'The update did not complete.';
    };
    const guard = (e) => { e.preventDefault(); e.returnValue = ''; };
    const post = async (url) => {
      const res = await api(url, {});
      const data = await res.json().catch(() => ({}));
      return { ok: res.ok, data };
    };

    form.addEventListener('submit', async (e) => {
      e.preventDefault();
      if (question && !window.confirm(question)) return;
      form.hidden = true;
      box.hidden = false;
      window.addEventListener('beforeunload', guard);
      let r;
      try { r = await post(form.action); } catch (x) { fail('Could not reach the server. Nothing was changed.'); return; }
      if (!r.ok) { fail(r.data.message || 'The update could not be started.'); return; }
      const { next_url: nextUrl, finish_url: finishUrl } = r.data;
      let p = r.data, misses = 0;
      show(p);
      // One step per request. A step that outlives the request (proxy time-out) keeps running on
      // the server, so on a network error or "busy" answer we wait and ask again.
      while (['started', 'backed_up', 'downloaded', 'unpacked'].includes(p.status)) {
        try {
          r = await post(nextUrl);
          if (r.data && r.data.status) { p = r.data; misses = 0; } else { misses++; }
        } catch (x) { misses++; }
        if (misses > 20) { fail('Lost contact with the server. Reload this page to see where the update got to.'); return; }
        if (p.busy || misses) await sleep(3000);
        show(p);
      }
      if (p.status === 'installed') {
        show({ percent: 95, label: 'Updating the database…' });
        window.removeEventListener('beforeunload', guard);
        location.href = finishUrl; // runs on the new code, then shows the result
        return;
      }
      fail(p.error || 'The update did not complete.');
    });
  });

  /* ---------- Application Tracker: drag cards between stages ---------- */
  $$('[data-kanban]').forEach((board) => {
    const base = board.dataset.moveUrl;
    const errorBox = $('[data-kanban-error]');
    const live = $('[data-kanban-status]');
    const dlg = $('[data-applied-dialog]');
    const today = () => { const d = new Date(); return new Date(d.getTime() - d.getTimezoneOffset() * 60000).toISOString().slice(0, 10); };
    let dragged = null, justDragged = false;

    const refresh = () => $$('.kanban-col', board).forEach((col) => {
      const n = $$('.app-card', col).length;
      $('[data-count]', col).textContent = n;
      $('[data-empty]', col).hidden = n > 0;
    });
    const syncSelect = (card, status) => {
      const sel = $('select[name="status"]', card);
      if (!sel) return;
      $$('option', sel).forEach((o) => {
        o.textContent = o.value === status ? 'Move to…' : $(`.kanban-col[data-status="${o.value}"]`, board).dataset.label;
      });
      sel.value = status;
    };

    // Moving into Applied without a date: ask for it (today is filled in).
    const askDate = (card) => new Promise((resolve) => {
      if (!dlg || typeof dlg.showModal !== 'function') { resolve(today()); return; }
      const input = $('[data-applied-date]', dlg);
      input.value = today();
      input.max = today();
      $('[data-applied-for]', dlg).textContent = card.dataset.title || '';
      dlg.returnValue = '';
      dlg.addEventListener('close', () => {
        const v = dlg.returnValue;
        resolve(v === 'today' ? today() : v === 'date' ? (input.value || today()) : null);
      }, { once: true });
      dlg.showModal();
      input.focus();
    });

    async function move(card, status) {
      const from = card.closest('.kanban-col');
      const to = $(`.kanban-col[data-status="${status}"]`, board);
      if (!to || from === to) return;
      const body = { status };
      if (status === 'applied' && !card.dataset.appliedAt) {
        const date = await askDate(card);
        if (date === null) { syncSelect(card, from.dataset.status); return; } // cancelled: stays where it was
        body.applied_at = date;
      }
      const next = card.nextElementSibling;
      $('[data-drop]', to).prepend(card); // optimistic; the newest change goes on top
      refresh();
      errorBox.hidden = true;
      let ok = false, data = {};
      try {
        const res = await api(`${base}/${card.dataset.id}/status`, body);
        data = await res.json().catch(() => ({}));
        ok = res.ok && data.ok;
      } catch (e) { ok = false; }
      if (!ok) {
        $('[data-drop]', from).insertBefore(card, next && next.parentNode === $('[data-drop]', from) ? next : $('[data-empty]', from));
        refresh();
        syncSelect(card, from.dataset.status);
        const msg = data.errors ? Object.values(data.errors).flat()[0] : null;
        $('div', errorBox).textContent = msg || 'Couldn’t move that application. Please try again.';
        errorBox.hidden = false;
        return;
      }
      if (data.applied_at) card.dataset.appliedAt = data.applied_at;
      syncSelect(card, status);
      live.textContent = `Moved to ${to.dataset.label}.`;
    }

    board.addEventListener('dragstart', (e) => {
      const card = e.target.closest('.app-card');
      if (!card) return;
      dragged = card;
      card.classList.add('dragging');
      e.dataTransfer.effectAllowed = 'move';
      e.dataTransfer.setData('text/plain', card.dataset.id);
    });
    board.addEventListener('dragend', () => {
      if (dragged) dragged.classList.remove('dragging');
      dragged = null;
      $$('.drop-target', board).forEach((c) => c.classList.remove('drop-target'));
      justDragged = true;
      setTimeout(() => { justDragged = false; }, 50);
    });
    board.addEventListener('dragover', (e) => {
      const col = e.target.closest('.kanban-col');
      if (!dragged || !col) return;
      e.preventDefault();
      e.dataTransfer.dropEffect = 'move';
      $$('.drop-target', board).forEach((c) => { if (c !== col) c.classList.remove('drop-target'); });
      col.classList.add('drop-target');
    });
    board.addEventListener('dragleave', (e) => {
      const col = e.target.closest('.kanban-col');
      if (col && !col.contains(e.relatedTarget)) col.classList.remove('drop-target');
    });
    board.addEventListener('drop', (e) => {
      const col = e.target.closest('.kanban-col');
      if (!dragged || !col) return;
      e.preventDefault();
      col.classList.remove('drop-target');
      move(dragged, col.dataset.status);
    });
    // A drag that ends over the card itself must not open it.
    board.addEventListener('click', (e) => { if (justDragged && e.target.closest('.app-card-link')) e.preventDefault(); });

    // "Move to" menu: keyboard, screen readers and touch screens.
    $$('[data-move-submit]', board).forEach((b) => { b.hidden = true; });
    board.addEventListener('change', (e) => {
      const sel = e.target.closest('[data-move-form] select');
      if (sel) move(sel.closest('.app-card'), sel.value);
    });
    board.addEventListener('submit', (e) => {
      const form = e.target.closest('[data-move-form]');
      if (!form) return;
      e.preventDefault();
      move(form.closest('.app-card'), $('select', form).value);
    });
  });

  // Character counters
  $$('[data-counter]').forEach((el) => {
    const max = parseInt(el.dataset.counter, 10);
    const out = document.createElement('div');
    out.className = 'counter';
    el.after(out);
    const upd = () => { const n = el.value.length; out.textContent = `${n} characters${n > max ? ' — consider trimming' : ''}`; };
    el.addEventListener('input', upd); upd();
  });

  // "I currently work here" disables end date
  $$('[data-toggles-end]').forEach((cb) => {
    const end = $('#f_end_date');
    const upd = () => { if (end) { end.disabled = cb.checked; if (cb.checked) end.value = ''; } };
    cb.addEventListener('change', upd); upd();
  });

  /* ---------- Writing hints (shared by profile form + editor) ---------- */
  const WRITING_FALLBACK = { weak: [{ phrase: 'responsible for', hint: 'Describe what you did and its result.' }, { phrase: 'worked on', hint: 'Say what you built or changed.' }, { phrase: 'helped with', hint: 'Be specific about your contribution.' }], risky: [] };
  function bulletHints(lines, writing) {
    writing = writing || WRITING_FALLBACK;
    const hints = [];
    lines.forEach((line, i) => {
      const l = line.toLowerCase();
      (writing.weak || []).forEach((w) => { if (l.includes(w.phrase.toLowerCase())) hints.push(`Line ${i + 1}: “${w.phrase}” — ${w.hint}`); });
      (writing.risky || []).forEach((w) => { if (l.includes(w.phrase.toLowerCase())) hints.push(`Line ${i + 1}: “${w.phrase}” — ${w.hint}`); });
      const words = line.trim().split(/\s+/).length;
      if (words > 40) hints.push(`Line ${i + 1} is long (${words} words). Aim for one or two lines.`);
      if (words > 0 && words < 5) hints.push(`Line ${i + 1} is very short — add what changed as a result.`);
    });
    if (lines.length >= 3 && lines.filter((x) => /\d/.test(x)).length === 0) hints.push('None of these show scale or results. Where you know real figures (volume, time saved, team size), add them — never estimate.');
    return [...new Set(hints)].slice(0, 6);
  }
  $$('[data-bullet-hints]').forEach((ta) => {
    const box = $('[data-bullet-feedback]');
    const upd = () => {
      const hints = bulletHints(ta.value.split('\n').filter((x) => x.trim()));
      if (!box) return;
      box.hidden = hints.length === 0;
      box.querySelector('ul').innerHTML = hints.map((h) => `<li>${esc(h)}</li>`).join('');
    };
    ta.addEventListener('input', debounce(upd, 400)); upd();
  });

  /* ---------- Achievement builder ---------- */
  const ab = $('[data-achievement-builder]');
  if (ab) {
    const get = (k) => (ab.querySelector(`[data-ab="${k}"]`)?.value || '').trim();
    const preview = $('[data-ab-preview]'), add = $('[data-ab-add]'), hidden = $('[data-ab-bullets]');
    const build = () => {
      const verb = get('verb'), action = get('action'), method = get('method'), result = get('result'), metric = get('metric');
      if (!verb && !action) return '';
      let s = [verb, action].filter(Boolean).join(' ');
      if (method) s += (/^(using|with|by|through|via|in)\b/i.test(method) ? ' ' : ', using ') + method;
      if (result) s += (/^(,|cutting|reducing|increasing|improving|saving|resulting|leading|enabling|which)/i.test(result) ? ', ' : ', resulting in ') + result.replace(/^,\s*/, '');
      if (metric && !s.includes(metric)) s += ` (${metric})`;
      s = s.charAt(0).toUpperCase() + s.slice(1);
      return s.replace(/\s+/g, ' ').replace(/\.*$/, '.');
    };
    const upd = () => {
      const b = build();
      preview.textContent = b || 'Start answering to build your bullet…';
      add.disabled = !b || !ab.querySelector('[data-ab="verified"]').checked;
    };
    ab.addEventListener('input', upd); ab.addEventListener('change', upd);
    $('[data-ab-form]').addEventListener('submit', () => { hidden.value = (hidden.value ? hidden.value + '\n' : '') + build(); });
  }

  /* ---------- Quality Lab export check ---------- */
  const exportCheck = $('[data-export-check]');
  if (exportCheck) {
    exportCheck.addEventListener('click', async (e) => {
      const btn = e.target.closest('[data-format]');
      if (!btn) return;
      const out = $('[data-results]', exportCheck);
      btn.classList.add('is-busy');
      out.innerHTML = '<p class="small muted">Generating and re-reading the file…</p>';
      try {
        const res = await api(exportCheck.dataset.url, { format: btn.dataset.format });
        const data = await res.json();
        if (!res.ok) throw new Error(data.message || 'Check failed');
        out.innerHTML = `<div class="alert ${data.passed ? 'alert-success' : 'alert-warning'}"><div><strong>${data.passed ? 'Text extraction check passed' : 'Potential parsing risk detected'}</strong> (${esc(data.format.toUpperCase())}${data.pages ? `, ${data.pages} page${data.pages > 1 ? 's' : ''}` : ''})</div></div>` +
          data.checks.map((c) => `<div class="check-row"><span class="lvl ${c.ok ? 'lvl-pass' : 'lvl-warning'}">${c.ok ? '✓' : '!'}</span><div>${esc(c.label)}${c.detail ? `<div class="detail">${esc(c.detail)}</div>` : ''}</div></div>`).join('') +
          `<details class="mt-2"><summary class="small">Text extracted from the ${esc(data.format.toUpperCase())}</summary><pre class="plain-text mt-1">${esc(data.text)}</pre></details>`;
      } catch (err) {
        out.innerHTML = `<div class="alert alert-error">${esc(err.message)}</div>`;
      } finally { btn.classList.remove('is-busy'); }
    });
  }

  function debounce(fn, ms) { let t; return (...a) => { clearTimeout(t); t = setTimeout(() => fn(...a), ms); }; }

  /* =====================================================================
     AI assistance dialog (optional feature). Two steps: show exactly what
     would be sent → send only after consent → show suggestions to pick from.
     ===================================================================== */
  const AI = (function () {
    let dlg = null;
    function ensure() {
      if (dlg) return dlg;
      dlg = document.createElement('dialog');
      dlg.className = 'ai-dialog';
      dlg.setAttribute('aria-labelledby', 'ai-dlg-title');
      document.body.appendChild(dlg);
      dlg.addEventListener('click', (e) => { if (e.target === dlg || e.target.closest('[data-ai-close]')) dlg.close(); });
      return dlg;
    }
    function frame(title, body) {
      ensure().innerHTML = `<div class="ai-dlg-inner"><div class="ai-dlg-head"><h2 id="ai-dlg-title">✨ ${esc(title)}</h2><button type="button" class="icon-btn" data-ai-close aria-label="Close">✕</button></div><div class="ai-dlg-body">${body}</div></div>`;
      if (!dlg.open) dlg.showModal();
      return dlg;
    }
    const errorBox = (msg, link) => `<div class="alert alert-error" role="alert"><div>${esc(msg)}${link ? ` <a href="${esc(link)}">Open settings</a>` : ''}</div></div><p class="small muted">You can keep editing manually — nothing was changed.</p>`;

    async function open(opts) {
      frame(opts.title, '<p class="muted">Preparing…</p>');
      const res = await api(opts.urls.preview, opts.request);
      const p = await res.json().catch(() => ({}));
      if (!res.ok) { frame(opts.title, errorBox(p.message || 'AI assistance is unavailable right now.', p.settings_url)); return; }
      frame(opts.title, `
        <p class="small text-2 mb-2">This will be sent to <strong>${esc(p.provider)}</strong> (model <code>${esc(p.model)}</code>) using ${esc(p.scope)}. ${p.remaining_today} request${p.remaining_today === 1 ? '' : 's'} left today.</p>
        <ul class="small text-2">${p.excluded.map((x) => `<li>${esc(x)}</li>`).join('')}</ul>
        <details class="mb-2"><summary class="small"><strong>Show exactly what will be sent</strong></summary><pre class="plain-text ai-sends">${esc(p.sends)}</pre></details>
        ${p.needs_consent ? `<label class="check mb-2"><input type="checkbox" data-ai-consent> <span class="small">I agree to send this text to ${esc(p.provider)} for processing. I understand AI suggestions can be wrong and I will check them.</span></label>` : ''}
        <div class="form-actions"><button type="button" class="btn btn-primary" data-ai-send ${p.needs_consent ? 'disabled' : ''}>Send &amp; get suggestions</button><button type="button" class="btn btn-ghost" data-ai-close>Cancel</button></div>`);
      const send = $('[data-ai-send]', dlg), consent = $('[data-ai-consent]', dlg);
      if (consent) consent.addEventListener('change', () => { send.disabled = !consent.checked; });
      send.addEventListener('click', async () => {
        send.disabled = true; send.textContent = 'Working… this can take up to a minute';
        let r, out;
        try {
          r = await api(opts.urls.run, { preview_id: p.preview_id, consent: !!consent?.checked });
          out = await r.json().catch(() => ({}));
        } catch (e) { r = { ok: false }; out = { message: 'Network error.' }; }
        if (!r.ok) { frame(opts.title, errorBox(out.message || 'The AI request failed.')); return; }
        showResult(opts, out);
      });
    }

    function questionsHtml(qs, opts) {
      if (!qs || !qs.length) return '';
      if (opts && opts.answerable && $('[data-gap-custom]')) {
        return `<div class="hint-box mt-3"><p class="hint-title">Questions about this job</p><ul class="ai-answerable">${qs.map((q, i) => `<li>${esc(q)} <button type="button" class="btn btn-ghost btn-sm" data-ai-answer="${i}">Yes, I have this</button></li>`).join('')}</ul><p class="small muted mb-0">Answering “yes” takes you to <strong>Do you have this experience?</strong> on this page, where you say where you used it and whether it goes to your profile or only to this tailored resume. Your chosen suggestions are kept.</p></div>`;
      }
      return `<div class="hint-box mt-3"><p class="hint-title">Questions that could make this stronger</p><ul>${qs.map((q) => `<li>${esc(q)}</li>`).join('')}</ul><p class="small muted mb-0">Add real answers yourself. Suggestions that introduce new figures are discarded automatically.</p></div>`;
    }
    function requirementsHtml(reqs, opts) {
      if (!reqs || !reqs.length || !opts.urls || !opts.urls.requirements) return '';
      return `<div class="hint-box mt-3"><p class="hint-title">Requirements the automatic check missed</p>
        <p class="small text-2 mb-1">Tick the ones to add to this match. Each is quoted from the job ad; you then answer whether you have it.</p>
        ${reqs.map((r, i) => `<label class="check small ai-req"><input type="checkbox" data-ai-req="${i}" checked> <span><strong>${esc(r.name)}</strong> <span class="muted">(${esc(r.importance)})</span><br><span class="muted">“${esc(r.quote)}”</span></span></label>`).join('')}
        <p class="small mb-0 mt-1" style="color:var(--danger)" data-ai-req-error hidden>These could not be added. Please try again.</p>
        <button type="button" class="btn btn-soft btn-sm mt-1" data-ai-add-reqs>Add to this match</button></div>`;
    }
    function wireAnswers(qs) {
      $$('[data-ai-answer]', dlg).forEach((b) => b.addEventListener('click', () => {
        const box = $('[data-gap-custom]');
        dlg.close();
        box.open = true;
        const q = $('[data-gap-custom-q]', box);
        q.textContent = 'Answering: ' + qs[+b.dataset.aiAnswer];
        q.hidden = false;
        box.scrollIntoView({ behavior: 'smooth', block: 'center' });
        $('input[name="custom[skill]"]', box).focus({ preventScroll: true });
      }));
    }
    function showResult(opts, out) {
      const foot = `<p class="small muted mt-2 mb-0">Generated by ${esc(out.model)}. Check every suggestion before using it.</p>`;
      if (out.suggestions) {
        const removed = out.removed ? `<p class="small" style="color:var(--warning)">${out.removed} suggestion${out.removed > 1 ? 's were' : ' was'} discarded because ${out.removed > 1 ? 'they' : 'it'} added details not in your profile (${esc((out.removed_reasons || []).join(', '))}).</p>` : '';
        frame(opts.title, `${opts.original ? `<p class="small muted mb-1">Current</p><div class="ai-orig">${esc(opts.original)}</div>` : ''}
          <p class="small muted mb-1 mt-2">Suggestions</p>
          ${out.suggestions.map((s, i) => `<div class="ai-sugg"><textarea class="textarea" rows="${opts.kind === 'summary' ? 5 : 2}" data-ai-text="${i}" aria-label="Suggestion ${i + 1}">${esc(s.text)}</textarea><div class="row between wrap"><span class="small muted">${esc(s.note)}</span><button type="button" class="btn btn-soft btn-sm" data-ai-use="${i}">Use this</button></div></div>`).join('')}
          ${removed}${questionsHtml(out.questions)}${foot}`);
        $$('[data-ai-use]', dlg).forEach((b) => b.addEventListener('click', () => { opts.onUse($(`[data-ai-text="${b.dataset.aiUse}"]`, dlg).value.trim()); dlg.close(); }));
        return;
      }
      if (out.rewrites) {
        const removed = out.removed ? `<p class="small" style="color:var(--warning)">${out.removed} suggestion${out.removed > 1 ? 's were' : ' was'} discarded because ${out.removed > 1 ? 'they' : 'it'} added details not in your profile (${esc((out.removed_reasons || []).join(', '))}).</p>` : '';
        const pick = (id, label) => `<label class="check small"><input type="checkbox" data-ai-pick="${id}"> <span>${label}</span></label>`;
        frame(opts.title, `<p class="small text-2">Tick the suggestions you want and edit them if needed. Nothing changes until you ${esc(opts.applyLabel || 'apply')}.</p>
          ${out.summary ? `<div class="ai-sugg"><p class="small muted mb-1">Tailored summary</p><textarea class="textarea" rows="4" data-ai-summary-text aria-label="Suggested summary">${esc(out.summary)}</textarea>${pick('summary', 'Use as the summary')}</div>` : ''}
          ${out.rewrites.map((w, i) => `<div class="ai-sugg"><p class="small muted mb-1">Current</p><div class="ai-orig">${esc(w.original)}</div><textarea class="textarea mt-1" rows="2" data-ai-text="${i}" aria-label="Suggested wording ${i + 1}">${esc(w.text)}</textarea><div class="row between wrap"><span class="small muted">${esc(w.note)}</span>${pick(i, 'Use this')}</div></div>`).join('')}
          ${!out.rewrites.length && !out.summary ? '<p class="small muted">No wording changes suggested.</p>' : ''}
          ${removed}
          ${out.advice && out.advice.length ? `<div class="hint-box mt-3"><p class="hint-title">Advice</p><ul>${out.advice.map((a) => `<li>${esc(a)}</li>`).join('')}</ul></div>` : ''}
          ${requirementsHtml(out.requirements, opts)}
          ${questionsHtml(out.questions, opts)}
          <div class="form-actions">${out.rewrites.length || out.summary ? '<button type="button" class="btn btn-primary" data-ai-use-picked disabled>Add selected</button>' : ''}<button type="button" class="btn btn-ghost" data-ai-close>Close</button></div>${foot}`);
        wireAnswers(out.questions || []);
        const picks = () => $$('[data-ai-pick]', dlg).filter((c) => c.checked);
        const chosenNow = () => {
          const chosen = { rewrites: [], summary: '' };
          picks().forEach((c) => {
            if (c.dataset.aiPick === 'summary') chosen.summary = $('[data-ai-summary-text]', dlg).value.trim();
            else chosen.rewrites.push({ original: out.rewrites[+c.dataset.aiPick].original, text: $(`[data-ai-text="${c.dataset.aiPick}"]`, dlg).value.trim() });
          });
          chosen.rewrites = chosen.rewrites.filter((w) => w.text);
          return chosen;
        };
        const addBtn = $('[data-ai-use-picked]', dlg);
        if (addBtn) {
          $$('[data-ai-pick]', dlg).forEach((c) => c.addEventListener('change', () => { addBtn.disabled = !picks().length; }));
          addBtn.addEventListener('click', () => { opts.onUse(chosenNow()); dlg.close(); });
        }
        const reqBtn = $('[data-ai-add-reqs]', dlg);
        if (reqBtn) {
          const reqPicks = () => $$('[data-ai-req]', dlg).filter((c) => c.checked);
          $$('[data-ai-req]', dlg).forEach((c) => c.addEventListener('change', () => { reqBtn.disabled = !reqPicks().length; }));
          reqBtn.addEventListener('click', async () => {
            reqBtn.disabled = true;
            if (picks().length) opts.onUse(chosenNow()); // keep ticked wording suggestions across the reload
            const items = reqPicks().map((c) => out.requirements[+c.dataset.aiReq]);
            const res = await api(opts.urls.requirements, { items });
            if (res.ok) { location.hash = 'experience-questions'; location.reload(); return; }
            reqBtn.disabled = false;
            $('[data-ai-req-error]', dlg).hidden = false;
          });
        }
        return;
      }
      if (out.paragraphs) {
        frame(opts.title, `<p class="small text-2">Edit freely. Highlighted paragraphs mention details we couldn't find in your profile — check or remove them.</p>
          <textarea class="textarea" rows="16" data-ai-letter aria-label="Draft cover letter">${esc(out.paragraphs.join('\n\n'))}</textarea>
          ${out.flags && out.flags.length ? `<div class="alert alert-warning mt-2"><div>${out.flags.map((f) => `Paragraph ${f.paragraph}: ${esc(f.terms.join(', '))}`).join('<br>')}</div></div>` : ''}
          ${questionsHtml(out.questions)}
          <div class="form-actions"><button type="button" class="btn btn-primary" data-ai-use-letter>Put in cover letter field</button><button type="button" class="btn btn-ghost" data-ai-close>Discard</button></div>${foot}`);
        $('[data-ai-use-letter]', dlg).addEventListener('click', () => { opts.onUse($('[data-ai-letter]', dlg).value); dlg.close(); });
        return;
      }
      frame(opts.title, `<ol class="ai-questions">${out.questions.map((q) => `<li><strong>${esc(q.question)}</strong><br><span class="small text-2">${esc(q.why)}</span><br><span class="small muted">Prepare with: ${esc(q.prepare_with)}</span></li>`).join('')}</ol>
        <div class="form-actions"><button type="button" class="btn btn-primary" data-ai-use-q>Add to notes</button><button type="button" class="btn btn-ghost" data-ai-close>Close</button></div>${foot}`);
      $('[data-ai-use-q]', dlg).addEventListener('click', () => { opts.onUse('Interview preparation:\n' + out.questions.map((q, i) => `${i + 1}. ${q.question}`).join('\n')); dlg.close(); });
    }
    return { open };
  })();

  /* AI helpers on the application page */
  (function () {
    const box = $('[data-ai-app]');
    if (!box) return;
    const cfg = JSON.parse(box.dataset.aiApp);
    $$('[data-ai-action]', box).forEach((btn) => btn.addEventListener('click', () => {
      const action = btn.dataset.aiAction;
      AI.open({
        title: action === 'cover_letter' ? 'Draft a cover letter' : 'Interview questions',
        urls: cfg.urls, kind: action,
        request: { action, application_id: cfg.applicationId, redact_orgs: $('[data-ai-redact]', box)?.checked },
        onUse: (text) => {
          const ta = document.getElementById(action === 'cover_letter' ? 'f_cover_letter' : 'f_notes');
          if (!ta) return;
          ta.value = action === 'cover_letter' ? text : (ta.value.trim() ? ta.value.trim() + '\n\n' : '') + text;
          ta.focus(); ta.dispatchEvent(new Event('input', { bubbles: true }));
          const note = $('[data-ai-unsaved]', box); if (note) note.hidden = false;
        },
      });
    }));
  })();

  /* AI tailoring (job match) and country suggestions: the chosen rewrites travel with the page's form
     as hidden fields and are applied only when the user submits it (AI-09). */
  $$('[data-ai-panel]').forEach((panel) => {
    const cfg = JSON.parse(panel.dataset.aiPanel);
    const form = panel.closest('form');
    const box = $('[data-ai-chosen]', panel);
    // Kept for this tab, so answering the experience questions (a page reload) does not lose the user's picks.
    const storeKey = cfg.request.report_id ? `rp-ai-chosen:${cfg.request.report_id}` : null;
    const keep = (value) => { if (!storeKey) return; try { sessionStorage.setItem(storeKey, JSON.stringify(value)); } catch (e) { /* storage unavailable */ } };
    const render = (chosen) => {
      keep(chosen);
      box.innerHTML = '';
      const n = chosen.rewrites.length + (chosen.summary ? 1 : 0);
      if (!n) { box.hidden = true; return; }
      const add = (name, value) => { const i = document.createElement('input'); i.type = 'hidden'; i.name = name; i.value = value; box.appendChild(i); };
      chosen.rewrites.forEach((w, i) => { add(`ai_rewrites[${i}][original]`, w.original); add(`ai_rewrites[${i}][text]`, w.text); });
      if (chosen.summary) add('ai_summary', chosen.summary);
      const p = document.createElement('p'); p.className = 'small mb-0'; p.setAttribute('role', 'status');
      p.innerHTML = `<strong>${n} AI suggestion${n > 1 ? 's' : ''}</strong> will be applied when you ${esc(cfg.applyLabel)}. <button type="button" class="btn btn-ghost btn-sm" data-ai-clear>Remove</button>`;
      box.appendChild(p); box.hidden = false;
      $('[data-ai-clear]', box).addEventListener('click', () => render({ rewrites: [], summary: '' }));
    };
    $('[data-ai-panel-open]', panel).addEventListener('click', () => {
      const request = Object.assign({}, cfg.request, { redact_orgs: !!$('[data-ai-redact]', panel)?.checked });
      if (cfg.countryField && form) request.country = form.elements[cfg.countryField]?.value;
      AI.open({ title: cfg.title, urls: cfg.urls, kind: cfg.request.action, applyLabel: cfg.applyLabel, answerable: !!cfg.answerable, request, onUse: render });
    });
    if (storeKey) {
      try { const saved = JSON.parse(sessionStorage.getItem(storeKey) || 'null'); if (saved && (saved.rewrites || []).length + (saved.summary ? 1 : 0)) render(saved); } catch (e) { /* ignore */ }
      if (form) form.addEventListener('submit', () => keep({ rewrites: [], summary: '' }));
    }
  });

  /* "Do you have this experience?": the AI drafts "What did you do?" for the chosen role or project,
     in the style of its existing bullets. The user edits it; it is saved only with the form. */
  $$('[data-ai-gap-cfg]').forEach((form) => {
    const cfg = JSON.parse(form.dataset.aiGapCfg);
    const note = (btn) => $('[data-ai-gap-note]', btn.parentElement);
    const sync = (btn) => {
      const where = $(`select[name="answers[${btn.dataset.aiGap}][where]"]`, form);
      const usable = !!where && where.value !== 'skills';
      btn.disabled = !usable;
      const n = note(btn);
      if (n) n.textContent = usable ? 'Drafted from your profile, in the style of that role’s bullets. Edit it before saving.' : 'Choose a role or project above, so the AI knows where the bullet goes.';
    };
    $$('[data-ai-gap]', form).forEach((btn) => {
      const key = btn.dataset.aiGap;
      const where = $(`select[name="answers[${key}][where]"]`, form);
      const input = $(`input[name="answers[${key}][detail]"]`, form);
      if (!where || !input) { btn.hidden = true; return; }
      sync(btn);
      where.addEventListener('change', () => sync(btn));
      btn.addEventListener('click', () => {
        if (where.value === 'skills') { sync(btn); return; }
        const draft = input.value.trim();
        AI.open({
          title: `Write it with AI: ${btn.dataset.requirement}`, urls: cfg.urls, kind: 'bullet', original: draft || null,
          request: { action: 'gap_bullet', report_id: cfg.report_id, key, where: where.value, draft },
          onUse: (text) => { input.value = text.slice(0, +input.maxLength > 0 ? +input.maxLength : text.length); input.focus(); input.dispatchEvent(new Event('input', { bubbles: true })); },
        });
      });
    });
  });

  /* Provider form: show fields relevant to the chosen provider */
  $$('[data-ai-form]').forEach((form) => {
    const sel = $('[data-ai-provider]', form); if (!sel) return;
    const sync = () => $$('[data-ai-only]', form).forEach((el) => { el.hidden = el.dataset.aiOnly !== sel.value; });
    sel.addEventListener('change', sync); sync();
  });

  /* =====================================================================
     Resume editor
     ===================================================================== */
  const root = $('[data-editor]');
  if (!root) return;
  const boot = JSON.parse($('#editor-data').textContent);
  let state = boot.content;
  let revision = boot.revision;
  let selected = 'contact';
  const history = { past: [], future: [] };
  let lastSnapshot = JSON.stringify(state);

  const FIELDS = {
    experience: [['title', 'Job title'], ['org', 'Employer'], ['location', 'Location'], ['dates'], ['description', 'Context', 'textarea'], ['bullets', 'Achievements (one per line)', 'bullets'], ['tags', 'Tools (comma separated)', 'tags']],
    education: [['title', 'Qualification'], ['org', 'Institution'], ['location', 'Location'], ['dates'], ['bullets', 'Details (one per line)', 'bullets']],
    projects: [['title', 'Project name'], ['subtitle', 'Your role'], ['url', 'Link', 'url'], ['dates'], ['bullets', 'Description (one point per line)', 'bullets'], ['tags', 'Technologies (comma separated)', 'tags']],
    skills: [['title', 'Skill'], ['subtitle', 'Category (groups skills)']],
    certifications: [['title', 'Certification'], ['org', 'Issuer'], ['date', 'Issued', 'month'], ['url', 'Credential link', 'url']],
    languages: [['title', 'Language'], ['subtitle', 'Level']],
    awards: [['title', 'Award'], ['org', 'Awarded by'], ['date', 'Date', 'month'], ['description', 'Description', 'textarea']],
    volunteering: [['title', 'Role'], ['org', 'Organisation'], ['dates'], ['description', 'Description', 'textarea']],
    publications: [['title', 'Title'], ['org', 'Publisher / venue'], ['date', 'Date', 'month'], ['url', 'Link', 'url']],
  };
  const ACCENTS = ['#1f5eff', '#0b1a3d', '#0f766e', '#7c3aed', '#b45309', '#be123c', '#334155', '#2563eb'];

  const list = $('[data-section-list]', root), fixed = $('[data-fixed-list]', root), panel = $('[data-panel-root]', root);
  const frame = $('[data-preview]', root), status = $('[data-save-status]', root);
  const undoBtn = $('[data-undo]', root), redoBtn = $('[data-redo]', root);

  function newKey() { return Math.random().toString(36).slice(2, 12); }
  function section(id) { return state.sections.find((s) => s.id === id); }

  /* ----- change pipeline: history → preview → autosave ----- */
  const pushHistory = debounce(() => {
    const snap = JSON.stringify(state);
    if (snap === lastSnapshot) return;
    history.past.push(lastSnapshot);
    if (history.past.length > 100) history.past.shift();
    history.future = [];
    lastSnapshot = snap;
    updateUndo();
  }, 600);
  function changed(opts = {}) {
    pushHistory();
    schedulePreview();
    scheduleSave();
    if (opts.sections) renderSections();
    if (opts.panel) renderPanel();
  }
  function updateUndo() { undoBtn.disabled = !history.past.length; redoBtn.disabled = !history.future.length; }
  function restore(snap) { state = JSON.parse(snap); lastSnapshot = snap; renderSections(); renderPanel(); schedulePreview(); scheduleSave(); updateUndo(); }
  undoBtn.addEventListener('click', () => { if (!history.past.length) return; history.future.push(JSON.stringify(state)); restore(history.past.pop()); });
  redoBtn.addEventListener('click', () => { if (!history.future.length) return; history.past.push(JSON.stringify(state)); restore(history.future.pop()); });
  document.addEventListener('keydown', (e) => {
    if (!(e.ctrlKey || e.metaKey) || e.key.toLowerCase() !== 'z') return;
    if (e.target.matches('input, textarea')) return; // native field undo first
    e.preventDefault(); (e.shiftKey ? redoBtn : undoBtn).click();
  });

  /* ----- preview ----- */
  let previewSeq = 0;
  const schedulePreview = debounce(renderPreview, 350);
  async function renderPreview() {
    const seq = ++previewSeq;
    try {
      const res = await api(boot.urls.render, { content: state }, { accept: 'text/html' });
      if (!res.ok || seq !== previewSeq) return;
      const html = await res.text();
      const scroll = frame.contentWindow ? frame.contentWindow.scrollY : 0;
      frame.onload = () => { try { frame.contentWindow.scrollTo(0, scroll); applyZoom(); } catch (e) { /* ignore */ } };
      frame.srcdoc = html;
    } catch (e) { /* preview is best-effort */ }
  }
  const zoomSel = $('[data-zoom]', root);
  function applyZoom() {
    try {
      const doc = frame.contentDocument, page = doc.querySelector('.page');
      let z = parseFloat(zoomSel.value);
      if (zoomSel.value === 'fit' && page) {
        doc.body.style.zoom = 1;
        z = Math.min(1.15, (frame.clientWidth - 32) / page.offsetWidth);
      }
      doc.body.style.zoom = z || 1;
    } catch (e) { /* ignore */ }
  }
  zoomSel.addEventListener('change', applyZoom);
  window.addEventListener('resize', () => { if (zoomSel.value === 'fit') applyZoom(); });

  /* ----- autosave with optimistic locking ----- */
  let saving = false, pending = false;
  const scheduleSave = debounce(save, 1200);
  function setStatus(kind, text) {
    status.className = 'save-status ' + (kind || '');
    status.innerHTML = (kind === 'saved' ? '✓ ' : kind === 'error' ? '! ' : '') + `<span>${esc(text)}</span>`;
  }
  async function save() {
    if (saving) { pending = true; return; }
    saving = true; setStatus('', 'Saving…');
    try {
      const res = await api(boot.urls.autosave, { content: state, revision });
      const data = await res.json().catch(() => ({}));
      if (res.status === 409) {
        $('[data-conflict]', root).classList.add('show');
        conflictData = data; setStatus('error', 'Not saved — conflict');
      } else if (!res.ok) {
        setStatus('error', data.message || 'Save failed — retrying');
        setTimeout(scheduleSave, 4000);
      } else {
        revision = data.revision; setStatus('saved', 'Saved just now');
        const cov = $('[data-job-coverage]', root);
        if (cov && typeof data.coverage === 'number') {
          cov.classList.remove('badge-success', 'badge-warning', 'badge-danger');
          cov.classList.add(data.coverage >= 70 ? 'badge-success' : data.coverage >= 45 ? 'badge-warning' : 'badge-danger');
          $('[data-job-coverage-value]', cov).textContent = data.coverage + '%';
        }
        clearTimeout(savedTimer); savedTimer = setTimeout(() => setStatus('saved', 'All changes saved'), 15000);
      }
    } catch (e) {
      setStatus('error', 'Offline — will retry'); setTimeout(scheduleSave, 5000);
    } finally {
      saving = false;
      if (pending) { pending = false; scheduleSave(); }
    }
  }
  let savedTimer, conflictData = null;
  $('[data-conflict-load]', root).addEventListener('click', () => {
    if (!conflictData) return;
    revision = conflictData.revision; state = conflictData.content; lastSnapshot = JSON.stringify(state);
    $('[data-conflict]', root).classList.remove('show'); renderSections(); renderPanel(); renderPreview(); setStatus('saved', 'Loaded latest');
  });
  $('[data-conflict-keep]', root).addEventListener('click', () => {
    if (!conflictData) return;
    revision = conflictData.revision; $('[data-conflict]', root).classList.remove('show'); save();
  });
  window.addEventListener('beforeunload', (e) => { if (status.textContent.includes('Saving') || status.classList.contains('error')) { e.preventDefault(); e.returnValue = ''; } });
  // Flush pending saves before export downloads.
  $$('[data-export]', root).forEach((a) => a.addEventListener('click', async (e) => { e.preventDefault(); await save(); window.location = a.href; }));

  /* ----- rename & snapshot ----- */
  const titleInput = $('[data-rename]', root);
  titleInput.addEventListener('change', async () => {
    const t = titleInput.value.trim(); if (!t) return;
    const res = await api(boot.urls.rename, { title: t });
    setStatus(res.ok ? 'saved' : 'error', res.ok ? 'Renamed' : 'Rename failed');
  });
  $('[data-snapshot]', root).addEventListener('click', async () => {
    const summary = window.prompt('Describe this version (optional):', 'Manual save');
    if (summary === null) return;
    await save();
    const res = await api(boot.urls.snapshot, { summary });
    setStatus(res.ok ? 'saved' : 'error', res.ok ? 'Version saved' : 'Could not save version');
  });

  /* ----- section list (left) ----- */
  function renderSections() {
    list.innerHTML = state.sections.map((s, i) => `
      <li class="sec-item ${selected === s.id ? 'active' : ''} ${s.visible ? '' : 'is-hidden'}" draggable="true" data-id="${esc(s.id)}">
        <span class="grip" aria-hidden="true">⠿</span>
        <button type="button" class="sec-name" data-select="${esc(s.id)}" aria-current="${selected === s.id}">${esc(s.label)}${s.items ? ` <span class="muted small">${s.items.filter((x) => x.visible).length}</span>` : ''}</button>
        <button type="button" class="mini" data-move="up" data-i="${i}" aria-label="Move ${esc(s.label)} up" ${i === 0 ? 'disabled' : ''}>▲</button>
        <button type="button" class="mini" data-move="down" data-i="${i}" aria-label="Move ${esc(s.label)} down" ${i === state.sections.length - 1 ? 'disabled' : ''}>▼</button>
        <button type="button" class="mini" data-vis="${esc(s.id)}" aria-pressed="${s.visible}" aria-label="${s.visible ? 'Hide' : 'Show'} ${esc(s.label)}" title="${s.visible ? 'Visible' : 'Hidden'}">${s.visible ? '👁' : '⊘'}</button>
      </li>`).join('');
    fixed.innerHTML = [['contact', 'Header & contact'], ['design', 'Design & layout']].map(([id, label]) =>
      `<li class="sec-item ${selected === id ? 'active' : ''}"><button type="button" class="sec-name" data-select="${id}">${label}</button></li>`).join('');
  }
  root.addEventListener('click', (e) => {
    const sel = e.target.closest('[data-select]');
    if (sel) { selected = sel.dataset.select; renderSections(); renderPanel(); showTab('right'); return; }
    const mv = e.target.closest('[data-move]');
    if (mv) {
      const i = +mv.dataset.i, j = mv.dataset.move === 'up' ? i - 1 : i + 1;
      if (j < 0 || j >= state.sections.length) return;
      [state.sections[i], state.sections[j]] = [state.sections[j], state.sections[i]];
      changed({ sections: true });
      list.querySelector(`[data-i="${j}"][data-move="${mv.dataset.move}"]`)?.focus();
      return;
    }
    const vis = e.target.closest('[data-vis]');
    if (vis) { const s = section(vis.dataset.vis); s.visible = !s.visible; changed({ sections: true, panel: selected === s.id }); }
  });
  // Drag-and-drop reordering (optional enhancement — arrows work everywhere).
  let dragId = null;
  list.addEventListener('dragstart', (e) => { const li = e.target.closest('.sec-item'); if (!li) return; dragId = li.dataset.id; li.classList.add('dragging'); });
  list.addEventListener('dragend', () => { dragId = null; renderSections(); });
  list.addEventListener('dragover', (e) => {
    e.preventDefault();
    const over = e.target.closest('.sec-item'); if (!over || !dragId || over.dataset.id === dragId) return;
    const from = state.sections.findIndex((s) => s.id === dragId), to = state.sections.findIndex((s) => s.id === over.dataset.id);
    const [moved] = state.sections.splice(from, 1); state.sections.splice(to, 0, moved);
    changed(); renderSections(); list.querySelector(`[data-id="${dragId}"]`)?.classList.add('dragging');
  });

  /* ----- right panel ----- */
  const input = (label, path, value, type = 'text', extra = '') => {
    const id = 'e_' + path.replace(/[^a-z0-9]/gi, '_');
    if (type === 'textarea' || type === 'bullets') {
      return `<div class="field"><label class="label" for="${id}">${esc(label)}</label><textarea class="textarea" id="${id}" data-path="${esc(path)}" data-kind="${type}" rows="${type === 'bullets' ? 5 : 3}" ${extra}>${esc(type === 'bullets' ? (value || []).join('\n') : value)}</textarea></div>`;
    }
    if (type === 'tags') return `<div class="field"><label class="label" for="${id}">${esc(label)}</label><input class="input" id="${id}" data-path="${esc(path)}" data-kind="tags" value="${esc((value || []).join(', '))}"></div>`;
    return `<div class="field"><label class="label" for="${id}">${esc(label)}</label><input class="input" type="${type}" id="${id}" data-path="${esc(path)}" value="${esc(value)}" ${type === 'month' ? 'placeholder="YYYY-MM"' : ''} ${extra}></div>`;
  };

  function renderPanel() {
    if (selected === 'contact') return renderContact();
    if (selected === 'design') return renderDesign();
    const s = section(selected);
    if (!s) { selected = 'contact'; return renderContact(); }
    let html = `<p class="panel-title">Section settings</p>${input('Heading', `sections.${s.id}.label`, s.label)}`;
    html += `<label class="check mb-2"><input type="checkbox" data-path="sections.${esc(s.id)}.visible" data-kind="bool" ${s.visible ? 'checked' : ''}> <span>Show this section</span></label>`;
    if (s.type === 'summary') {
      html += input('Content', `sections.${s.id}.text`, s.text, 'textarea', 'rows="7" data-hintable');
      if (boot.ai && boot.ai.available) html += `<button type="button" class="btn btn-soft btn-sm mb-2" data-ai-summary="${esc(s.id)}">✨ Suggest wording</button>`;
      html += `<div class="counter" data-count>${(s.text || '').trim().split(/\s+/).filter(Boolean).length} words · aim for 40–90</div>`;
    } else {
      html += `<p class="panel-title mt-3">Entries</p>`;
      html += s.items.map((it, idx) => itemCard(s, it, idx)).join('') || '<p class="small muted">No entries in this version.</p>';
      html += `<button type="button" class="btn btn-soft btn-sm btn-block" data-add-item="${esc(s.id)}">+ Add entry to this version</button>
        <p class="small muted mt-2">Edits here change this version only. To change your master record, edit your <a href="${esc(document.querySelector('meta[name=app-url]').content)}/profile">Career Profile</a>.</p>`;
    }
    html += `<div class="hint-box" data-hints hidden><p class="hint-title">💡 Writing suggestions</p><ul></ul></div>`;
    panel.innerHTML = html;
    refreshHints();
  }
  function itemCard(s, it, idx) {
    const base = `sections.${s.id}.items.${idx}`;
    const fields = (FIELDS[s.type] || FIELDS.awards).map(([key, label, type]) => {
      if (key === 'dates') {
        return `<div class="form-grid"><div class="col-6">${input('Start', `${base}.start`, it.start, 'month')}</div><div class="col-6">${input('End', `${base}.end`, it.end, 'month', it.current ? 'disabled' : '')}</div></div>
          <label class="check mb-2"><input type="checkbox" data-path="${base}.current" data-kind="bool" ${it.current ? 'checked' : ''}> <span>Current / ongoing</span></label>`;
      }
      const field = input(label, `${base}.${key}`, it[key], type || 'text', type === 'bullets' ? 'data-hintable' : '');
      if (type === 'bullets' && boot.ai && boot.ai.available && ['experience', 'projects', 'volunteering'].includes(s.type) && (it.bullets || []).length) {
        return field + `<div class="ai-bullets"><span class="small muted">✨ Suggest wording for:</span>${it.bullets.map((b, bi) => `<button type="button" class="chip neutral" data-ai-bullet data-s="${esc(s.id)}" data-idx="${idx}" data-b="${bi}" title="${esc(b)}">${esc(b.length > 38 ? b.slice(0, 36) + '…' : b)}</button>`).join('')}</div>`;
      }
      return field;
    }).join('');
    const title = it.title || '(untitled)';
    return `<details class="item-card ${it.visible ? '' : 'is-hidden'}" data-k="${esc(it.k)}" ${openItems.has(it.k) ? 'open' : ''}>
      <summary><span class="t">${esc(title)}${it.org ? ` <span class="muted">· ${esc(it.org)}</span>` : ''}</span>
        <button type="button" class="mini btn btn-ghost btn-sm btn-icon" data-item-move="up" data-s="${esc(s.id)}" data-idx="${idx}" aria-label="Move up">▲</button>
        <button type="button" class="mini btn btn-ghost btn-sm btn-icon" data-item-move="down" data-s="${esc(s.id)}" data-idx="${idx}" aria-label="Move down">▼</button>
        <button type="button" class="mini btn btn-ghost btn-sm btn-icon" data-item-vis data-s="${esc(s.id)}" data-idx="${idx}" aria-label="${it.visible ? 'Hide' : 'Show'} entry" title="${it.visible ? 'Hide in this version' : 'Show'}">${it.visible ? '👁' : '⊘'}</button>
      </summary>
      <div class="inner">${fields}
        ${it.sid && !it.sid.startsWith('evidence') ? '<p class="small muted mb-2">Linked to your Career Profile.</p>' : ''}
        <button type="button" class="btn btn-danger-ghost btn-sm" data-item-remove data-s="${esc(s.id)}" data-idx="${idx}">Remove from this version</button>
      </div></details>`;
  }
  const openItems = new Set();
  panel.addEventListener('toggle', (e) => { const d = e.target.closest('.item-card'); if (d) (d.open ? openItems.add(d.dataset.k) : openItems.delete(d.dataset.k)); }, true);

  function renderContact() {
    const c = state.contact;
    panel.innerHTML = `<p class="panel-title">Header &amp; contact</p>
      ${input('Full name', 'contact.name', c.name)}${input('Headline', 'contact.headline', c.headline)}
      <div class="form-grid"><div class="col-6">${input('Email', 'contact.email', c.email, 'email')}</div><div class="col-6">${input('Phone', 'contact.phone', c.phone)}</div></div>
      ${input('Location', 'contact.location', c.location)}${input('LinkedIn', 'contact.linkedin', c.linkedin, 'url')}${input('GitHub', 'contact.github', c.github, 'url')}${input('Website', 'contact.website', c.website, 'url')}
      ${input('Work authorisation (optional)', 'contact.work_authorization', c.work_authorization, 'text', 'placeholder="Only if relevant, e.g. Eligible to work in the UK"')}
      <p class="small muted">Contact details are placed in the document body, not in page headers, so parsers can read them.</p>
      <div class="hint-box" data-hints hidden><p class="hint-title">💡 Suggestions</p><ul></ul></div>`;
    refreshHints();
  }
  function renderDesign() {
    const st = state.settings, tpls = boot.templates;
    panel.innerHTML = `<p class="panel-title">Template</p>
      <div class="option-cards" style="grid-template-columns:1fr 1fr">${Object.entries(tpls).map(([slug, t]) => `<label class="option-card"><input type="radio" name="tpl" value="${slug}" data-template ${st.template === slug ? 'checked' : ''}><span><strong>${esc(t.name)}</strong><br><small class="muted">${t.ats === 'strong' ? 'ATS-oriented' : (t.ats === 'moderate' ? 'Moderate risk' : 'Higher risk')}</small></span></label>`).join('')}</div>
      <p class="small muted mt-1">${esc(tpls[st.template]?.style || '')}. Switching templates never changes your content.</p>
      <p class="panel-title mt-3">Accent colour</p>
      <div class="swatches">${ACCENTS.map((a) => `<button type="button" class="swatch" style="background:${a}" data-accent="${a}" aria-pressed="${st.accent === a}" aria-label="Accent ${a}"></button>`).join('')}</div>
      <p class="panel-title mt-3">Typeface</p>
      <div class="segmented" role="group" aria-label="Typeface">${[['sans', 'Sans'], ['serif', 'Serif']].map(([v, l]) => `<button type="button" data-set="font" data-val="${v}" aria-pressed="${st.font === v}">${l}</button>`).join('')}</div>
      <p class="panel-title mt-3">Density</p>
      <div class="segmented" role="group" aria-label="Density">${[['compact', 'Compact'], ['normal', 'Normal'], ['relaxed', 'Relaxed']].map(([v, l]) => `<button type="button" data-set="density" data-val="${v}" aria-pressed="${st.density === v}">${l}</button>`).join('')}</div>
      <div class="form-grid mt-3"><div class="col-6 field"><label class="label" for="d_date">Date style</label><select class="select" id="d_date" data-path="settings.date_format">${[['M Y', 'Mar 2024'], ['F Y', 'March 2024'], ['m/Y', '03/2024'], ['Y-m', '2024-03'], ['Y', '2024']].map(([v, l]) => `<option value="${v}" ${st.date_format === v ? 'selected' : ''}>${l}</option>`).join('')}</select></div>
      <div class="col-6 field"><label class="label" for="d_page">Paper</label><select class="select" id="d_page" data-path="settings.page_size">${['A4', 'Letter'].map((v) => `<option ${st.page_size === v ? 'selected' : ''}>${v}</option>`).join('')}</select></div>
      <div class="col-12 field"><label class="label" for="d_sp">Spelling variant</label><select class="select" id="d_sp" data-path="settings.spelling"><option value="en-US" ${st.spelling === 'en-US' ? 'selected' : ''}>US English</option><option value="en-GB" ${st.spelling === 'en-GB' ? 'selected' : ''}>UK English</option></select><div class="help">Use Country Lens to convert existing spelling.</div></div></div>`;
    updateAtsAlt();
  }
  function updateAtsAlt() { const alt = $('[data-ats-alt]', root); if (alt) alt.hidden = boot.templates[state.settings.template]?.ats === 'strong'; }

  // Generic binding: data-path="sections.<id>.items.<idx>.field" etc.
  function setPath(path, raw, kind) {
    const parts = path.split('.');
    let obj = state;
    if (parts[0] === 'sections') { obj = section(parts[1]); parts.splice(0, 2); if (parts[0] === 'items') { obj = obj.items[+parts[1]]; parts.splice(0, 2); } }
    else { obj = state[parts[0]]; parts.splice(0, 1); }
    const key = parts[0];
    let val = raw;
    if (kind === 'bullets') val = raw.split('\n').map((x) => x.replace(/^\s*[•\-*]\s*/, '').trim()).filter(Boolean);
    else if (kind === 'tags') val = raw.split(',').map((x) => x.trim()).filter(Boolean);
    obj[key] = val;
    return obj;
  }
  panel.addEventListener('input', (e) => {
    const el = e.target.closest('[data-path]'); if (!el || el.type === 'checkbox') return;
    const kind = el.dataset.kind;
    // Keep raw text while typing in bullet/tag fields; parse on every keystroke for state.
    setPath(el.dataset.path, el.value, kind);
    if (el.dataset.path.endsWith('.label') || el.dataset.path.endsWith('.title') || el.dataset.path.endsWith('.org')) renderSections();
    if (el.dataset.path.endsWith('.text')) { const n = el.value.trim().split(/\s+/).filter(Boolean).length; const c = $('[data-count]', panel); if (c) c.textContent = `${n} words · aim for 40–90`; }
    changed(); debouncedHints();
  });
  panel.addEventListener('change', (e) => {
    const el = e.target;
    if (el.matches('[data-template]')) {
      const t = boot.templates[el.value];
      state.settings.template = el.value; state.settings.accent = t.accent; state.settings.font = t.font;
      changed({ panel: true }); return;
    }
    if (el.matches('[data-path]') && el.type === 'checkbox') {
      const obj = setPath(el.dataset.path, el.checked, 'bool');
      if (el.dataset.path.endsWith('.current') && obj.current) obj.end = '';
      changed({ sections: true, panel: true }); return;
    }
    if (el.matches('select[data-path]')) { setPath(el.dataset.path, el.value); changed(); }
  });
  panel.addEventListener('click', (e) => {
    const acc = e.target.closest('[data-accent]');
    if (acc) { state.settings.accent = acc.dataset.accent; changed({ panel: true }); return; }
    const set = e.target.closest('[data-set]');
    if (set) { state.settings[set.dataset.set] = set.dataset.val; changed({ panel: true }); return; }
    const add = e.target.closest('[data-add-item]');
    if (add) {
      const s = section(add.dataset.addItem);
      const it = { k: newKey(), sid: '', title: '', subtitle: '', org: '', location: '', start: '', end: '', current: false, date: '', description: '', bullets: [], tags: [], url: '', visible: true };
      s.items.push(it); s.visible = true; openItems.add(it.k);
      changed({ sections: true, panel: true });
      panel.querySelector(`[data-k="${it.k}"] input`)?.focus();
      return;
    }
    const mv = e.target.closest('[data-item-move]');
    if (mv) {
      e.preventDefault();
      const s = section(mv.dataset.s), i = +mv.dataset.idx, j = mv.dataset.itemMove === 'up' ? i - 1 : i + 1;
      if (j < 0 || j >= s.items.length) return;
      [s.items[i], s.items[j]] = [s.items[j], s.items[i]]; changed({ panel: true }); return;
    }
    const vis = e.target.closest('[data-item-vis]');
    if (vis) { e.preventDefault(); const it = section(vis.dataset.s).items[+vis.dataset.idx]; it.visible = !it.visible; changed({ sections: true, panel: true }); return; }
    const aiB = e.target.closest('[data-ai-bullet]');
    if (aiB) {
      const s = section(aiB.dataset.s), it = s.items[+aiB.dataset.idx], bi = +aiB.dataset.b, original = it.bullets[bi];
      AI.open({
        title: 'Improve achievement wording', urls: boot.ai.urls, kind: 'bullet', original,
        request: { action: 'bullet', resume_id: boot.resumeId, redact_orgs: !!boot.ai.redact, input: { text: original, title: it.title, org: it.org, tags: it.tags || [], siblings: it.bullets.filter((_, j) => j !== bi) } },
        onUse: (text) => { if (it.bullets[bi] !== original) return; it.bullets[bi] = text; openItems.add(it.k); changed({ panel: true }); aiAccepted('bullet'); },
      });
      return;
    }
    const aiS = e.target.closest('[data-ai-summary]');
    if (aiS) {
      const s = section(aiS.dataset.aiSummary), original = s.text || '';
      AI.open({
        title: 'Improve your summary', urls: boot.ai.urls, kind: 'summary', original,
        request: { action: 'summary', resume_id: boot.resumeId, redact_orgs: !!boot.ai.redact, input: { text: original, target_role: state.meta?.target_role || state.contact.headline || '' } },
        onUse: (text) => { s.text = text; changed({ panel: true }); aiAccepted('summary'); },
      });
      return;
    }
    const rm = e.target.closest('[data-item-remove]');
    if (rm && window.confirm('Remove this entry from this version? Your Career Profile is not affected. You can undo.')) {
      section(rm.dataset.s).items.splice(+rm.dataset.idx, 1); changed({ sections: true, panel: true });
    }
  });

  /* Accepted AI suggestions: save the draft, then record a version + audit event. */
  async function aiAccepted(action) {
    for (let i = 0; i < 40 && saving; i++) await new Promise((r) => setTimeout(r, 150));
    await save();
    await api(boot.ai.urls.accepted, { action, resume_id: boot.resumeId }).catch(() => {});
    setStatus('saved', 'Saved · AI suggestion recorded in history');
  }

  /* ----- contextual hints ----- */
  const debouncedHints = debounce(refreshHints, 500);
  function refreshHints() {
    const box = $('[data-hints]', panel); if (!box) return;
    let hints = [];
    if (selected === 'contact') {
      const c = state.contact;
      if (!c.email) hints.push('Add an email address — it is the main way employers will contact you.');
      if (!c.phone) hints.push('Consider adding a phone number.');
      if (!c.headline) hints.push('A headline that matches your target role helps readers place you quickly.');
    } else {
      const s = section(selected);
      if (s?.type === 'summary') {
        const n = (s.text || '').trim().split(/\s+/).filter(Boolean).length;
        if (n === 0) hints.push('A 2–4 sentence summary helps a reader understand your focus.');
        if (n > 110) hints.push(`Your summary is ${n} words. Aim for roughly 40–90.`);
        hints = hints.concat(bulletHints([s.text || ''], boot.writing).filter((h) => !h.includes('very short') && !h.includes('scale')).map((h) => h.replace(/^Line 1: /, '')));
      } else if (s?.items) {
        s.items.forEach((it) => { const hs = bulletHints(it.bullets || [], boot.writing); hs.forEach((h) => hints.push(`${it.title || 'Entry'} — ${h}`)); });
        if (s.type === 'experience') s.items.forEach((it) => { if (it.visible && !it.start && !it.end && !it.current) hints.push(`${it.title || 'An entry'} has no dates.`); });
        if (s.type === 'skills' && s.items.length > 25) hints.push('A long skills list dilutes the most relevant ones. Consider hiding some for this version.');
      }
    }
    hints = [...new Set(hints)].slice(0, 6);
    box.hidden = !hints.length;
    box.querySelector('ul').innerHTML = hints.map((h) => `<li>${esc(h)}</li>`).join('');
  }

  /* ----- mobile tabs ----- */
  function showTab(name) {
    $$('.editor-tabs [data-tab]', root).forEach((b) => b.setAttribute('aria-selected', String(b.dataset.tab === name)));
    $$('[data-pane]', root).forEach((p) => p.classList.toggle('tab-active', p.dataset.pane === name));
  }
  $$('.editor-tabs [data-tab]', root).forEach((b) => b.addEventListener('click', () => showTab(b.dataset.tab)));

  renderSections(); renderPanel(); renderPreview(); updateUndo(); updateAtsAlt();
})();

/* Upload drop zone: show chosen file name, accept drag & drop. */
(function () {
  const form = document.querySelector('[data-dropzone]');
  if (!form) return;
  const input = form.querySelector('input[type=file]'), label = form.querySelector('label[for]'), name = form.querySelector('[data-file-name]');
  const show = () => { name.textContent = input.files[0] ? `Selected: ${input.files[0].name}` : ''; };
  input.addEventListener('change', show);
  ['dragover', 'dragenter'].forEach((ev) => label.addEventListener(ev, (e) => { e.preventDefault(); label.style.borderColor = 'var(--primary)'; }));
  ['dragleave', 'drop'].forEach((ev) => label.addEventListener(ev, () => { label.style.borderColor = ''; }));
  label.addEventListener('drop', (e) => { e.preventDefault(); if (e.dataTransfer.files.length) { input.files = e.dataTransfer.files; show(); } });
})();

/* Settings menu: highlight the section being read (the last one whose top has passed under the menu). */
(function () {
  const nav = document.querySelector('.settings-nav');
  if (!nav) return;
  const links = [...nav.querySelectorAll('a[href^="#"]')];
  const pairs = links.map((a) => [a, document.querySelector(a.getAttribute('href'))]).filter(([, s]) => s);
  const update = () => {
    const line = window.innerWidth <= 860 ? nav.getBoundingClientRect().bottom + 100 : 120;
    let current = pairs[0];
    for (const p of pairs) if (p[1].getBoundingClientRect().top <= line) current = p;
    if (window.innerHeight + window.scrollY >= document.documentElement.scrollHeight - 4) {
      // At the bottom short sections never reach the line: prefer the one just clicked, if it is on screen.
      const picked = pairs.find(([a]) => a === clicked);
      current = picked && picked[1].getBoundingClientRect().top < window.innerHeight ? picked : pairs[pairs.length - 1];
    }
    links.forEach((a) => { const on = a === current[0]; a.classList.toggle('active', on); on ? a.setAttribute('aria-current', 'true') : a.removeAttribute('aria-current'); });
    if (window.innerWidth <= 860) { // keep the active tab visible in the scrolling bar without moving the page
      const a = current[0];
      if (a.offsetLeft < nav.scrollLeft || a.offsetLeft + a.offsetWidth > nav.scrollLeft + nav.clientWidth) nav.scrollLeft = a.offsetLeft - 12;
    }
  };
  let raf = 0, clicked = null;
  links.forEach((a) => a.addEventListener('click', () => { clicked = a; setTimeout(update, 50); })); // no scroll event fires if the page is already as far down as it goes
  window.addEventListener('scroll', () => { cancelAnimationFrame(raf); raf = requestAnimationFrame(update); }, { passive: true });
  window.addEventListener('resize', update);
  update();
})();
