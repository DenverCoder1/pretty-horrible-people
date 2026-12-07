import {
  element,
  errorMessage,
  formatNumber,
  qs,
  renderCard,
  setBusy,
  showAlert,
  showToast,
} from "pyx/ui";
import { localizedUrl, t } from "pyx/i18n";

async function loadCardSets() {
  const response = await fetch("/api/cardsets.php", {
    credentials: "same-origin",
    headers: { Accept: "application/json" },
  });
  const body = await response.json();
  if (!response.ok || body.ok === false) throw body;
  return Array.isArray(body) ? body : (body.cardSets ?? body.data ?? []);
}

function codeBadge(code) {
  const label = element("span", { className: "badge text-bg-secondary" });
  label.append(document.createTextNode(""), element("bdi", { text: code }));
  return label;
}

function initCardsets() {
  const host = qs("#cardset-list");
  const search = qs("#cardset-search");
  let sets = [];
  const render = () => {
    host.replaceChildren();
    const query = search.value.trim().toLocaleLowerCase();
    const matches = sets.filter((set) =>
      `${set.name} ${set.description}`.toLocaleLowerCase().includes(query),
    );
    if (!matches.length)
      return host.append(
        element("p", {
          className: "text-body-secondary",
          text: t("noCardSetsFound"),
        }),
      );
    for (const set of matches) {
      const card = element("article", { className: "col" });
      const body = element("div", { className: "card h-100" });
      const content = element("div", {
        className: "card-body d-flex flex-column",
      });
      const heading = element("div", { className: "cardset-heading" });
      heading.append(
        element("h2", {
          className: "h5 card-title text-break",
          text: set.name,
        }),
      );
      if (set.code) heading.append(codeBadge(set.code));
      content.append(
        heading,
        element("p", {
          className: "card-text text-body-secondary flex-grow-1",
          text: set.description || t("noDescription"),
        }),
        element("p", {
          className: "small mb-3",
          text: `${formatNumber(set.blackCardsInDeck)} ${t("blackCards")} · ${formatNumber(set.whiteCardsInDeck)} ${t("whiteCards")}`,
        }),
      );
      const link = element("a", {
        className: "btn btn-sm btn-outline-primary",
        text: t("browseCards"),
        attributes: {
          href: localizedUrl(
            `/viewcards?cardSetId=${encodeURIComponent(set.id)}`,
          ),
        },
      });
      content.append(link);
      body.append(content);
      card.append(body);
      host.append(card);
    }
  };
  loadCardSets()
    .then((data) => {
      sets = data;
      render();
    })
    .catch((error) => showAlert(qs("#page-alert"), errorMessage(error)));
  search?.addEventListener("input", render);
  window.addEventListener("localechange", render);
}

function initViewCards() {
  const host = qs("#cards-list");
  const params = new URLSearchParams(location.search);
  const cardSetId = Number(params.get("cardSetId") || 0);
  const title = qs("#cards-title");
  const code = qs("#cards-code");
  const kind = qs("#cards-kind");
  const previous = qs("#cards-previous");
  const next = qs("#cards-next");
  const pageLabel = qs("#cards-page");
  let page = Math.max(1, Number(params.get("page")) || 1);
  if (!cardSetId) {
    showAlert(
      qs("#page-alert"),
      errorMessage({ error: "choose_card_set" }),
      "warning",
    );
    return;
  }

  async function load() {
    host.setAttribute("aria-busy", "true");
    try {
      const response = await fetch(
        `/api/cards.php?cardSetId=${encodeURIComponent(cardSetId)}&page=${page}&kind=${encodeURIComponent(kind.value)}`,
        { credentials: "same-origin", headers: { Accept: "application/json" } },
      );
      const body = await response.json();
      if (!response.ok || body.ok === false) throw body;
      const cards = body.cards ?? body.data ?? [];
      title.textContent =
        body.cardSet?.name ?? t("cardSetNumber", { id: cardSetId });
      code.replaceChildren(
        ...(body.cardSet?.code ? [codeBadge(body.cardSet.code)] : []),
      );
      host.replaceChildren();
      for (const card of cards)
        host.append(
          renderCard(card, {
            black:
              kind.value === "black" ||
              card.type === "black" ||
              card.PK != null ||
              card.pick != null,
          }),
        );
      pageLabel.textContent = t("pageNumber", { page });
      previous.disabled = page <= 1;
      next.disabled =
        body.hasMore === false ||
        (body.hasMore === undefined && cards.length < 100);
      const url = new URL(location);
      url.searchParams.set("cardSetId", cardSetId);
      url.searchParams.set("page", page);
      history.replaceState(null, "", url);
    } catch (error) {
      showAlert(qs("#page-alert"), errorMessage(error));
    } finally {
      host.removeAttribute("aria-busy");
    }
  }
  previous?.addEventListener("click", () => {
    page -= 1;
    load();
  });
  next?.addEventListener("click", () => {
    page += 1;
    load();
  });
  kind?.addEventListener("change", () => {
    page = 1;
    load();
  });
  window.addEventListener("localechange", load);
  load();
}

