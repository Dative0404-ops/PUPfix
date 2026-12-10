/* PUPFix front-end behaviour: menus, dialogs, slots, confirmations, loading states. */
(function () {
  const ROOT = document.currentScript.src.replace(/assets\/js\/app\.js.*$/, '');
  const $$ = (s, r = document) => Array.from(r.querySelectorAll(s));

  // Password show/hide
  $$('[data-toggle-pw]').forEach(b => b.addEventListener('click', () => {
    const i = document.getElementById(b.dataset.togglePw), show = i.type === 'password';
    i.type = show ? 'text' : 'password'; b.textContent = show ? 'Hide' : 'Show';
  }));

  // Mobile sidebar
  const sb = document.getElementById('sidebar'), scrim = document.querySelector('.scrim'), menuBtn = document.querySelector('.menu-btn');
  const setNav = open => {
    if (!sb) return;
    sb.classList.toggle('open', open); document.body.classList.toggle('nav-open', open);
    menuBtn?.setAttribute('aria-expanded', String(open));
  };
  menuBtn?.addEventListener('click', () => setNav(!sb.classList.contains('open')));
  scrim?.addEventListener('click', () => setNav(false));
  sb?.querySelectorAll('nav a').forEach(a => a.addEventListener('click', () => setNav(false)));
  window.addEventListener('resize', () => { if (innerWidth > 900) setNav(false); });
  document.addEventListener('keydown', e => { if (e.key === 'Escape') setNav(false); });

  // Sidebar rail tooltips: one fixed element so labels never clip inside the scrollable nav
  if (sb) {
    const tip = document.createElement('div'); tip.className = 'nav-tip'; document.body.appendChild(tip);
    const hideTip = () => tip.classList.remove('show');
    const showTip = el => {
      const label = el.dataset.label;
      if (!label || innerWidth <= 900) return;
      const r = el.getBoundingClientRect();
      tip.textContent = label;
      tip.style.left = (r.right + 14) + 'px';
      tip.style.top = (r.top + r.height / 2) + 'px';
      tip.classList.add('show');
    };
    $$('[data-label]', sb).forEach(el => {
      el.addEventListener('mouseenter', () => showTip(el));
      el.addEventListener('mouseleave', hideTip);
      el.addEventListener('focus', () => showTip(el));
      el.addEventListener('blur', hideTip);
    });
    sb.querySelector('nav')?.addEventListener('scroll', hideTip, { passive: true });
    window.addEventListener('scroll', hideTip, { passive: true });
    window.addEventListener('resize', hideTip);
  }

  // Tables become stacked cards on phones: copy each column heading onto its cells
  $$('table').forEach(t => {
    const heads = Array.from(t.querySelectorAll('thead th')).map(th => th.textContent.trim());
    t.querySelectorAll('tbody tr').forEach(tr => Array.from(tr.children).forEach((td, i) => { if (heads[i] && !td.classList.contains('empty')) td.dataset.label = heads[i]; }));
  });

  // Notification dropdown
  const bell = document.querySelector('.bell-btn'), dd = document.querySelector('.dropdown');
  if (bell) {
    bell.addEventListener('click', e => { e.stopPropagation(); dd.hidden = !dd.hidden; bell.setAttribute('aria-expanded', String(!dd.hidden)); });
    document.addEventListener('click', e => { if (!dd.contains(e.target)) { dd.hidden = true; bell.setAttribute('aria-expanded', 'false'); } });
    document.addEventListener('keydown', e => { if (e.key === 'Escape') dd.hidden = true; });
  }

  // Dialogs: data-open="dialog-id" fills fields named like the button's data-* attributes
  $$('[data-open]').forEach(btn => btn.addEventListener('click', () => {
    const dlg = document.getElementById(btn.dataset.open), form = dlg.querySelector('form');
    form.reset();
    Object.entries(btn.dataset).forEach(([k, v]) => {
      if (k === 'open') return;
      const f = form.querySelector('[name="' + k + '"]'); if (f) f.value = v;
      dlg.querySelectorAll('[data-text="' + k + '"]').forEach(t => t.textContent = v);
    });
    $$('[data-slots-for]', dlg).forEach(loadSlots);
    dlg.showModal();
  }));
  $$('[data-close]').forEach(b => b.addEventListener('click', () => b.closest('dialog').close()));
  $$('dialog').forEach(d => d.addEventListener('click', e => { if (e.target === d) d.close(); }));

  // Time slots for a chosen date
  function loadSlots(inp) {
    const sel = document.getElementById(inp.dataset.slotsFor); if (!sel) return;
    if (!inp.value) { sel.innerHTML = '<option value="">Choose a date first</option>'; return; }
    const ex = inp.form.querySelector('[name="id"]')?.value || 0;
    sel.innerHTML = '<option value="">Loading…</option>';
    fetch(ROOT + 'slots.php?date=' + encodeURIComponent(inp.value) + '&exclude=' + ex, { credentials: 'same-origin' })
      .then(r => r.json()).then(d => {
        if (!d.slots || !d.slots.length) { sel.innerHTML = '<option value="">' + (d.error || 'No slots available') + '</option>'; return; }
        sel.innerHTML = '<option value="">Select a time</option>';
        d.slots.forEach(s => {
          const o = document.createElement('option');
          o.value = s.value; o.textContent = s.label + (s.available ? '' : ' (taken)'); o.disabled = !s.available;
          if (s.value === sel.dataset.selected && s.available) o.selected = true;
          sel.appendChild(o);
        });
      }).catch(() => { sel.innerHTML = '<option value="">Could not load slots</option>'; });
  }
  $$('[data-slots-for]').forEach(inp => { inp.addEventListener('change', () => loadSlots(inp)); if (inp.value) loadSlots(inp); });

  // Confirmations and loading state (class only, so the clicked button's value is still submitted)
  $$('form').forEach(f => f.addEventListener('submit', ev => {
    if (f.dataset.confirm && !confirm(f.dataset.confirm)) { ev.preventDefault(); return; }
    if (f.dataset.busy) { ev.preventDefault(); return; }
    f.dataset.busy = '1';
    (ev.submitter || f.querySelector('button:not([type=button])'))?.classList.add('loading');
  }));
  window.addEventListener('pageshow', () => $$('form').forEach(f => { delete f.dataset.busy; $$('.loading', f).forEach(b => b.classList.remove('loading')); }));

  // Image picker: check count and size before upload
  $$('input[type=file][data-max]').forEach(inp => inp.addEventListener('change', () => {
    const note = inp.parentElement.querySelector('.file-note'), files = Array.from(inp.files);
    let msg = files.length ? files.length + ' file(s) selected.' : '';
    if (files.length > +inp.dataset.max) msg = 'Too many files. The limit is ' + inp.dataset.max + '.';
    else if (files.some(f => f.size > +inp.dataset.maxBytes)) msg = 'Each image must be ' + Math.round(inp.dataset.maxBytes / 1048576) + ' MB or smaller.';
    if (msg.startsWith('Too') || msg.startsWith('Each')) inp.value = '';
    if (note) note.textContent = msg;
  }));

  // Paired line counters and import gating (e.g. Student IDs: numbers ↔ names)
  $$('[data-pair-form]').forEach(form => {
    const areas = $$('[data-pair]', form), btn = form.querySelector('[data-pair-submit]'), warn = form.querySelector('[data-pair-warning]');
    const update = () => {
      const counts = areas.map(a => {
        const n = a.value.split(/\r?\n/).filter(l => l.trim() !== '').length;
        const out = document.getElementById(a.dataset.countOut);
        if (out) out.textContent = n + (n === 1 ? ' line entered' : ' lines entered');
        return n;
      });
      const filled = counts.length > 0 && counts.every(n => n > 0);
      if (btn) btn.disabled = !filled;
      if (warn) {
        const mismatch = counts.length > 1 && counts.some(n => n !== counts[0]);
        if (mismatch && filled) {
          warn.textContent = areas.map((a, i) => (a.dataset.pairLabel || 'List') + ': ' + counts[i] + ' lines').join(', ') + '. Both lists must have the same number of lines.';
          warn.hidden = false;
        } else warn.hidden = true;
      }
    };
    areas.forEach(a => a.addEventListener('input', update));
    update();
  });

  // Tracking page refreshes itself, like a live status board
  const live = document.querySelector('[data-autorefresh]');
  if (live) setInterval(() => { if (!document.hidden) location.reload(); }, (+live.dataset.autorefresh || 30) * 1000);

  // Fade out success messages
  $$('.alert-success').forEach(a => setTimeout(() => { a.style.transition = 'opacity .5s'; a.style.opacity = '0'; setTimeout(() => a.remove(), 600); }, 5000));

  // Numbers on stat cards count up once on load
  if (!matchMedia('(prefers-reduced-motion: reduce)').matches) $$('.stat strong').forEach(el => {
    const txt = el.textContent.trim(), n = parseInt(txt, 10);
    if (!/^\d+$/.test(txt) || n === 0) return;
    const t0 = performance.now(), dur = 800; el.textContent = '0';
    const tick = t => { const p = Math.min(1, (t - t0) / dur); el.textContent = Math.round(n * (1 - Math.pow(1 - p, 3))); if (p < 1) requestAnimationFrame(tick); };
    requestAnimationFrame(tick);
  });

  // Inventory module: collapsible internal sidebar (only runs on pages that render #invSide)
  const invSide = document.getElementById('invSide'), invShell = document.getElementById('invShell');
  if (invSide && invShell) {
    const invBtn = invShell.querySelector('[data-inv-toggle]'), wideNav = () => innerWidth > 1100;
    const setInv = (collapsed, save) => {
      invSide.classList.toggle('collapsed', collapsed);
      invShell.classList.toggle('collapsed', collapsed);
      if (invBtn) { invBtn.setAttribute('aria-expanded', String(!collapsed)); invBtn.setAttribute('aria-label', collapsed ? 'Expand inventory menu' : 'Collapse inventory menu'); }
      if (save) { try { localStorage.setItem('invSideCollapsed', collapsed ? '1' : '0'); } catch (e) {} }
    };
    let invSaved = null; try { invSaved = localStorage.getItem('invSideCollapsed'); } catch (e) {}
    if (wideNav()) setInv(invSaved === '1', false);
    invBtn?.addEventListener('click', () => setInv(!invShell.classList.contains('collapsed'), true));
    window.addEventListener('resize', () => { if (wideNav()) setInv(invSaved === '1', false); else setInv(false, false); });

    // Tooltips for the icon-only (collapsed) state: reuse the shared .nav-tip element/styling
    let invTip = document.body.querySelector('.nav-tip');
    if (!invTip) { invTip = document.createElement('div'); invTip.className = 'nav-tip'; document.body.appendChild(invTip); }
    const hideInvTip = () => invTip.classList.remove('show');
    const showInvTip = el => {
      if (!invSide.classList.contains('collapsed') || !wideNav()) return;
      const r = el.getBoundingClientRect();
      invTip.textContent = el.dataset.label;
      invTip.style.left = (r.right + 14) + 'px';
      invTip.style.top = (r.top + r.height / 2) + 'px';
      invTip.classList.add('show');
    };
    invSide.querySelectorAll('.inv-link').forEach(a => {
      a.addEventListener('mouseenter', () => showInvTip(a));
      a.addEventListener('mouseleave', hideInvTip);
      a.addEventListener('focus', () => showInvTip(a));
      a.addEventListener('blur', hideInvTip);
    });
    invSide.addEventListener('scroll', hideInvTip, { passive: true });
    window.addEventListener('resize', hideInvTip);
  }
})();
