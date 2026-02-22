// Movie Watchlist — Solo Project 3 (Production)
// Frontend uses fetch() to talk to PHP backend (MySQL + PDO)

const API_BASE = "/api/api.php";
const PLACEHOLDER_IMG = "https://via.placeholder.com/80x120?text=No+Image";

let movies = [];
let editingId = null;

let currentPage = 1;
let totalPages = 1;

// ---------- DOM ----------
const viewList = document.getElementById("viewList");
const viewForm = document.getElementById("viewForm");
const viewStats = document.getElementById("viewStats");

const btnViewList = document.getElementById("btnViewList");
const btnViewForm = document.getElementById("btnViewForm");
const btnViewStats = document.getElementById("btnViewStats");

const tbody = document.getElementById("moviesTbody");
const emptyMsg = document.getElementById("emptyMsg");

const searchInput = document.getElementById("searchInput");
const filterWatched = document.getElementById("filterWatched");
const sortByEl = document.getElementById("sortBy");
const sortDirEl = document.getElementById("sortDir");
const pageSizeEl = document.getElementById("pageSize");

const pageNum = document.getElementById("pageNum");
const pageTotal = document.getElementById("pageTotal");
const pageCount = document.getElementById("pageCount");
const btnPrevPage = document.getElementById("btnPrevPage");
const btnNextPage = document.getElementById("btnNextPage");

const formTitle = document.getElementById("formTitle");
const movieForm = document.getElementById("movieForm");
const btnSubmit = document.getElementById("btnSubmit");
const btnCancelEdit = document.getElementById("btnCancelEdit");
const btnNew = document.getElementById("btnNew");
const formError = document.getElementById("formError");

const inputTitle = document.getElementById("title");
const inputGenre = document.getElementById("genre");
const inputYear = document.getElementById("year");
const inputRating = document.getElementById("rating");
const inputImageUrl = document.getElementById("image_url");
const inputWatched = document.getElementById("watched");

const statTotal = document.getElementById("statTotal");
const statWatched = document.getElementById("statWatched");
const statAvgRating = document.getElementById("statAvgRating");
const statTopGenre = document.getElementById("statTopGenre");
const statPageSize = document.getElementById("statPageSize");
const statWatchedPct = document.getElementById("statWatchedPct");
const genreBreakdown = document.getElementById("genreBreakdown");

// ---------- Helpers ----------
function setActiveNav(activeBtn) {
  [btnViewList, btnViewForm, btnViewStats].forEach(b => b.classList.remove("active"));
  activeBtn.classList.add("active");
}
function showView(which) {
  viewList.classList.add("hidden");
  viewForm.classList.add("hidden");
  viewStats.classList.add("hidden");
  which.classList.remove("hidden");
}
function normalize(str) {
  return String(str || "").trim().toLowerCase();
}
function escapeHtml(str) {
  return String(str)
    .replaceAll("&", "&amp;")
    .replaceAll("<", "&lt;")
    .replaceAll(">", "&gt;")
    .replaceAll('"', "&quot;")
    .replaceAll("'", "&#039;");
}

function resetFormToAddMode() {
  editingId = null;
  formTitle.textContent = "Add Movie";
  btnSubmit.textContent = "Add Movie";
  btnCancelEdit.hidden = true;
  formError.hidden = true;
  movieForm.reset();
  inputWatched.checked = false;
}

function setCookie(name, value, days = 365) {
  const d = new Date();
  d.setTime(d.getTime() + days * 24 * 60 * 60 * 1000);
  document.cookie = `${name}=${encodeURIComponent(String(value))}; expires=${d.toUTCString()}; path=/; SameSite=Lax`;
}
function getCookie(name) {
  return document.cookie
    .split("; ")
    .find(row => row.startsWith(name + "="))
    ?.split("=")[1] ?? null;
}

// ---------- API ----------
async function apiJson(path, options = {}) {
  const res = await fetch(`${API_BASE}${path}`, {
    ...options,
    headers: { "Content-Type": "application/json", ...(options.headers || {}) }
  });

  const data = await res.json().catch(() => ({}));
  if (!res.ok) {
    const msg = data.error || `Request failed (${res.status})`;
    throw new Error(msg);
  }
  return data;
}