function appendCell(row, value, options = {}) {
  const cell = element(options.header ? "th" : "td", {
    className: options.className ?? "",
  });
  if (options.header) cell.scope = "row";
  if (options.label) cell.dataset.label = options.label;
  if (typeof value === "string" || typeof value === "number") {
    cell.textContent = String(value);
  } else {
    cell.append(value);
  }
  row.append(cell);
}

function formatDate(value) {
  const date = new Date(value);
  if (Number.isNaN(date.getTime())) return value;
  return new Intl.DateTimeFormat(document.documentElement.lang, {
    dateStyle: "medium",
    timeStyle: "short",
  }).format(date);
}

function emptyTable(body, columns, message) {
  body.replaceChildren();
  const row = element("tr");
  const cell = element("td", {
    className: "text-center text-body-secondary py-4",
    text: message,
    attributes: { colspan: String(columns) },
  });
  row.append(cell);
  body.append(row);
}

function renderPagination(type, pagination) {
  const previous = qs(`#stats-${type}-previous`);
  const next = qs(`#stats-${type}-next`);
  const label = qs(`#stats-${type}-page`);
  if (previous) previous.disabled = pagination.page <= 1;
  if (next) next.disabled = pagination.page >= pagination.pages;
  if (label)
    label.textContent = t("pageOfTotal", {
      page: pagination.page,
      pages: pagination.pages,
      total: formatNumber(pagination.total),
    });
}

