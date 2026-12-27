/**
 * UniGuard Automated AI Security Reports — Balanced Clean Viewer
 * Pure Vanilla JS (Zero Frameworks).
 */
(function (window) {
  'use strict';

  const API_BASE = '/Uniguard/BackEnd/index.php';

  function esc(str) {
    return String(str == null ? '' : str)
      .replace(/&/g, '&amp;')
      .replace(/</g, '&lt;')
      .replace(/>/g, '&gt;')
      .replace(/"/g, '&quot;')
      .replace(/'/g, '&#39;');
  }

  function formatDate(ts) {
    if (!ts) return '';
    const d = new Date(String(ts).replace(' ', 'T'));
    if (isNaN(d.getTime())) return String(ts);
    return d.toLocaleDateString('en-US', { month: 'short', day: 'numeric', year: 'numeric' });
  }

  function riskClass(level) {
    const l = String(level || 'low').toLowerCase();
    if (l === 'high') return 'ar-risk-high';
    if (l === 'elevated') return 'ar-risk-elevated';
    if (l === 'moderate') return 'ar-risk-moderate';
    return 'ar-risk-low';
  }

  function renderTimeline(timeline, mode) {
    if (!timeline || !timeline.length) {
      return '<div class="ar-muted">No activity recorded for this period.</div>';
    }
    const isIncOnly = mode === 'incidents';
    const maxVal = timeline.reduce(function (mx, b) {
      const v = isIncOnly ? Number(b.incidents || 0) : Number(b.total || 0);
      return Math.max(mx, v);
    }, 0);
    if (maxVal === 0) {
      return '<div class="ar-muted">' + (isIncOnly ? 'Zero incidents recorded across this timeline.' : 'No gate movements or incidents recorded across this timeline.') + '</div>';
    }
    return '<div class="ar-timeline">' + timeline.map(function (b) {
      const total = isIncOnly ? Number(b.incidents || 0) : Number(b.total || 0);
      const hPct = total > 0 ? Math.max(10, Math.round((total / maxVal) * 100)) : 2;
      const tip = isIncOnly
        ? (b.label + ': ' + b.incidents + ' incident(s)')
        : (b.label + ': ' + b.gate_logs + ' gate scans, ' + b.incidents + ' incidents');
      const barColor = isIncOnly ? '#b91c1c' : '#1e40af';
      return '<div class="ar-tcol" title="' + esc(tip) + '">'
        + '<span class="ar-tval">' + (total > 0 ? total : '') + '</span>'
        + '<div class="ar-tbar-wrap"><div class="ar-tbar" style="height:' + hPct + '%;background:' + (total === 0 ? '#cbd5e1' : barColor) + ';"></div></div>'
        + '<span class="ar-tlabel">' + esc(b.label) + '</span>'
        + '</div>';
    }).join('') + '</div>';
  }

  function renderBars(items, emptyText) {
    if (!items || !items.length) {
      return '<div class="ar-muted">' + esc(emptyText) + '</div>';
    }
    return '<div class="ar-bars">' + items.slice(0, 4).map(function (it) {
      const pct = Math.max(5, Math.min(100, Number(it.pct || 0)));
      return '<div class="ar-bar-row">'
        + '<div class="ar-bar-head"><span>' + esc(it.label) + '</span><span><strong>' + esc(it.count) + '</strong> (' + esc(it.pct) + '%)</span></div>'
        + '<div class="ar-bar-track"><div class="ar-bar-fill" style="width:' + pct + '%;"></div></div>'
        + '</div>';
    }).join('') + '</div>';
  }

  function initAutoReports(config) {
    const role = config.role === 'oic' ? 'oic' : (config.role === 'um' ? 'um' : 'campus');
    const lockedSector = role === 'oic' ? (config.sector || 'Main Gate Complex') : '';

    const state = {
      frequency: 'Monthly',
      year: new Date().getFullYear(),
      month: new Date().getMonth() + 1,
      scope: role === 'oic' ? 'sector' : 'campus',
      sector: lockedSector,
      options: { months: [], years: [], sectors: [] },
      archive: [],
      currentCode: '',
    };

    const elBtnMonthly = document.getElementById('arBtnMonthly');
    const elBtnAnnual  = document.getElementById('arBtnAnnual');
    const elPeriodSel  = document.getElementById('arPeriodSelect');
    const elSectorSel  = document.getElementById('arSectorSelect');
    const elSectorLbl  = document.getElementById('arSectorLabel');
    const elBtnRefresh = document.getElementById('arBtnRefresh');
    const elBtnPrint   = document.getElementById('arBtnPrint');
    const elSheet      = document.getElementById('arReportSheet');
    const elArchive    = document.getElementById('arArchiveList');

    if (elSectorLbl && lockedSector) {
      elSectorLbl.textContent = lockedSector;
    }

    function setFrequency(freq) {
      state.frequency = freq === 'Annually' ? 'Annually' : 'Monthly';
      if (elBtnMonthly) elBtnMonthly.classList.toggle('active', state.frequency === 'Monthly');
      if (elBtnAnnual)  elBtnAnnual.classList.toggle('active', state.frequency === 'Annually');
      populatePeriods();
    }

    function populatePeriods() {
      if (!elPeriodSel) return;
      elPeriodSel.innerHTML = '';

      if (state.frequency === 'Monthly') {
        const months = state.options.months || [];
        months.forEach(function (m) {
          const opt = document.createElement('option');
          opt.value = m.value;
          opt.textContent = m.label;
          elPeriodSel.appendChild(opt);
        });
        const target = state.year + '-' + String(state.month).padStart(2, '0');
        if (Array.from(elPeriodSel.options).some(function (o) { return o.value === target; })) {
          elPeriodSel.value = target;
        } else if (elPeriodSel.options.length > 0) {
          elPeriodSel.selectedIndex = 0;
          const parts = elPeriodSel.value.split('-');
          state.year = parseInt(parts[0], 10);
          state.month = parseInt(parts[1], 10);
        }
      } else {
        (state.options.years || [new Date().getFullYear()]).forEach(function (y) {
          const opt = document.createElement('option');
          opt.value = String(y);
          opt.textContent = String(y);
          elPeriodSel.appendChild(opt);
        });
        if (Array.from(elPeriodSel.options).some(function (o) { return o.value === String(state.year); })) {
          elPeriodSel.value = String(state.year);
        } else if (elPeriodSel.options.length > 0) {
          elPeriodSel.selectedIndex = 0;
          state.year = parseInt(elPeriodSel.value, 10);
        }
      }
    }

    function populateSectors() {
      if (!elSectorSel || role === 'oic') return;
      const prev = elSectorSel.value || '';
      elSectorSel.innerHTML = '<option value="">All Sectors</option>';
      (state.options.sectors || []).forEach(function (sec) {
        const opt = document.createElement('option');
        opt.value = sec;
        opt.textContent = sec;
        elSectorSel.appendChild(opt);
      });
      if (prev && Array.from(elSectorSel.options).some(function (o) { return o.value === prev; })) {
        elSectorSel.value = prev;
      }
    }

    async function loadArchive(refreshDropdowns) {
      const qs = new URLSearchParams({
        action: 'get_auto_report_archive',
        scope: state.scope,
        sector: state.sector,
      });
      try {
        const res = await fetch(API_BASE + '?' + qs.toString(), { credentials: 'include' });
        const json = await res.json();
        if (json.status === 'success') {
          state.options = json.options || state.options;
          state.archive = json.archive || [];
          if (refreshDropdowns) {
            populateSectors();
            populatePeriods();
          }
          renderArchive();
        }
      } catch (e) {
        console.error('Archive load error:', e);
      }
    }

    async function loadReport(forceRefresh) {
      if (!elSheet) return;
      elSheet.innerHTML = '<div class="ar-loading">Generating report...</div>';
      if (elBtnRefresh) elBtnRefresh.disabled = true;

      const params = {
        action: 'get_auto_report',
        frequency: state.frequency,
        year: String(state.year),
        scope: state.scope,
        sector: state.sector,
        refresh: forceRefresh ? '1' : '0',
      };
      if (state.frequency === 'Monthly') {
        params.month = String(state.month);
      }

      try {
        const res = await fetch(API_BASE + '?' + new URLSearchParams(params).toString(), { credentials: 'include' });
        const json = await res.json();
        if (json.status === 'success' && json.data) {
          state.currentCode = json.data.code || '';
          renderReport(json.data);
          loadArchive(false);
        } else {
          elSheet.innerHTML = '<div class="ar-loading">Could not load report.</div>';
        }
      } catch (e) {
        elSheet.innerHTML = '<div class="ar-loading">Connection error while generating report.</div>';
      } finally {
        if (elBtnRefresh) elBtnRefresh.disabled = false;
      }
    }

    function renderReport(r) {
      const meta = r.meta || {};
      const posture = r.posture || { score: 100, risk_level: 'Low' };
      const m = r.metrics || {};
      const inc = m.incidents || {};
      const gate = m.gate_logs || {};
      const vis = m.visitors || {};
      const veh = m.vehicle_passes || {};
      const tsk = m.tasks || {};
      const lf = m.lost_found || {};
      const ai = r.ai_analysis || {};

      const totalPasses = (vis.total || 0) + (veh.total || 0);
      const approvedPasses = (vis.passes_issued || 0) + (veh.approved || 0);

      const summaryParagraphs = String(ai.executive_summary || '')
        .split(/\n\s*\n/)
        .filter(Boolean)
        .slice(0, role === 'um' ? 1 : 2)
        .map(function (p) { return '<p class="ar-summary">' + esc(p.trim()) + '</p>'; })
        .join('');

      const recsHtml = (ai.recommendations || []).slice(0, 3).map(function (txt) {
        return '<li>' + esc(txt) + '</li>';
      }).join('');

      if (role === 'um') {
        const ev = m.events || {};
        const incCats = (inc.by_category && inc.by_category.length)
          ? inc.by_category
          : (inc.by_sector || []);
        const breakdownTitle = (inc.by_category && inc.by_category.length)
          ? 'Incidents by Category'
          : 'Incidents by Sector';

        elSheet.innerHTML = ''
          + '<div class="ar-doc-head">'
          +   '<div>'
          +     '<h2 class="ar-doc-title">' + esc(meta.period_label || r.title) + ' — Campus Security Overview</h2>'
          +     '<div class="ar-doc-meta">' + esc(meta.frequency === 'Annually' ? 'Annual Executive Report' : 'Monthly Executive Report') + ' · Updated ' + esc(formatDate(meta.generated_at)) + ' · ' + esc(r.ai_engine || 'UniGuard AI') + '</div>'
          +   '</div>'
          +   '<span class="ar-risk ' + riskClass(posture.risk_level) + '">' + esc(posture.risk_level) + ' Risk · ' + esc(posture.score) + '/100</span>'
          + '</div>'

          + '<div class="ar-stats ar-stats-4">'
          +   '<div class="ar-stat"><div class="ar-stat-lbl">Critical Incidents</div><div class="ar-stat-val">' + esc(inc.critical || 0) + '</div><div class="ar-stat-sub">' + esc(inc.escalated || 0) + ' escalated to CSO</div></div>'
          +   '<div class="ar-stat"><div class="ar-stat-lbl">Total Incidents</div><div class="ar-stat-val">' + esc(inc.total || 0) + '</div><div class="ar-stat-sub">' + esc(inc.resolved || 0) + ' resolved (' + esc(inc.resolution_rate != null ? inc.resolution_rate : 100) + '%)</div></div>'
          +   '<div class="ar-stat"><div class="ar-stat-lbl">Campus Events</div><div class="ar-stat-val">' + esc(ev.total || 0) + '</div><div class="ar-stat-sub">' + esc(ev.total_attendees || 0) + ' attendees</div></div>'
          +   '<div class="ar-stat"><div class="ar-stat-lbl">Visitor &amp; Vehicle Passes</div><div class="ar-stat-val">' + esc(totalPasses) + '</div><div class="ar-stat-sub">' + esc(approvedPasses) + ' approved</div></div>'
          + '</div>'

          + '<div class="ar-charts">'
          +   '<div class="ar-chart-box">'
          +     '<div class="ar-section-lbl">' + (state.frequency === 'Annually' ? 'Monthly Incident Trend' : 'Weekly Incident Trend') + '</div>'
          +     renderTimeline(r.timeline, 'incidents')
          +   '</div>'
          +   '<div class="ar-chart-box">'
          +     '<div class="ar-section-lbl">' + esc(breakdownTitle) + '</div>'
          +     renderBars(incCats, 'No security incidents recorded in this period.')
          +   '</div>'
          + '</div>'

          + '<div class="ar-ai-section">'
          +   '<div>'
          +     '<div class="ar-section-lbl">Executive AI Summary</div>'
          +     '<div style="display:flex;flex-direction:column;gap:8px;">' + summaryParagraphs + '</div>'
          +   '</div>'
          +   (recsHtml
                ? '<div>'
                  + '<div class="ar-section-lbl">Key Recommendations</div>'
                  + '<ul class="ar-points">' + recsHtml + '</ul>'
                  + '</div>'
                : '')
          + '</div>';
        return;
      }

      const breakdownTitle = (gate.by_gate && gate.by_gate.length)
        ? 'Checkpoint Traffic'
        : 'Incident Categories';
      const breakdownItems = (gate.by_gate && gate.by_gate.length)
        ? gate.by_gate
        : (inc.by_category || []);

      elSheet.innerHTML = ''
        + '<div class="ar-doc-head">'
        +   '<div>'
        +     '<h2 class="ar-doc-title">' + esc(meta.period_label || r.title) + ' — ' + esc(meta.sector || 'All Campus Sectors') + '</h2>'
        +     '<div class="ar-doc-meta">' + esc(meta.frequency === 'Annually' ? 'Annual Report' : 'Monthly Report') + ' · Updated ' + esc(formatDate(meta.generated_at)) + ' · ' + esc(r.ai_engine || 'UniGuard AI') + '</div>'
        +   '</div>'
        +   '<span class="ar-risk ' + riskClass(posture.risk_level) + '">' + esc(posture.risk_level) + ' Risk · ' + esc(posture.score) + '/100</span>'
        + '</div>'

        + '<div class="ar-stats">'
        +   '<div class="ar-stat"><div class="ar-stat-lbl">Incidents</div><div class="ar-stat-val">' + esc(inc.total || 0) + '</div><div class="ar-stat-sub">' + esc(inc.resolved || 0) + ' resolved</div></div>'
        +   '<div class="ar-stat"><div class="ar-stat-lbl">Gate Scans</div><div class="ar-stat-val">' + esc(gate.total || 0) + '</div><div class="ar-stat-sub">' + esc(gate.entries || 0) + ' in / ' + esc(gate.exits || 0) + ' out</div></div>'
        +   '<div class="ar-stat"><div class="ar-stat-lbl">Access Passes</div><div class="ar-stat-val">' + esc(totalPasses) + '</div><div class="ar-stat-sub">' + esc(approvedPasses) + ' approved</div></div>'
        +   '<div class="ar-stat"><div class="ar-stat-lbl">Shift Tasks</div><div class="ar-stat-val">' + esc(tsk.completed || 0) + '/' + esc(tsk.total || 0) + '</div><div class="ar-stat-sub">' + esc(tsk.completion_rate != null ? tsk.completion_rate : 100) + '% done</div></div>'
        +   '<div class="ar-stat"><div class="ar-stat-lbl">Lost &amp; Found</div><div class="ar-stat-val">' + esc(lf.total || 0) + '</div><div class="ar-stat-sub">' + esc(lf.returned || 0) + ' returned</div></div>'
        + '</div>'

        + '<div class="ar-charts">'
        +   '<div class="ar-chart-box">'
        +     '<div class="ar-section-lbl">' + (state.frequency === 'Annually' ? 'Monthly Activity' : 'Weekly Activity') + '</div>'
        +     renderTimeline(r.timeline)
        +   '</div>'
        +   '<div class="ar-chart-box">'
        +     '<div class="ar-section-lbl">' + esc(breakdownTitle) + '</div>'
        +     renderBars(breakdownItems, 'No checkpoint or incident records in this period.')
        +   '</div>'
        + '</div>'

        + '<div class="ar-ai-section">'
        +   '<div>'
        +     '<div class="ar-section-lbl">AI Executive Summary</div>'
        +     '<div style="display:flex;flex-direction:column;gap:8px;">' + summaryParagraphs + '</div>'
        +   '</div>'
        +   (recsHtml
              ? '<div>'
                + '<div class="ar-section-lbl">Key Recommendations</div>'
                + '<ul class="ar-points">' + recsHtml + '</ul>'
                + '</div>'
              : '')
        + '</div>';
    }

    function renderArchive() {
      if (!elArchive) return;
      const list = (state.archive || []).slice(0, 8);
      if (!list.length) {
        elArchive.innerHTML = '<div style="font-size:0.8rem;color:#94a3b8;">No past reports yet.</div>';
        return;
      }

      elArchive.innerHTML = list.map(function (item) {
        const active = item.code === state.currentCode ? ' active' : '';
        const typeLbl = String(item.frequency).toLowerCase() === 'annually' ? 'Annual' : 'Monthly';
        const metaRight = role === 'um'
          ? (esc(item.incidents) + ' incidents · Score ' + esc(item.score != null ? item.score : '-'))
          : (esc(item.incidents) + ' incidents · ' + esc(item.gate_logs) + ' scans · Score ' + esc(item.score != null ? item.score : '-'));
        return '<div class="ar-archive-row' + active + '" data-freq="' + esc(item.frequency) + '" data-year="' + esc(item.year || '') + '" data-month="' + esc(item.month || '') + '" data-scope="' + esc(item.scope || 'campus') + '" data-sector="' + esc(item.sector || '') + '">'
          + '<span>' + esc(item.period) + ' · ' + esc(typeLbl) + '</span>'
          + '<span class="ar-archive-meta">' + metaRight + '</span>'
          + '</div>';
      }).join('');

      elArchive.querySelectorAll('.ar-archive-row').forEach(function (row) {
        row.addEventListener('click', function () {
          const freq = row.getAttribute('data-freq') || 'Monthly';
          state.year = parseInt(row.getAttribute('data-year'), 10) || state.year;
          if (freq === 'Monthly') {
            state.month = parseInt(row.getAttribute('data-month'), 10) || state.month;
          }
          setFrequency(freq);
          loadReport(false);
        });
      });
    }

    if (elBtnMonthly) {
      elBtnMonthly.addEventListener('click', function () {
        if (state.frequency === 'Monthly') return;
        setFrequency('Monthly');
        loadReport(false);
      });
    }
    if (elBtnAnnual) {
      elBtnAnnual.addEventListener('click', function () {
        if (state.frequency === 'Annually') return;
        setFrequency('Annually');
        loadReport(false);
      });
    }
    if (elPeriodSel) {
      elPeriodSel.addEventListener('change', function () {
        if (state.frequency === 'Monthly') {
          const parts = String(elPeriodSel.value).split('-');
          state.year = parseInt(parts[0], 10) || state.year;
          state.month = parseInt(parts[1], 10) || state.month;
        } else {
          state.year = parseInt(elPeriodSel.value, 10) || state.year;
        }
        loadReport(false);
      });
    }
    if (elSectorSel && role !== 'oic') {
      elSectorSel.addEventListener('change', function () {
        state.sector = elSectorSel.value;
        state.scope = state.sector ? 'sector' : 'campus';
        loadArchive(true).then(function () {
          loadReport(false);
        });
      });
    }
    if (elBtnRefresh) {
      elBtnRefresh.addEventListener('click', function () {
        loadReport(true);
      });
    }
    if (elBtnPrint) {
      elBtnPrint.addEventListener('click', function () {
        window.print();
      });
    }

    loadArchive(true).then(function () {
      loadReport(false);
    });
  }

  window.UniGuardAutoReports = { init: initAutoReports };
})(window);