// Build query string so paging works with search/filter/sort/pageSize
function buildMoviesQuery(page) {
  const q = normalize(searchInput.value);
  const watched = filterWatched.value; // all|watched|unwatched
  const pageSize = pageSizeEl.value;
  const sort = sortByEl.value;
  const dir = sortDirEl.value;

  const params = new URLSearchParams();
  params.set("page", String(page));
  params.set("pageSize", String(pageSize));
  if (q) params.set("q", q);
  if (watched !== "all") params.set("watched", watched);
  params.set("sort", sort);
  params.set("dir", dir);

  return `/movies?${params.toString()}`;
}

async function loadPage(page) {
  const data = await apiJson(buildMoviesQuery(page));

  movies = data.movies;
  currentPage = data.page;
  totalPages = data.totalPages;

  pageNum.textContent = String(currentPage);
  pageTotal.textContent = String(totalPages);

  btnPrevPage.disabled = currentPage <= 1;
  btnNextPage.disabled = currentPage >= totalPages;

  renderList();
}

async function loadStats() {
  const pageSize = Number(pageSizeEl.value);
  const s = await apiJson(`/stats?pageSize=${pageSize}`);

  statTotal.textContent = String(s.total);
  statWatched.textContent = String(s.watched);
  statPageSize.textContent = String(pageSize);

  statAvgRating.textContent = (typeof s.avgRating === "number")
    ? s.avgRating.toFixed(1)
    : "—";

  statTopGenre.textContent = s.topGenre ? String(s.topGenre) : "—";

  if (typeof s.total === "number" && s.total > 0) {
    const pct = Math.round((s.watched / s.total) * 100);
    statWatchedPct.textContent = `${pct}%`;
  } else {
    statWatchedPct.textContent = "—";
  }

  const entries = Object.entries(s.genreCounts || {}).sort((a, b) => b[1] - a[1]);
  genreBreakdown.innerHTML = entries.length
    ? entries.map(([g, c]) => `<div>${escapeHtml(g)}: <strong>${c}</strong></div>`).join("")
    : "<div class='muted'>No data.</div>";
}

// ---------- Render ----------
function renderList() {
  tbody.innerHTML = "";

  if (!movies || movies.length === 0) {
    emptyMsg.hidden = false;
    pageCount.textContent = "0";
    return;
  }
  emptyMsg.hidden = true;
  pageCount.textContent = String(movies.length);

  for (const m of movies) {
    const imgSrc = m.image_url ? String(m.image_url) : PLACEHOLDER_IMG;

    const tr = document.createElement("tr");
    tr.innerHTML = `
      <td class="img-cell">
        <img class="thumb"
             src="${escapeHtml(m.image_url || PLACEHOLDER_IMG)}"
             onerror="this.onerror=null;this.src='${PLACEHOLDER_IMG}'">
      </td>
      <td>${escapeHtml(m.title)}</td>
      <td>${escapeHtml(m.genre)}</td>
      <td>${m.year}</td>
      <td>${m.rating ?? "—"}</td>
      <td>${m.watched ? "✅" : "—"}</td>
    
    
      <td class="actions-col">
        <div class="row gap">
          <button class="btn secondary" data-action="edit" data-id="${m.id}">Edit</button>
          <button class="btn danger" data-action="delete" data-id="${m.id}">Delete</button>
        </div>
      </td>
    `;
    tbody.appendChild(tr);
  }
}

// ---------- CRUD ----------
movieForm.addEventListener("submit", async (e) => {
  e.preventDefault();

  const payload = {
    title: inputTitle.value,
    genre: inputGenre.value,
    year: inputYear.value,
    rating: inputRating.value,
    watched: inputWatched.checked,
    image_url: inputImageUrl.value
  };

  formError.hidden = true;

  try {
    if (editingId) {
      // Bluehost-friendly method override
      await apiJson(`/movies/${editingId}?_method=PUT`, {
        method: "POST",
        body: JSON.stringify(payload)
      });
    } else {
      await apiJson(`/movies`, {
        method: "POST",
        body: JSON.stringify(payload)
      });
      currentPage = 1;
    }

    resetFormToAddMode();
    setActiveNav(btnViewList);
    showView(viewList);

    await loadPage(currentPage);
    await loadStats();
  } catch (err) {
    formError.textContent = err.message;
    formError.hidden = false;
  }
});

