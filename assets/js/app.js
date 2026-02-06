const form = document.getElementById('analyzerForm');
const siteInput = document.getElementById('site');
const analyzeBtn = document.getElementById('analyzeBtn');

const loader = document.getElementById('loader');
const loaderFill = document.getElementById('loaderFill');
const loaderText = document.getElementById('loaderText');

const formError = document.getElementById('formError');

const resultsSection = document.getElementById('resultsSection');
const statPages = document.getElementById('statPages');
const statLinks = document.getElementById('statLinks');
const statHost = document.getElementById('statHost');

const robotsValue = document.getElementById('robotsValue');
const robotsSub = document.getElementById('robotsSub');
const sitemapValue = document.getElementById('sitemapValue');
const sitemapSub = document.getElementById('sitemapSub');

const sslValue = document.getElementById('sslValue');
const sslSub = document.getElementById('sslSub');
const redirectValue = document.getElementById('redirectValue');
const redirectSub = document.getElementById('redirectSub');

const imagesValue = document.getElementById('imagesValue');
const imagesSub = document.getElementById('imagesSub');

const dupesValue = document.getElementById('dupesValue');
const dupesSub = document.getElementById('dupesSub');

const brokenValue = document.getElementById('brokenValue');
const brokenSub = document.getElementById('brokenSub');

const tableBody = document.getElementById('tableBody');
const downloadJsonBtn = document.getElementById('downloadJson');

const pagination = document.getElementById('pagination');
const prevPageBtn = document.getElementById('prevPage');
const nextPageBtn = document.getElementById('nextPage');
const pageButtons = document.getElementById('pageButtons');

let lastJson = null;
let allRows = [];
let page = 1;
const perPage = 20;

function escapeHtml(str) {
  return String(str ?? '')
    .replaceAll('&', '&amp;')
    .replaceAll('<', '&lt;')
    .replaceAll('>', '&gt;')
    .replaceAll('"', '&quot;')
    .replaceAll("'", '&#039;');
}

function setError(msg) {
  if (!msg) {
    formError.hidden = true;
    formError.textContent = '';
    return;
  }
  formError.hidden = false;
  formError.textContent = msg;
}

function setLoading(on) {
  analyzeBtn.disabled = on;
  siteInput.disabled = on;
  loader.hidden = !on;

  if (!on) {
    loaderFill.style.width = '0%';
    loaderText.textContent = '—';
  }
}

function setProgress(pct, text) {
  loaderFill.style.width = `${Math.max(0, Math.min(100, pct))}%`;
  loaderText.textContent = text || '—';
}

function statusClass(code) {
  if (code === 200) return 'status-200';
  if (code === 404) return 'status-404';
  if (code >= 500) return 'status-500';
  return '';
}

function speedClass(ms) {
  if (!Number.isFinite(ms)) return '';
  if (ms <= 400) return 'speed-fast';
  if (ms <= 1200) return 'speed-medium';
  return 'speed-slow';
}

function renderPagination(total) {
  // если страниц <= 15 — не показываем Назад/Вперёд вообще
  if (total <= 15) {
    pagination.hidden = true;
    return;
  }

  const pages = Math.max(1, Math.ceil(total / perPage));
  page = Math.min(page, pages);

  if (pages <= 1) {
    pagination.hidden = true;
    return;
  }
  pagination.hidden = false;

  prevPageBtn.classList.toggle('disabled', page === 1);
  nextPageBtn.classList.toggle('disabled', page === pages);

  pageButtons.innerHTML = '';
  const maxBtns = 7;
  let start = Math.max(1, page - Math.floor(maxBtns / 2));
  let end = Math.min(pages, start + maxBtns - 1);
  start = Math.max(1, end - maxBtns + 1);

  for (let i = start; i <= end; i++) {
    const btn = document.createElement('button');
    btn.type = 'button';
    btn.className = 'page-btn' + (i === page ? ' active' : '');
    btn.textContent = String(i);
    btn.addEventListener('click', () => {
      page = i;
      renderTable();
    });
    pageButtons.appendChild(btn);
  }
}