function initHistoryStats(alertHost, getToken, onUnauthorized) {
  const state = { gamesPage: 1, roundsPage: 1, cardsPage: 1, cardSearch: "" };
  const renderGames = (games) => {
    const body = qs("#stats-games-body");
    if (!body) return;
    if (!games.length) {
      emptyTable(body, 4, t("noRecordedGames"));
      return;
    }
    body.replaceChildren();
    for (const game of games) {
      const row = element("tr");
      appendCell(row, formatDate(game.startedAt), {
        header: true,
        label: t("startedAt"),
      });
      appendCell(row, game.hostNickname, { label: t("host") });
      appendCell(row, formatNumber(game.playerCount), { label: t("players") });
      const decks = element("div", {
        className: "d-flex flex-wrap gap-1",
      });
      for (const deck of game.decks) {
        const badge = element("span", {
          className: "badge text-bg-secondary",
          attributes: {
            title: deck.name,
          },
        });
        badge.textContent = deck.code
          ? `${deck.name} (${deck.code})`
          : deck.name;
        decks.append(badge);
      }
      appendCell(row, decks, { label: t("decks") });
      body.append(row);
    }
  };
  const renderRounds = (rounds) => {
    const body = qs("#stats-rounds-body");
    if (!body) return;
    if (!rounds.length) {
      emptyTable(body, 4, t("noRecordedRounds"));
      return;
    }
    body.replaceChildren();
    for (const round of rounds) {
      const row = element("tr");
      appendCell(row, formatDate(round.startedAt), {
        header: true,
        label: t("startedAt"),
      });
      appendCell(row, formatNumber(round.roundNumber), {
        label: t("roundNumberLabel"),
      });
      const black = element("span", { text: round.blackCard.text });
      if (round.blackCard.id !== null) {
        black.append(
          element("small", {
            className: "text-body-secondary ms-1",
            text: `#${round.blackCard.id}`,
          }),
        );
      }
      appendCell(row, black, { label: t("blackCard") });
      const plays = element("ol", { className: "stats-play-list mb-0" });
      for (const play of round.plays) {
        const item = element("li");
        item.append(document.createTextNode(play.card.text));
        if (play.card.id !== null)
          item.append(
            element("small", {
              className: "text-body-secondary ms-1",
              text: `#${play.card.id}`,
            }),
          );
        if (play.isWinner)
          item.append(
            element("span", {
              className: "badge text-bg-success ms-2",
              text: t("winner"),
            }),
          );
        plays.append(item);
      }
      if (!round.plays.length)
        plays.append(element("li", { text: t("noCardsPlayed") }));
      appendCell(row, plays, { label: t("whiteCards") });
      body.append(row);
    }
  };
  const renderCards = (cards) => {
    const body = qs("#stats-cards-body");
    if (!body) return;
    if (!cards.length) {
      emptyTable(body, 4, t("noWhiteCardsFound"));
      return;
    }
    body.replaceChildren();
    for (const card of cards) {
      const row = element("tr");
      appendCell(row, card.id, { header: true, label: t("id") });
      appendCell(row, card.text, { label: t("whiteCard") });
      appendCell(row, formatNumber(card.plays), { label: t("timesPlayed") });
      appendCell(row, formatNumber(card.wins), { label: t("timesWon") });
      body.append(row);
    }
  };

  async function refresh() {
    const token = getToken();
    if (!token) return;
    const params = new URLSearchParams({
      gamesPage: String(state.gamesPage),
      roundsPage: String(state.roundsPage),
      cardsPage: String(state.cardsPage),
    });
    if (state.cardSearch) params.set("cardSearch", state.cardSearch);
    try {
      const response = await fetch(`/api/stats.php?${params}`, {
        credentials: "same-origin",
        headers: {
          Accept: "application/json",
          "X-Pyx-Admin-Token": token,
        },
      });
      const data = await response.json();
      if (!response.ok || data.ok === false) {
        if (response.status === 403) onUnauthorized();
        throw data;
      }
      for (const [name, value] of Object.entries({
        gamesPlayed: data.gamesPlayed,
        roundsPlayed: data.roundsPlayed,
      })) {
        const node = qs(`[data-history-stat="${name}"]`);
        if (node) node.textContent = formatNumber(value);
      }
      renderGames(data.games);
      renderRounds(data.rounds);
      renderCards(data.cards);
      renderPagination("games", data.gamesPagination);
      renderPagination("rounds", data.roundsPagination);
      renderPagination("cards", data.cardsPagination);
    } catch (error) {
      showAlert(alertHost, errorMessage(error));
    }
  }

  for (const type of ["games", "rounds", "cards"]) {
    qs(`#stats-${type}-previous`)?.addEventListener("click", () => {
      state[`${type}Page`] = Math.max(1, state[`${type}Page`] - 1);
      void refresh();
    });
    qs(`#stats-${type}-next`)?.addEventListener("click", () => {
      state[`${type}Page`] += 1;
      void refresh();
    });
  }
  qs("#stats-card-search")?.addEventListener("submit", (event) => {
    event.preventDefault();
    state.cardsPage = 1;
    state.cardSearch = qs("#stats-card-query").value.trim();
    void refresh();
  });
  return refresh;
}