tbody.addEventListener("click", async (e) => {
  const btn = e.target.closest("button");
  if (!btn) return;

  const action = btn.dataset.action;
  const id = Number(btn.dataset.id);

  if (action === "edit") {
    const m = movies.find(x => x.id === id);
    if (!m) return;

    editingId = id;
    formTitle.textContent = "Edit Movie";
    btnSubmit.textContent = "Update Movie";
    btnCancelEdit.hidden = false;
    formError.hidden = true;

    inputTitle.value = m.title;
    inputGenre.value = m.genre;
    inputYear.value = m.year;
    inputRating.value = m.rating ?? "";
    inputImageUrl.value = m.image_url ?? "";
    inputWatched.checked = !!m.watched;

    setActiveNav(btnViewForm);
    showView(viewForm);
  }

  if (action === "delete") {
    const m = movies.find(x => x.id === id);
    if (!m) return;

    const ok = confirm(`Delete "${m.title}"? This cannot be undone.`);
    if (!ok) return;

    try {
      // Bluehost-friendly method override
      await apiJson(`/movies/${id}?_method=DELETE`, { method: "POST" });

      // Reload page; step back if current page becomes empty
      await loadPage(currentPage);
      if (movies.length === 0 && currentPage > 1) {
        currentPage -= 1;
        await loadPage(currentPage);
      }

      await loadStats();

      if (editingId === id) resetFormToAddMode();
    } catch (err) {
      alert(err.message);
    }
  }
});

// ---------- Navigation ----------
btnViewList.addEventListener("click", async () => {
  setActiveNav(btnViewList);
  showView(viewList);
  await loadPage(currentPage);
});

btnViewForm.addEventListener("click", () => {
  setActiveNav(btnViewForm);
  showView(viewForm);
});

btnViewStats.addEventListener("click", async () => {
  setActiveNav(btnViewStats);
  showView(viewStats);
  await loadStats();
});

btnCancelEdit.addEventListener("click", () => resetFormToAddMode());
btnNew.addEventListener("click", () => resetFormToAddMode());

// Search/filter/sort/pageSize should reload from server so paging stays correct
let searchTimer = null;
searchInput.addEventListener("input", () => {
  clearTimeout(searchTimer);
  searchTimer = setTimeout(() => {
    currentPage = 1;
    loadPage(1);
  }, 250);
});
filterWatched.addEventListener("change", () => { currentPage = 1; loadPage(1); });

sortByEl.addEventListener("change", () => { currentPage = 1; loadPage(1); });
sortDirEl.addEventListener("change", () => { currentPage = 1; loadPage(1); });

pageSizeEl.addEventListener("change", async () => {
  setCookie("pageSize", pageSizeEl.value);
  currentPage = 1;
  await loadPage(1);
  await loadStats();
});

// Paging
btnPrevPage.addEventListener("click", async () => {
  if (currentPage > 1) await loadPage(currentPage - 1);
});
btnNextPage.addEventListener("click", async () => {
  if (currentPage < totalPages) await loadPage(currentPage + 1);
});

// ---------- Init ----------
async function init() {
  // restore page size cookie
  const saved = getCookie("pageSize");
  if (saved && ["5", "10", "20", "50"].includes(saved)) {
    pageSizeEl.value = saved;
  }

  resetFormToAddMode();
  setActiveNav(btnViewList);
  showView(viewList);

  try {
    await loadPage(1);
    await loadStats();
  } catch (err) {
    emptyMsg.hidden = false;
    emptyMsg.textContent = "Backend not reachable. Open /api/api.php/movies to test.";
    console.error(err);
  }
}
init();