function renderHeadingsBox(level, items) {
  const arr = Array.isArray(items) ? items : [];
  const count = arr.length;
  if (count === 0) {
    return `
      <div class="hbox">
        <div class="hbox__head"><span>${level.toUpperCase()}</span><span>0</span></div>
        <div class="hbox__empty">—</div>
      </div>
    `;
  }
  const show = arr.slice(0, 12).map(t => `<li title="${escapeHtml(t)}">${escapeHtml(t)}</li>`).join('');
  const more = count > 12 ? `<li>+ ещё ${count - 12}</li>` : '';
  return `
    <div class="hbox">
      <div class="hbox__head"><span>${level.toUpperCase()}</span><span>${count}</span></div>
      <ul class="hbox__list">${show}${more}</ul>
    </div>
  `;
}

function renderTable() {
  const total = allRows.length;
  renderPagination(total);

  const start = (page - 1) * perPage;
  const slice = allRows.slice(start, start + perPage);

  tableBody.innerHTML = slice.map((r, idx) => {
    const code = Number(r.status_code);
    const time = Number(r.time_ms);
    const h1Count = r?.headings_count?.h1 ?? 0;

    const clickDepth = Number.isFinite(Number(r.click_depth)) ? Number(r.click_depth)
      : (Number.isFinite(Number(r.depth)) ? Number(r.depth) : null);
    const urlDepth = Number.isFinite(Number(r.url_depth)) ? Number(r.url_depth) : null;

    const rowId = `row_${page}_${idx}`;
    const headings = r.headings || {};

    const images = r.images || { total: 0, missing_alt: 0 };
    const broken = r.broken_internal_links_count ?? 0;

    const details = `
      <div class="row-details" id="${rowId}" hidden>
        <div class="row-details__grid">
          ${renderHeadingsBox('h1', headings.h1)}
          ${renderHeadingsBox('h2', headings.h2)}
          ${renderHeadingsBox('h3', headings.h3)}
          ${renderHeadingsBox('h4', headings.h4)}
          ${renderHeadingsBox('h5', headings.h5)}
          ${renderHeadingsBox('h6', headings.h6)}
        </div>

        <div class="meta-mini">
          <span class="meta-chip">Ссылок на странице: ${escapeHtml(r.internal_links_count ?? 0)}</span>
          <span class="meta-chip">Битых (внутр.): ${escapeHtml(broken)}</span>
          <span class="meta-chip">Изображений: ${escapeHtml(images.total ?? 0)}</span>
          <span class="meta-chip">Без ALT: ${escapeHtml(images.missing_alt ?? 0)}</span>
          <span class="meta-chip">Глубина (клики): ${clickDepth ?? '—'}</span>
          <span class="meta-chip">Глубина URL: ${urlDepth ?? '—'}</span>
        </div>
      </div>
    `;

    return `
      <div class="table-row">
        <div class="table-cell">
          <a class="page-url" href="${escapeHtml(r.url)}" target="_blank" rel="noopener">${escapeHtml(r.url)}</a>
        </div>

        <div class="table-cell ${statusClass(code)}">${escapeHtml(code)}</div>

        <div class="table-cell ${speedClass(time)}">${Number.isFinite(time) ? `${time} ms` : '—'}</div>

        <div class="table-cell">${escapeHtml(r.title || '—')}</div>

        <div class="table-cell">${escapeHtml(r.description || '—')}</div>

        <div class="table-cell">${escapeHtml(h1Count)}</div>

        <div class="table-cell">${clickDepth ?? '—'}</div>

        <div class="table-cell">${urlDepth ?? '—'}</div>

        <div class="table-cell">
          <button class="details-btn" type="button" data-target="${rowId}" aria-expanded="false">Показать</button>
        </div>
      </div>
      ${details}
    `;
  }).join('');

  tableBody.querySelectorAll('.details-btn').forEach(btn => {
    btn.addEventListener('click', () => {
      const id = btn.getAttribute('data-target');
      if (!id) return;
      const el = document.getElementById(id);
      if (!el) return;

      const isOpen = !el.hidden;
      el.hidden = isOpen;

      btn.textContent = isOpen ? 'Показать' : 'Скрыть';
      btn.setAttribute('aria-expanded', String(!isOpen));
    });
  });
}

function setStats(meta) {
  statPages.textContent = String(meta.pages_ok ?? '—');
  statLinks.textContent = String(meta.internal_links_total ?? '—');
  statHost.textContent = String(meta.host ?? '—');
}