function initStats(socket, alertHost, getAdminToken, onUnauthorized) {
  const form = qs("#stats-refresh");
  const refreshHistory = initHistoryStats(
    alertHost,
    getAdminToken,
    onUnauthorized,
  );
  async function refresh() {
    if (!form || form.closest("[hidden]")) return;
    setBusy(form, true);
    try {
      const stats = await socket.request("server:stats");
      const values = {
        users: stats.users ?? stats.userCount,
        games: stats.games ?? stats.gameCount,
        uptime: stats.uptime
          ? `${t("hourShort", { count: Math.floor(stats.uptime / 3600) })} ${t("minuteShort", { count: Math.floor((stats.uptime % 3600) / 60) })}`
          : "—",
        memory: stats.memory ?? stats.memoryUse,
      };
      for (const [name, value] of Object.entries(values)) {
        const node = qs(`[data-stat="${name}"]`);
        if (node) node.textContent = formatNumber(value);
      }
      if (values.uptime) qs('[data-stat="uptime"]').textContent = values.uptime;
      if (values.memory)
        qs('[data-stat="memory"]').textContent = String(values.memory);
      await refreshHistory();
    } catch (error) {
      showAlert(alertHost, errorMessage(error));
    } finally {
      setBusy(form, false);
    }
  }
  form?.addEventListener("submit", (event) => {
    event.preventDefault();
    void refresh();
  });
  window.addEventListener("localechange", refresh);
  return refresh;
}

function initAdmin(socket, state) {
  const login = qs("#admin-login");
  const content = qs("#admin-content");
  const output = qs("#admin-output");
  let adminToken = "";
  const expireAdminToken = () => {
    adminToken = "";
    login.hidden = false;
    content.hidden = true;
  };
  const refreshStats = initStats(
    socket,
    qs("#admin-alert"),
    () => adminToken,
    expireAdminToken,
  );
  const showAdmin = (result) => {
    const isAdmin = result?.isAdmin === true;
    adminToken = isAdmin ? (result?.adminToken ?? "") : "";
    login.hidden = isAdmin;
    content.hidden = !isAdmin;
    if (isAdmin) void refreshStats();
  };
  socket.on("registered", showAdmin);
  qs("#admin-login-form")?.addEventListener("submit", async (event) => {
    event.preventDefault();
    const form = event.currentTarget;
    if (!form.reportValidity()) return;
    setBusy(form, true);
    try {
      const result = await socket.request("admin:login", {
        password: form.elements.password.value,
      });
      form.reset();
      socket.registerResult = result;
      state.registered = result;
      socket.emit("registered", result);
    } catch (error) {
      showAlert(qs("#admin-alert"), errorMessage(error));
      form.elements.password.select();
    } finally {
      setBusy(form, false);
    }
  });
  qs("#admin-form")?.addEventListener("submit", async (event) => {
    event.preventDefault();
    const form = event.currentTarget;
    if (!form.reportValidity()) return;
    setBusy(form, true);
    const action = form.elements.action.value;
    const nickname = form.elements.nickname.value.trim();
    try {
      const data = {};
      if (nickname) data.nickname = nickname;
      if (action === "admin:verboseLog")
        data.enabled = form.elements.enabled.checked;
      const result = await socket.request(action, data);
      output.replaceChildren(
        element("pre", {
          className: "mb-0 text-wrap",
          text: JSON.stringify(result ?? { ok: true }, null, 2),
        }),
      );
      showToast(t("adminActionCompleted"), "success");
    } catch (error) {
      showAlert(qs("#admin-alert"), errorMessage(error));
    } finally {
      setBusy(form, false);
    }
  });
  qs("#wall-form")?.addEventListener("submit", async (event) => {
    event.preventDefault();
    const form = event.currentTarget;
    if (!form.reportValidity()) return;
    setBusy(form, true);
    try {
      await socket.request("chat", {
        message: form.elements.message.value.trim(),
        wall: true,
      });
      form.reset();
      showToast(t("announcementSent"), "success");
    } catch (error) {
      showAlert(qs("#admin-alert"), errorMessage(error));
    } finally {
      setBusy(form, false);
    }
  });
}

export async function initPages({ socket, state, page }) {
  if (page === "cardsets") initCardsets();
  if (page === "viewcards") initViewCards();
  if (page === "admin") initAdmin(socket, state);
}