function setChecks(checks) {
  const r = checks?.robots || null;
  if (r) {
    robotsValue.textContent = r.exists ? 'Найден' : 'Не найден';
    robotsSub.textContent = `Статус: ${r.status} • Размер: ${r.size_bytes} B`;
  } else {
    robotsValue.textContent = '—';
    robotsSub.textContent = '—';
  }

  const s = checks?.sitemap || null;
  if (s) {
    sitemapValue.textContent = s.exists ? 'Найден' : 'Не найден';
    sitemapSub.textContent = `Статус: ${s.status} • URL: ${s.url_count}`;
  } else {
    sitemapValue.textContent = '—';
    sitemapSub.textContent = '—';
  }

  const ssl = checks?.ssl || null;
  if (ssl) {
    sslValue.textContent = ssl.https_ok ? 'OK' : 'Нет';
    sslSub.textContent = `HTTPS статус: ${ssl.https_status}`;
  } else {
    sslValue.textContent = '—';
    sslSub.textContent = '—';
  }

  const red = checks?.redirect || null;
  if (red) {
    redirectValue.textContent = red.ok ? 'OK' : 'Нет';
    const loc = red.location ? ` • Location: ${red.location}` : '';
    redirectSub.textContent = `HTTP статус: ${red.http_status}${loc}`;
  } else {
    redirectValue.textContent = '—';
    redirectSub.textContent = '—';
  }

  const i = checks?.images || null;
  if (i) {
    imagesValue.textContent = `Без ALT: ${i.missing_alt}`;
    imagesSub.textContent = `Всего: ${i.total}`;
  } else {
    imagesValue.textContent = '—';
    imagesSub.textContent = '—';
  }

  const d = checks?.duplicates || null;
  if (d) {
    dupesValue.textContent = String(d.duplicate_pages ?? '—');
    dupesSub.textContent = `Групп: ${d.groups ?? '—'} • По title+description`;
  } else {
    dupesValue.textContent = '—';
    dupesSub.textContent = '—';
  }

  const b = checks?.broken_links || null;
  if (b) {
    brokenValue.textContent = `${b.broken_internal}`;
    brokenSub.textContent = `Проверено (внутр.): ${b.checked_internal}`;
  } else {
    brokenValue.textContent = '—';
    brokenSub.textContent = '—';
  }
}

downloadJsonBtn.addEventListener('click', () => {
  if (!lastJson) return;
  const blob = new Blob([JSON.stringify(lastJson, null, 2)], { type: 'application/json' });
  const url = URL.createObjectURL(blob);

  const a = document.createElement('a');
  a.href = url;
  a.download = 'seo-report.json';
  document.body.appendChild(a);
  a.click();
  a.remove();

  URL.revokeObjectURL(url);
});

prevPageBtn.addEventListener('click', () => {
  if (page <= 1) return;
  page -= 1;
  renderTable();
});

nextPageBtn.addEventListener('click', () => {
  const pages = Math.max(1, Math.ceil(allRows.length / perPage));
  if (page >= pages) return;
  page += 1;
  renderTable();
});

form.addEventListener('submit', async (e) => {
  e.preventDefault();
  setError('');

  const url = (siteInput.value || '').trim();
  if (!url) return;

  setLoading(true);
  resultsSection.hidden = true;

  let pct = 10;
  setProgress(pct, 'Старт анализа…');

  const t = setInterval(() => {
    pct = Math.min(92, pct + Math.random() * 7);
    setProgress(pct, 'Сканируем страницы и извлекаем данные…');
  }, 300);

  try {
    const res = await fetch('/api/analyze.php', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ url, max_pages: 80, max_depth: 3 })
    });

    const data = await res.json().catch(() => ({}));
    clearInterval(t);

    if (!res.ok) {
      setLoading(false);
      setProgress(0, '—');
      setError(data?.error || 'Ошибка запроса.');
      return;
    }

    setProgress(100, 'Готово.');
    setTimeout(() => setLoading(false), 400);

    lastJson = data;
    allRows = Array.isArray(data.pages) ? data.pages : [];
    page = 1;

    setStats(data.meta || {});
    setChecks(data.checks || {});
    renderTable();

    resultsSection.hidden = false;

  } catch (err) {
    clearInterval(t);
    setLoading(false);
    setError('Сервер недоступен. Проверь запуск PHP.');
  }
});
